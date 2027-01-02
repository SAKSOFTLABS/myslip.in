<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Customer;
use App\Models\Item;
use App\Models\ItemGroup;
use App\Models\Unit;
use App\Services\BarcodeService;
use App\Services\BillAdjustmentService;
use App\Services\GlobalSettingsService;
use App\Services\GstCompositionService;
use App\Services\NumberingEngine;
use App\Services\PermissionService;
use App\Services\PreOrderService;
use App\Services\StockEngine;
use App\Services\VoucherSettlementService;

/**
 * MYSLIP.IN — Dedicated Barcode-Based Sales POS Window
 *
 * Fast retail billing interface optimized for continuous barcode scanning.
 * Strictly reuses the existing SalesController::store(), BarcodeService,
 * StockEngine, GstEngine, AccountingEngine, SettlementEngine, NumberingEngine,
 * and Customer services — zero parallel sales or accounting system.
 */
class SalesPosController extends Controller
{
    private Customer $customerModel;
    private Item $itemModel;
    private static bool $permissionsChecked = false;

    public function __construct()
    {
        parent::__construct();
        $this->customerModel = new Customer();
        $this->itemModel = new Item();
    }

    /**
     * Idempotently seed Sales POS RBAC permissions (`sales_pos.view`, `sales_pos.edit_rate`).
     * Never runs DDL/writes inside an active transaction.
     */
    public static function ensurePermissions(): void
    {
        if (self::$permissionsChecked) {
            return;
        }
        try {
            $db = Database::getInstance();
            if ($db->getConnection()->inTransaction()) {
                return;
            }
            if (empty($db->fetchAll("SHOW TABLES LIKE 'permissions'"))) {
                self::$permissionsChecked = true;
                return;
            }

            $beforeCnt = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `permissions` WHERE `perm_key` IN ('sales_pos.view', 'sales_pos.edit_rate')"
            );

            $permDefs = [
                ['sales_pos.view',      'sales', 'Sales Invoices', 'pos_view',      'Access Sales POS Window',        'Open the dedicated barcode-based Sales POS billing screen',             0, 218],
                ['sales_pos.edit_rate', 'sales', 'Sales Invoices', 'pos_edit_rate', 'Edit Item Rate in Sales POS',    'Override item selling rate directly inside the Sales POS item grid',   0, 219],
            ];
            foreach ($permDefs as $p) {
                $db->execute(
                    "INSERT IGNORE INTO `permissions` (`perm_key`, `module`, `module_label`, `action`, `display_name`, `description`, `is_sensitive`, `sort_order`)
                     VALUES (:pkey, :mod, :mlbl, :act, :dname, :descr, :sens, :ord)",
                    ['pkey' => $p[0], 'mod' => $p[1], 'mlbl' => $p[2], 'act' => $p[3], 'dname' => $p[4], 'descr' => $p[5], 'sens' => $p[6], 'ord' => $p[7]]
                );
            }

            // Grant to Company Admin / protected roles and any role that already has `sales.create`
            $db->execute(
                "INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
                 SELECT DISTINCT r.id, p.id
                 FROM `roles` r
                 JOIN `permissions` p ON p.perm_key IN ('sales_pos.view', 'sales_pos.edit_rate')
                 LEFT JOIN `role_permissions` rp_sales ON rp_sales.role_id = r.id
                 LEFT JOIN `permissions` p_sales ON p_sales.id = rp_sales.permission_id AND p_sales.perm_key = 'sales.create'
                 WHERE r.slug = 'company_admin' OR r.is_protected = 1 OR p_sales.id IS NOT NULL"
            );

            $afterCnt = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `permissions` WHERE `perm_key` IN ('sales_pos.view', 'sales_pos.edit_rate')"
            );
            if ($afterCnt > $beforeCnt) {
                $db->execute("UPDATE `company_users` SET `permission_version` = COALESCE(`permission_version`, 1) + 1");
                PermissionService::clearCache();
            }
            self::$permissionsChecked = true;
        } catch (\Throwable $e) {
            error_log('SalesPosController::ensurePermissions warning: ' . $e->getMessage());
        }
    }

    /**
     * Gate every POS endpoint strictly behind Global Settings -> Enable Sales POS Window.
     * Independent of the Barcode configuration toggle.
     */
    private function assertPosEnabled(bool $asJson = false): int
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        if (!GlobalSettingsService::isSalesPosEnabled($companyId)) {
            $msg = 'Sales POS Window is currently disabled. Enable it in Settings → Global Settings → Enable Sales POS Window.';
            if ($asJson) {
                $this->json(['success' => false, 'message' => $msg], 403);
            }
            $this->flash('warning', $msg);
            $this->redirect('/sales');
        }
        return $companyId;
    }

    /**
     * Dedicated Sales POS billing screen.
     */
    public function index(): void
    {
        self::ensurePermissions();
        $companyId = $this->assertPosEnabled(false);
        $fyId = (int)(Session::getFinancialYearId() ?? 0);

        $customers = $this->customerModel->getCustomersWithOutstanding();
        $allowedCustomerIds = PermissionService::getRestrictions()['allowed_customer_ids'] ?? [];
        if (!empty($allowedCustomerIds)) {
            $customers = array_values(array_filter(
                $customers,
                static fn($c) => in_array((int)$c['id'], $allowedCustomerIds, true)
            ));
        }

        // Identify any default Walk-in / Cash customer if present (never mandatory before scanning)
        $defaultWalkInCustomerId = 0;
        foreach ($customers as $c) {
            $nm = strtolower(trim((string)($c['name'] ?? '')));
            if (str_contains($nm, 'walk-in') || str_contains($nm, 'walk in') || $nm === 'cash customer') {
                $defaultWalkInCustomerId = (int)$c['id'];
                break;
            }
        }

        $nextInvoiceNumber = NumberingEngine::previewNextNumber($companyId, $fyId, 'sale');
        $unitModel = new Unit();
        $units = $unitModel->getAvailableUnits($companyId);
        $groupModel = new ItemGroup();
        $groups = $groupModel->all([], 'name ASC');

        GstCompositionService::ensureSchema();
        $compConfig = GstCompositionService::getCompanyConfig($companyId);
        $isCompositionSale = GstCompositionService::getEffectiveRegimeForDate($companyId, date('Y-m-d')) === GstCompositionService::REGIME_COMPOSITION;

        $enableSettlementWindow = GlobalSettingsService::isSalesSettlementWindowEnabled($companyId);
        $settlementModes = $enableSettlementWindow ? VoucherSettlementService::getAvailablePaymentModes($companyId) : [];

        $enableBillAdjustments = GlobalSettingsService::isBillAdjustmentsSalesEnabled($companyId)
            && PermissionService::can(null, 'sales.use_bill_adjustments');
        $billAdjustmentMasters = $enableBillAdjustments ? BillAdjustmentService::getMasters($companyId, 'sales', true) : [];

        $barcodeEnabled = GlobalSettingsService::isBarcodeEnabled($companyId);
        $barcodeConfig = $barcodeEnabled ? BarcodeService::getConfig($companyId) : ['allow_duplicate_barcodes' => false];

        $submitToken = bin2hex(random_bytes(16));
        Session::set('_sale_submit_token', $submitToken);

        $this->view('transactions.sales_pos.index', [
            'pageTitle' => $isCompositionSale ? 'Sales POS (Composition GST)' : 'Sales POS',
            'customers' => $customers,
            'defaultWalkInCustomerId' => $defaultWalkInCustomerId,
            'units' => $units,
            'groups' => $groups,
            'nextInvoiceNumber' => $nextInvoiceNumber,
            'states' => INDIAN_STATES,
            'companyState' => (string)(Session::get('company_state', 'Maharashtra') ?? 'Maharashtra'),
            'companyStateCode' => (string)(Session::get('company_state_code', '27') ?? '27'),
            'gstEnabled' => (bool)Session::get('gst_enabled', true),
            'isCompositionSale' => $isCompositionSale,
            'compositionConfig' => $compConfig,
            'taxInclusive' => !$isCompositionSale && GlobalSettingsService::isSalesTaxInclusive($companyId),
            'enableItemDiscount' => GlobalSettingsService::isSalesItemDiscountEnabled($companyId),
            'enableItemDiscountPercent' => GlobalSettingsService::isSalesItemDiscountPercentEnabled($companyId),
            'enableSettlementWindow' => $enableSettlementWindow,
            'settlementModes' => $settlementModes,
            'existingSettlements' => [],
            'enableBillAdjustments' => $enableBillAdjustments,
            'billAdjustmentMasters' => $billAdjustmentMasters,
            'existingAdjustments' => [],
            'barcodeEnabled' => $barcodeEnabled,
            'barcodeConfig' => $barcodeConfig,
            'submitToken' => $submitToken,
            'canCreateSale' => PermissionService::can(null, 'sales.create'),
            'canEditRate' => PermissionService::can(null, 'sales_pos.edit_rate'),
            'canApplyDiscount' => PermissionService::can(null, 'sales.apply_discount'),
            'canPrint' => PermissionService::can(null, 'sales.print'),
            'canCreateCustomer' => PermissionService::can(null, 'customers.create'),
        ]);
    }

    /**
     * Fast barcode lookup endpoint for continuous POS scanning.
     * Reuses Item::findByBarcode() (`item_barcodes` batch rows first, then `items.barcode`).
     * Never generates new barcodes.
     */
    public function lookupBarcode(): void
    {
        $companyId = $this->assertPosEnabled(true);
        $code = trim((string)$this->request->input('code', ''));
        if ($code === '') {
            $this->json(['success' => false, 'message' => 'Please scan or enter a barcode.'], 422);
        }

        $item = $this->itemModel->findByBarcode($code);
        if (!$item) {
            $this->json([
                'success' => false,
                'not_found' => true,
                'code' => $code,
                'message' => "Barcode '{$code}' not found. You can search for the item manually.",
            ], 404);
        }

        $itemId = (int)$item['id'];
        $currentStock = (float)($item['current_stock'] ?? StockEngine::getItemStock($companyId, $itemId));
        $reservedQty = 0.0;
        try {
            $reservedQty = PreOrderService::getReservedQtyForItem($companyId, $itemId);
        } catch (\Throwable $e) {
            $reservedQty = 0.0;
        }
        $availableStock = round($currentStock - $reservedQty, 3);

        // Determine whether this barcode represents an individually tracked unique unit (initial_qty == 1)
        $isUniqueUnit = false;
        $barcodeId = null;
        $remainingBatchQty = null;
        try {
            $db = Database::getInstance();
            $bcRow = $db->fetchOne(
                "SELECT `id`, `initial_qty` FROM `item_barcodes`
                 WHERE `company_id` = :cid AND `item_id` = :iid AND LOWER(TRIM(`barcode`)) = LOWER(:bc)
                 ORDER BY `id` DESC LIMIT 1",
                ['cid' => $companyId, 'iid' => $itemId, 'bc' => $code]
            );
            if ($bcRow) {
                $barcodeId = (int)$bcRow['id'];
                $initQty = (float)($bcRow['initial_qty'] ?? 0);
                // Check batch movement balance if tracked on stock_movements
                try {
                    $mvRow = $db->fetchOne(
                        "SELECT COALESCE(SUM(`qty_in` - `qty_out`), 0) AS bal, COUNT(*) AS cnt
                         FROM `stock_movements`
                         WHERE `company_id` = :cid AND `item_barcode_id` = :bid AND `is_cancelled` = 0",
                        ['cid' => $companyId, 'bid' => $barcodeId]
                    );
                    if ($mvRow && (int)$mvRow['cnt'] > 0) {
                        $remainingBatchQty = round((float)$mvRow['bal'], 3);
                    }
                } catch (\Throwable $e) {
                    $remainingBatchQty = null;
                }
                if ($initQty > 0 && abs($initQty - 1.0) < 0.0001) {
                    $isUniqueUnit = true;
                }
            }
        } catch (\Throwable $e) {
            // Optional batch metadata; ignore gracefully if table unavailable
        }

        if (!PermissionService::can(null, 'items.view_purchase_cost')) {
            unset($item['purchase_rate']);
        }

        $item['current_stock'] = $currentStock;
        $item['reserved_stock'] = $reservedQty;
        $item['available_stock'] = $availableStock;

        $this->json([
            'success' => true,
            'item' => $item,
            'barcode' => (string)($item['barcode'] ?? $code),
            'barcode_id' => $barcodeId,
            'is_unique_unit' => $isUniqueUnit,
            'remaining_batch_qty' => $remainingBatchQty,
        ]);
    }

    /**
     * Save a POS Sales voucher strictly via the existing SalesController::store() engine.
     * Enforces server-side rate-override permissions and returns structured JSON so the
     * POS cart is preserved on failure and reset only on verified success.
     */
    public function store(): void
    {
        self::ensurePermissions();
        $companyId = $this->assertPosEnabled(true);
        $csrfToken = $this->request->input('_token');
        if (!\App\Core\Security::validateCsrfToken($csrfToken)) {
            $this->json([
                'success' => false,
                'message' => 'Your session security token expired. Please refresh the page and try again.',
            ], 419);
        }

        if (!PermissionService::can(null, 'sales.create')) {
            $this->json(['success' => false, 'message' => 'You do not have permission to create sales invoices.'], 403);
        }

        // Server-side enforcement: if user lacks `sales_pos.edit_rate`, restore authoritative DB selling rate
        $canEditRate = PermissionService::can(null, 'sales_pos.edit_rate');
        if (!$canEditRate && isset($_POST['items']) && is_array($_POST['items'])) {
            $db = Database::getInstance();
            foreach ($_POST['items'] as $idx => $raw) {
                if (!is_array($raw)) {
                    continue;
                }
                $itemId = (int)($raw['item_id'] ?? 0);
                if ($itemId <= 0) {
                    continue;
                }
                $bc = trim((string)($raw['barcode'] ?? ''));
                $authRate = null;
                if ($bc !== '') {
                    try {
                        $bcRow = $db->fetchOne(
                            "SELECT `selling_rate` FROM `item_barcodes`
                             WHERE `company_id` = :cid AND `item_id` = :iid AND LOWER(TRIM(`barcode`)) = LOWER(:bc)
                             ORDER BY `id` DESC LIMIT 1",
                            ['cid' => $companyId, 'iid' => $itemId, 'bc' => $bc]
                        );
                        if ($bcRow && (float)($bcRow['selling_rate'] ?? 0) > 0) {
                            $authRate = (float)$bcRow['selling_rate'];
                        }
                    } catch (\Throwable $e) {
                        $authRate = null;
                    }
                }
                if ($authRate === null) {
                    $itemRow = $this->itemModel->find($itemId);
                    if ($itemRow) {
                        $authRate = (float)($itemRow['selling_rate'] ?? 0);
                    }
                }
                if ($authRate !== null) {
                    $_POST['items'][$idx]['rate'] = number_format($authRate, 2, '.', '');
                }
            }
        }

        // Delegate directly into the single authoritative SalesController::store() pipeline in JSON mode
        $salesController = new SalesController();
        $salesController->store(true);
    }
}
