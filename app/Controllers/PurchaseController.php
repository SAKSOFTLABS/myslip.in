<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Vendor;
use App\Models\Item;
use App\Models\ItemGroup;
use App\Models\Unit;
use App\Models\AuditLog;
use App\Services\GstEngine;
use App\Services\StockEngine;
use App\Services\AccountingEngine;
use App\Services\NumberingEngine;
use App\Services\GlobalSettingsService;
use App\Services\BarcodeService;
use App\Services\BarcodePictureService;
use App\Services\PreOrderService;
use App\Services\GstCompositionService;
use App\Services\SettlementEngine;
use App\Services\BillAdjustmentService;
use Exception;

class PurchaseController extends Controller
{
    private Purchase $purchaseModel;
    private Vendor $vendorModel;
    private Item $itemModel;

    public function __construct()
    {
        parent::__construct();
        $this->purchaseModel = new Purchase();
        $this->vendorModel = new Vendor();
        $this->itemModel = new Item();
    }

    public function index(): void
    {
        SettlementEngine::syncCompanyIfNeeded((int)Session::getCompanyId());
        $startDate = $this->request->input('start_date');
        $endDate = $this->request->input('end_date');
        $search = $this->request->input('search');
        $sort = trim((string)$this->request->input('sort', 'purchase_date'));
        $dir = strtolower(trim((string)$this->request->input('dir', 'desc'))) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['purchase_number', 'supplier_invoice_number', 'purchase_date', 'vendor_name', 'taxable_amount', 'total_tax_amount', 'grand_total', 'status'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'purchase_date';
        }

        $pFilters = [
            'start_date' => parseDateToDb($startDate),
            'end_date' => parseDateToDb($endDate),
            'search' => $search,
            'sort' => $sort,
            'dir' => $dir
        ];
        if (\App\Services\PermissionService::isOwnRecordsOnly()) {
            $pFilters['created_by'] = Session::getUserId();
        }
        $purchases = $this->purchaseModel->getPurchaseList($pFilters);

        $this->view('transactions.purchases.index', [
            'pageTitle' => 'Purchase Bills',
            'purchases' => $purchases,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'search' => $search,
            'sort' => $sort,
            'dir' => $dir
        ]);
    }

    public function create(): void
    {
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();

        $vendors = $this->vendorModel->getVendorsWithOutstanding();
        $items = $this->itemModel->getItemsWithDetails();
        $nextPurchaseNumber = NumberingEngine::previewNextNumber($companyId, $fyId, 'purchase');
        $unitModel = new Unit();
        $units = $unitModel->getAvailableUnits($companyId);
        $groupModel = new ItemGroup();
        $groups = $groupModel->all([], 'name ASC');

        $barcodeAutoPerRow = BarcodeService::isPurchaseAutoRowBarcodeEnabled((int)$companyId);
        $enableItemPictureAgainstBarcode = GlobalSettingsService::isItemPictureAgainstBarcodeEnabled((int)$companyId);
        $needsBarcodeSeq = ($barcodeAutoPerRow || $enableItemPictureAgainstBarcode);
        if ($needsBarcodeSeq || GlobalSettingsService::isBarcodeEnabled((int)$companyId)) {
            BarcodeService::ensureLineLevelBarcodeColumns();
        }
        $bcCfg = $needsBarcodeSeq ? BarcodeService::getConfig((int)$companyId) : BarcodeService::DEFAULT_CONFIG;
        $barcodeAllowDuplicate = !empty($bcCfg['allow_duplicate']);
        $bcPreview = $needsBarcodeSeq ? BarcodeService::previewNextBarcode((int)$companyId) : ['number' => 1000, 'barcode' => '1000'];
        GstCompositionService::ensureSchema();
        $isCompositionPurchase = GstCompositionService::getEffectiveRegimeForDate((int)$companyId, date('Y-m-d')) === GstCompositionService::REGIME_COMPOSITION;

        $enableSettlementWindow = GlobalSettingsService::isPurchaseSettlementWindowEnabled((int)$companyId);
        $settlementModes = $enableSettlementWindow ? \App\Services\VoucherSettlementService::getAvailablePaymentModes((int)$companyId) : [];
        $enableBillAdjustments = GlobalSettingsService::isBillAdjustmentsPurchaseEnabled((int)$companyId)
            && \App\Services\PermissionService::can(null, 'purchases.use_bill_adjustments');
        $billAdjustmentMasters = $enableBillAdjustments ? BillAdjustmentService::getMasters((int)$companyId, 'purchase', true) : [];
        $submitToken = bin2hex(random_bytes(16));
        Session::set('_purchase_submit_token', $submitToken);

        $this->view('transactions.purchases.form', [
            'pageTitle' => 'New Purchase Bill',
            'vendors' => $vendors,
            'items' => $items,
            'units' => $units,
            'groups' => $groups,
            'nextPurchaseNumber' => $nextPurchaseNumber,
            'states' => INDIAN_STATES,
            'enableItemDiscount' => GlobalSettingsService::isPurchaseItemDiscountEnabled((int)$companyId),
            'enableItemDiscountPercent' => GlobalSettingsService::isPurchaseItemDiscountPercentEnabled((int)$companyId),
            'taxInclusive' => GlobalSettingsService::isPurchaseTaxInclusive((int)$companyId),
            'enableSetSalePrice' => GlobalSettingsService::isSetSalePriceInPurchaseEnabled((int)$companyId),
            'setSalePriceMode' => GlobalSettingsService::getSetSalePriceDisplayMode((int)$companyId),
            'barcodeAutoPerRow' => $barcodeAutoPerRow,
            'barcodeAllowDuplicate' => $barcodeAllowDuplicate,
            'enableItemPictureAgainstBarcode' => $enableItemPictureAgainstBarcode,
            'barcodeNextNumber' => (int)($bcPreview['next_number'] ?? $bcCfg['next_number'] ?? 1000),
            'barcodeUsePrefix' => !empty($bcCfg['use_prefix']),
            'barcodePrefix' => (string)($bcCfg['prefix'] ?? ''),
            'isCompositionPurchase' => $isCompositionPurchase,
            'enableSettlementWindow' => $enableSettlementWindow,
            'settlementModes' => $settlementModes,
            'existingSettlements' => [],
            'enableBillAdjustments' => $enableBillAdjustments,
            'billAdjustmentMasters' => $billAdjustmentMasters,
            'existingAdjustments' => [],
            'submitToken' => $submitToken,
        ]);
    }

    public function store(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $userId = Session::getUserId();
        $gstEnabled = Session::get('gst_enabled', true);
        $companyStateCode = Session::get('company_state_code', '27');

        $vendorId = (int)$this->request->input('vendor_id');
        $supplierInvoiceNo = trim($this->request->input('supplier_invoice_number', ''));
        $purchaseDate = parseDateToDb($this->request->input('purchase_date')) ?: date('Y-m-d');
        try {
            \App\Services\FinancialYearService::assertWritable((int)$companyId, (int)$fyId, $purchaseDate, 'create a purchase bill');
        } catch (\Throwable $fyErr) {
            $this->flash('danger', $fyErr->getMessage());
            $this->redirect('/purchases/create');
            return;
        }
        $dueDate = parseDateToDb($this->request->input('due_date'));
        $paymentMode = strtolower(trim((string)$this->request->input('payment_mode', 'credit')));
        $notes = trim($this->request->input('notes', ''));

        $rawItems = $this->request->input('items', []);
        if (empty($vendorId) || empty($rawItems)) {
            $this->flash('danger', 'Please select a vendor and at least one line item.');
            $this->redirect('/purchases/create');
        }

        $vendor = $this->vendorModel->find($vendorId);
        if (!$vendor) {
            $this->flash('danger', 'Selected vendor does not exist.');
            $this->redirect('/purchases/create');
        }

        $vendorStateCode = $vendor['state_code'] ?: '27';
        $isInterstate = GstEngine::isInterstate($companyStateCode, $vendorStateCode);

        GstCompositionService::ensureSchema();
        SettlementEngine::ensureSchema();
        $settlementWindowEnabled = GlobalSettingsService::isPurchaseSettlementWindowEnabled((int)$companyId);
        $useSplitSettlement = $settlementWindowEnabled && ((string)$this->request->input('settlement_window_used', '0') === '1');
        if ($useSplitSettlement) {
            \App\Services\VoucherSettlementService::ensureSchema();
        }
        $rawSettlements = $this->request->input('settlements', []);
        if (!is_array($rawSettlements)) {
            $rawSettlements = [];
        }
        $billAdjEnabledStore = GlobalSettingsService::isBillAdjustmentsPurchaseEnabled((int)$companyId)
            && \App\Services\PermissionService::can(null, 'purchases.use_bill_adjustments');
        $rawBillAdjustments = $billAdjEnabledStore ? $this->request->input('bill_adjustments', []) : [];
        if (!is_array($rawBillAdjustments)) {
            $rawBillAdjustments = [];
        }
        if ($billAdjEnabledStore) {
            BillAdjustmentService::ensureSchemaAndPermissions();
        }

        // Duplicate submission guard when Settlement Window token is sent
        $incomingToken = trim((string)$this->request->input('submit_token', ''));
        $expectedToken = (string)Session::get('_purchase_submit_token', '');
        $lastConsumedToken = (string)Session::get('_purchase_last_consumed_token', '');
        if ($incomingToken !== '' && (
            ($lastConsumedToken !== '' && hash_equals($lastConsumedToken, $incomingToken))
            || ($expectedToken !== '' && !hash_equals($expectedToken, $incomingToken))
        )) {
            $this->flash('warning', 'This purchase bill was already submitted. Duplicate submission prevented.');
            $this->redirect('/purchases');
            return;
        }
        if ($incomingToken !== '') {
            Session::remove('_purchase_submit_token');
            Session::set('_purchase_last_consumed_token', $incomingToken);
        }
        $effectiveRegime = GstCompositionService::getEffectiveRegimeForDate((int)$companyId, $purchaseDate);
        $isCompositionPurchase = ($effectiveRegime === GstCompositionService::REGIME_COMPOSITION);
        $itcEligible = ($gstEnabled && !$isCompositionPurchase) ? 1 : 0;
        $isReverseCharge = !empty($this->request->input('is_reverse_charge')) ? 1 : 0;
        $inputRcmTaxAmount = max(0.0, round((float)$this->request->input('rcm_tax_amount', 0), 2));

        $taxInclusive = $gstEnabled && GlobalSettingsService::isPurchaseTaxInclusive((int)$companyId);
        $hasTaxInclusiveCol = GlobalSettingsService::ensureTransactionTaxInclusiveColumn('purchases');
        $autoRowBarcode = BarcodeService::isPurchaseAutoRowBarcodeEnabled((int)$companyId);
        $enableItemPictureAgainstBarcode = GlobalSettingsService::isItemPictureAgainstBarcodeEnabled((int)$companyId);
        $enableBarcodeModule = GlobalSettingsService::isBarcodeEnabled((int)$companyId);
        $barcodeAllowDuplicate = ($enableBarcodeModule || $enableItemPictureAgainstBarcode)
            ? !empty(BarcodeService::getConfig((int)$companyId)['allow_duplicate'])
            : false;
        if ($autoRowBarcode || $enableItemPictureAgainstBarcode || $enableBarcodeModule) {
            BarcodeService::ensureSchemaAndPermissions();
            BarcodeService::ensureLineLevelBarcodeColumns();
        }
        if ($enableItemPictureAgainstBarcode) {
            BarcodePictureService::ensureSchema();
        }
        $hasPurchaseBarcodeCol = BarcodeService::hasPurchaseItemBarcodeColumn();
        $db = Database::getInstance();

        try {
            $purchaseId = $db->transaction(function(Database $db) use (
                $companyId, $fyId, $userId, $gstEnabled, $effectiveRegime, $isCompositionPurchase, $itcEligible,
                $isReverseCharge, $inputRcmTaxAmount, $vendorId, $vendor, $supplierInvoiceNo,
                $purchaseDate, $dueDate, $paymentMode, $notes, $isInterstate, $rawItems, $vendorStateCode,
                $taxInclusive, $hasTaxInclusiveCol, $autoRowBarcode, $barcodeAllowDuplicate, $enableItemPictureAgainstBarcode, $enableBarcodeModule, $hasPurchaseBarcodeCol,
                $useSplitSettlement, $rawSettlements, $rawBillAdjustments
            ) {
                $purchaseNumber = NumberingEngine::getNextNumber($companyId, $fyId, 'purchase');

                $allowItemDiscount = GlobalSettingsService::isPurchaseItemDiscountEnabled((int)$companyId);
                $allowItemDiscountPct = GlobalSettingsService::isPurchaseItemDiscountPercentEnabled((int)$companyId);
                $allowGridSalePriceSync = GlobalSettingsService::isSetSalePriceInPurchaseEnabled((int)$companyId)
                    && GlobalSettingsService::getSetSalePriceDisplayMode((int)$companyId) === GlobalSettingsService::SALE_PRICE_MODE_GRID
                    && \App\Services\PermissionService::can(null, 'items.edit');
                $gridSalePriceUpdates = [];
                $grossTotal = 0.00;
                $itemDiscountTotal = 0.00;
                $taxableTotal = 0.00;
                $cgstTotal = 0.00;
                $sgstTotal = 0.00;
                $igstTotal = 0.00;
                $processedItems = [];
                $usedBillBarcodes = [];

                foreach ($rawItems as $raw) {
                    $itemId = (int)($raw['item_id'] ?? 0);
                    $qty = (float)($raw['quantity'] ?? 0);
                    $rate = (float)($raw['rate'] ?? 0);
                    $rawMode = strtolower(trim((string)($raw['discount_mode'] ?? 'percent')));
                    if (!$allowItemDiscount && !$allowItemDiscountPct) {
                        $discPct = 0.0;
                        $discAmt = 0.0;
                        $discMode = 'percent';
                    } elseif ($allowItemDiscount && !$allowItemDiscountPct) {
                        $discPct = 0.0;
                        $discAmt = max(0.0, (float)($raw['discount_amount'] ?? 0));
                        $discMode = 'amount';
                    } elseif (!$allowItemDiscount && $allowItemDiscountPct) {
                        $discPct = max(0.0, (float)($raw['discount_percent'] ?? 0));
                        $discAmt = 0.0;
                        $discMode = 'percent';
                    } else {
                        $discPct = max(0.0, (float)($raw['discount_percent'] ?? 0));
                        $discAmt = max(0.0, (float)($raw['discount_amount'] ?? 0));
                        $discMode = ($rawMode === 'amount') ? 'amount' : 'percent';
                    }
                    $gstRate = (float)($raw['gst_rate'] ?? 0);

                    if ($itemId <= 0 || $qty <= 0) continue;

                    $itemRecord = $this->itemModel->find($itemId);
                    $itemName = $itemRecord ? $itemRecord['name'] : ($raw['item_name'] ?? 'Item');
                    $hsnSac = $itemRecord ? $itemRecord['hsn_sac'] : null;
                    $unitName = $raw['unit_name'] ?? 'PCS';

                    $computed = GstEngine::computeLineItem($qty, $rate, $discPct, $discAmt, $gstRate, $isInterstate, $gstEnabled, $discMode, $taxInclusive);

                    $grossTotal += $computed['gross_amount'];
                    $itemDiscountTotal += $computed['discount_amount'];
                    $taxableTotal += $computed['taxable_amount'];
                    $cgstTotal += $computed['cgst_amount'];
                    $sgstTotal += $computed['sgst_amount'];
                    $igstTotal += $computed['igst_amount'];

                    $submittedBarcode = trim((string)($raw['barcode'] ?? ''));
                    $isAutoRowBarcode = !empty($raw['barcode_auto']) && (string)$raw['barcode_auto'] === '1';
                    $rowBarcode = null;
                    $rowUnitBarcodes = [];
                    $rowUnitPictures = [];

                    if ($enableItemPictureAgainstBarcode || $autoRowBarcode) {
                        $decodedUnits = json_decode((string)($raw['unit_barcodes_json'] ?? '[]'), true);
                        $decodedUnits = is_array($decodedUnits) ? $decodedUnits : [];
                        if ($enableItemPictureAgainstBarcode) {
                            $decodedPics = json_decode((string)($raw['unit_pictures_json'] ?? '{}'), true);
                            $rowUnitPictures = is_array($decodedPics) ? $decodedPics : [];
                        }
                        $rowUnitBarcodes = BarcodeService::allocateLineBarcodes(
                            $db,
                            (int)$companyId,
                            $itemId,
                            (string)($itemRecord['barcode'] ?? ''),
                            $qty,
                            $submittedBarcode,
                            $decodedUnits,
                            $barcodeAllowDuplicate,
                            $usedBillBarcodes,
                            null,
                            null
                        );
                        $rowBarcode = $rowUnitBarcodes[0]['barcode'] ?? $submittedBarcode;
                    } elseif ($enableBarcodeModule && $submittedBarcode !== '') {
                        $rowUnitBarcodes = BarcodeService::allocateLineBarcodes(
                            $db,
                            (int)$companyId,
                            $itemId,
                            (string)($itemRecord['barcode'] ?? ''),
                            $qty,
                            $submittedBarcode,
                            [],
                            false,
                            $usedBillBarcodes,
                            null,
                            null
                        );
                        $rowBarcode = $rowUnitBarcodes[0]['barcode'] ?? $submittedBarcode;
                    } elseif ($submittedBarcode !== '') {
                        $rowBarcode = $submittedBarcode;
                    }

                    $rowSellingRate = ($allowGridSalePriceSync && isset($raw['sale_price']) && is_numeric($raw['sale_price']) && (float)$raw['sale_price'] > 0)
                        ? round((float)$raw['sale_price'], 2)
                        : (float)($itemRecord['selling_rate'] ?? 0);
                    $rowMrp = (float)($itemRecord['mrp'] ?? 0);

                    $processedItems[] = [
                        'item_id' => $itemId,
                        'item_name' => $itemName,
                        'barcode' => $rowBarcode,
                        'hsn_sac' => $hsnSac,
                        'quantity' => $qty,
                        'unit_name' => $unitName,
                        'rate' => $rate,
                        'discount_percent' => $computed['discount_percent'],
                        'discount_amount' => $computed['discount_amount'],
                        'taxable_amount' => $computed['taxable_amount'],
                        'gst_rate' => $computed['gst_rate'],
                        'cgst_rate' => $computed['cgst_rate'],
                        'cgst_amount' => $computed['cgst_amount'],
                        'sgst_rate' => $computed['sgst_rate'],
                        'sgst_amount' => $computed['sgst_amount'],
                        'igst_rate' => $computed['igst_rate'],
                        'igst_amount' => $computed['igst_amount'],
                        'total_amount' => $computed['total_amount'],
                        '_row_selling_rate' => $rowSellingRate,
                        '_row_mrp' => $rowMrp,
                        '_unit_barcodes' => $rowUnitBarcodes,
                        '_unit_pictures' => $rowUnitPictures,
                    ];

                    if ($allowGridSalePriceSync && !empty($raw['sale_price_modified']) && (string)$raw['sale_price_modified'] === '1') {
                        $gridSalePriceUpdates[$itemId] = [
                            'item_id' => $itemId,
                            'quantity' => $qty,
                            'rate' => $rate,
                            'taxable_amount' => $isCompositionPurchase ? $computed['total_amount'] : $computed['taxable_amount'],
                            'mode' => strtolower(trim((string)($raw['sale_price_mode'] ?? 'manual'))),
                            'markup_percent' => $raw['sale_markup_percent'] ?? null,
                            'sale_price' => $raw['sale_price'] ?? null,
                        ];
                    }
                }

                if (empty($processedItems)) {
                    throw new Exception("Bill must contain at least one valid line item.");
                }

                $adjResult = BillAdjustmentService::computeVoucherAdjustments(
                    (int)$companyId,
                    'purchase',
                    $processedItems,
                    $rawBillAdjustments,
                    $isInterstate,
                    $gstEnabled,
                    $isCompositionPurchase
                );
                $taxableTotal = $adjResult['net_taxable_total'];
                $cgstTotal = $adjResult['cgst_total'];
                $sgstTotal = $adjResult['sgst_total'];
                $igstTotal = $adjResult['igst_total'];
                $totalTax = $adjResult['total_tax'];
                $rcmTaxAmount = $isReverseCharge ? ($inputRcmTaxAmount > 0 ? $inputRcmTaxAmount : $totalTax) : 0.00;
                $preRound = $adjResult['pre_round_total'];
                $grandTotal = $adjResult['grand_total'];
                $roundOff = $adjResult['round_off'];
                $inventoryCapNet = (float)($adjResult['inventory_cap_net'] ?? 0.00);
                $totalItemsStockBase = 0.0;
                foreach ($processedItems as $_pi) {
                    $totalItemsStockBase += $isCompositionPurchase ? (float)$_pi['total_amount'] : (float)$_pi['taxable_amount'];
                }

                $splitResult = null;
                if ($useSplitSettlement) {
                    $splitResult = \App\Services\VoucherSettlementService::parseAndValidateSplits(
                        (int)$companyId,
                        $rawSettlements,
                        (float)$grandTotal
                    );
                    $paidAmount = $splitResult['total_settled'];
                    $balanceAmount = $splitResult['balance_due'];
                    $paymentStatus = $splitResult['payment_status'];
                    $paymentMode = $splitResult['header_payment_mode'];
                } else {
                    $paidAmount = (float)$this->request->input('paid_amount', 0.00);
                    if ($paymentMode === 'cash' || $paymentMode === 'upi' || $paymentMode === 'bank') {
                        $paidAmount = $grandTotal;
                    } else {
                        $paidAmount = max(0.00, min($grandTotal, round($paidAmount, 2)));
                    }
                    $balanceAmount = max(0, round($grandTotal - $paidAmount, 2));
                    $paymentStatus = ($balanceAmount == 0) ? 'paid' : (($paidAmount > 0) ? 'partial' : 'unpaid');
                }

                // 1. Insert Purchase
                if ($hasTaxInclusiveCol) {
                    $sqlPur = "INSERT INTO `purchases` 
                        (`company_id`, `financial_year_id`, `purchase_number`, `supplier_invoice_number`, `purchase_date`, `due_date`, `vendor_id`, `vendor_name`, `vendor_gstin`, `vendor_state`, `vendor_state_code`, `is_interstate`, `tax_inclusive`, `gst_regime`, `itc_eligible`, `is_reverse_charge`, `rcm_tax_amount`, `payment_mode`, `gross_amount`, `discount_amount`, `taxable_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`, `total_tax_amount`, `round_off`, `grand_total`, `paid_amount`, `balance_amount`, `payment_status`, `notes`, `status`, `created_by`) 
                        VALUES 
                        (:comp_id, :fy_id, :pnum, :sinv, :pdate, :due, :vid, :vname, :vgst, :vstate, :vcode, :is_inter, :tax_incl, :gst_regime, :itc_elig, :is_rcm, :rcm_tax, :pmode, :gross, :disc_amt, :taxable, :cgst, :sgst, :igst, :tax_amt, :round_off, :grand, :paid, :balance, :pstatus, :notes, 'active', :created_by)";
                } else {
                    $sqlPur = "INSERT INTO `purchases` 
                        (`company_id`, `financial_year_id`, `purchase_number`, `supplier_invoice_number`, `purchase_date`, `due_date`, `vendor_id`, `vendor_name`, `vendor_gstin`, `vendor_state`, `vendor_state_code`, `is_interstate`, `gst_regime`, `itc_eligible`, `is_reverse_charge`, `rcm_tax_amount`, `payment_mode`, `gross_amount`, `discount_amount`, `taxable_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`, `total_tax_amount`, `round_off`, `grand_total`, `paid_amount`, `balance_amount`, `payment_status`, `notes`, `status`, `created_by`) 
                        VALUES 
                        (:comp_id, :fy_id, :pnum, :sinv, :pdate, :due, :vid, :vname, :vgst, :vstate, :vcode, :is_inter, :gst_regime, :itc_elig, :is_rcm, :rcm_tax, :pmode, :gross, :disc_amt, :taxable, :cgst, :sgst, :igst, :tax_amt, :round_off, :grand, :paid, :balance, :pstatus, :notes, 'active', :created_by)";
                }

                $purParams = [
                    'comp_id' => $companyId,
                    'fy_id' => $fyId,
                    'pnum' => $purchaseNumber,
                    'sinv' => $supplierInvoiceNo,
                    'pdate' => $purchaseDate,
                    'due' => $dueDate,
                    'vid' => $vendorId,
                    'vname' => $vendor['name'],
                    'vgst' => $vendor['gstin'],
                    'vstate' => $vendor['state'],
                    'vcode' => $vendorStateCode,
                    'is_inter' => $isInterstate ? 1 : 0,
                    'gst_regime' => $effectiveRegime,
                    'itc_elig' => $itcEligible,
                    'is_rcm' => $isReverseCharge,
                    'rcm_tax' => $rcmTaxAmount,
                    'pmode' => $paymentMode,
                    'gross' => $grossTotal,
                    'disc_amt' => round($itemDiscountTotal, 2),
                    'taxable' => $taxableTotal,
                    'cgst' => $cgstTotal,
                    'sgst' => $sgstTotal,
                    'igst' => $igstTotal,
                    'tax_amt' => $totalTax,
                    'round_off' => $roundOff,
                    'grand' => $grandTotal,
                    'paid' => $paidAmount,
                    'balance' => $balanceAmount,
                    'pstatus' => $paymentStatus,
                    'notes' => $notes,
                    'created_by' => $userId
                ];
                if ($hasTaxInclusiveCol) {
                    $purParams['tax_incl'] = $taxInclusive ? 1 : 0;
                }
                $db->execute($sqlPur, $purParams);

                $purchaseId = $db->lastInsertId();

                // 2. Insert Purchase Items & Record Inward Stock Movement
                if ($hasPurchaseBarcodeCol) {
                    $stmtItem = $db->getConnection()->prepare(
                        "INSERT INTO `purchase_items` 
                         (`company_id`, `purchase_id`, `item_id`, `item_name`, `barcode`, `hsn_sac`, `quantity`, `unit_name`, `rate`, `discount_percent`, `discount_amount`, `taxable_amount`, `gst_rate`, `cgst_rate`, `cgst_amount`, `sgst_rate`, `sgst_amount`, `igst_rate`, `igst_amount`, `total_amount`) 
                         VALUES 
                         (:company_id, :purchase_id, :item_id, :item_name, :barcode, :hsn_sac, :quantity, :unit_name, :rate, :discount_percent, :discount_amount, :taxable_amount, :gst_rate, :cgst_rate, :cgst_amount, :sgst_rate, :sgst_amount, :igst_rate, :igst_amount, :total_amount)"
                    );
                } else {
                    $stmtItem = $db->getConnection()->prepare(
                        "INSERT INTO `purchase_items` 
                         (`company_id`, `purchase_id`, `item_id`, `item_name`, `hsn_sac`, `quantity`, `unit_name`, `rate`, `discount_percent`, `discount_amount`, `taxable_amount`, `gst_rate`, `cgst_rate`, `cgst_amount`, `sgst_rate`, `sgst_amount`, `igst_rate`, `igst_amount`, `total_amount`) 
                         VALUES 
                         (:company_id, :purchase_id, :item_id, :item_name, :hsn_sac, :quantity, :unit_name, :rate, :discount_percent, :discount_amount, :taxable_amount, :gst_rate, :cgst_rate, :cgst_amount, :sgst_rate, :sgst_amount, :igst_rate, :igst_amount, :total_amount)"
                    );
                }

                foreach ($processedItems as $pItem) {
                    $rowSellingRate = (float)($pItem['_row_selling_rate'] ?? 0);
                    $rowMrp = (float)($pItem['_row_mrp'] ?? 0);
                    $rowUnitBarcodes = is_array($pItem['_unit_barcodes'] ?? null) ? $pItem['_unit_barcodes'] : [];
                    $rowUnitPictures = is_array($pItem['_unit_pictures'] ?? null) ? $pItem['_unit_pictures'] : [];
                    $rowBarcode = $pItem['barcode'] ?? null;
                    $insertData = $pItem;
                    unset($insertData['_row_selling_rate'], $insertData['_row_mrp'], $insertData['_unit_barcodes'], $insertData['_unit_pictures']);
                    if (!$hasPurchaseBarcodeCol) {
                        unset($insertData['barcode']);
                    }
                    $stmtItem->execute(array_merge(['company_id' => $companyId, 'purchase_id' => $purchaseId], $insertData));
                    $purchaseItemId = $db->lastInsertId();

                    $recordedItemBarcodeId = null;
                    if (!empty($rowUnitBarcodes)) {
                        $recordedUnits = [];
                        foreach ($rowUnitBarcodes as $uRow) {
                            $uQty = isset($uRow['unit_qty']) ? (float)$uRow['unit_qty'] : ($barcodeAllowDuplicate ? 1.0 : (float)$pItem['quantity']);
                            $uBcId = BarcodeService::recordItemBarcode(
                                $db,
                                (int)$companyId,
                                (int)$pItem['item_id'],
                                (string)$uRow['barcode'],
                                (int)$purchaseId,
                                (int)$purchaseItemId,
                                (float)$pItem['rate'],
                                $rowSellingRate > 0 ? $rowSellingRate : null,
                                $rowMrp > 0 ? $rowMrp : null,
                                (int)$fyId,
                                $uQty,
                                (int)($uRow['unit_seq'] ?? 1)
                            );
                            if ($recordedItemBarcodeId === null && $uBcId !== null) {
                                $recordedItemBarcodeId = $uBcId;
                            }
                            $recordedUnits[] = [
                                'unit_seq' => (int)$uRow['unit_seq'],
                                'barcode' => (string)$uRow['barcode'],
                                'item_barcode_id' => $uBcId,
                            ];
                        }
                        if (!$barcodeAllowDuplicate && !empty($rowBarcode)) {
                            $db->execute(
                                "UPDATE `items` SET `barcode` = :bc WHERE `id` = :iid AND `company_id` = :cid AND (`barcode` IS NULL OR TRIM(`barcode`) = '')",
                                ['bc' => (string)$rowBarcode, 'iid' => (int)$pItem['item_id'], 'cid' => (int)$companyId]
                            );
                        }
                        if ($enableItemPictureAgainstBarcode && !empty($rowUnitPictures)) {
                            BarcodePictureService::persistPurchaseItemPictures(
                                $db,
                                (int)$companyId,
                                (int)$purchaseId,
                                (int)$purchaseItemId,
                                (int)$pItem['item_id'],
                                $recordedUnits,
                                $rowUnitPictures,
                                (int)$userId
                            );
                        }
                    } elseif ($autoRowBarcode && !empty($rowBarcode)) {
                        $recordedItemBarcodeId = BarcodeService::recordItemBarcode(
                            $db,
                            (int)$companyId,
                            (int)$pItem['item_id'],
                            (string)$rowBarcode,
                            (int)$purchaseId,
                            (int)$purchaseItemId,
                            (float)$pItem['rate'],
                            $rowSellingRate > 0 ? $rowSellingRate : null,
                            $rowMrp > 0 ? $rowMrp : null,
                            (int)$fyId,
                            (float)$pItem['quantity'],
                            1
                        );
                    }

                    // Record Inward Stock Movement (with purchase-batch barcode linkage)
                    // Regular GST: net unit cost excludes recoverable Input GST ITC
                    // Composition GST: non-creditable supplier GST is part of landed inventory cost!
                    $movementCostBase = $isCompositionPurchase ? (float)$pItem['total_amount'] : (float)$pItem['taxable_amount'];
                    if (abs($inventoryCapNet) > 0.0001 && $totalItemsStockBase > 0.0001) {
                        $movementCostBase = max(0.0, round($movementCostBase + BillAdjustmentService::computeItemCapitalizedAdjustment($movementCostBase, $totalItemsStockBase, $inventoryCapNet), 2));
                    }
                    $effectiveUnitCost = $pItem['quantity'] > 0
                        ? round($movementCostBase / $pItem['quantity'], 2)
                        : $pItem['rate'];
                    StockEngine::recordMovement(
                        $companyId,
                        $fyId,
                        $pItem['item_id'],
                        'purchase',
                        $purchaseId,
                        $purchaseItemId,
                        $purchaseDate,
                        $pItem['quantity'],
                        0.000,
                        $effectiveUnitCost,
                        $movementCostBase,
                        "Purchase Bill {$purchaseNumber}",
                        $recordedItemBarcodeId,
                        !empty($rowBarcode) ? (string)$rowBarcode : null
                    );

                    // Auto-sync item purchase_rate if not already set in item master
                    $db->execute(
                        "UPDATE `items` SET `purchase_rate` = :rate WHERE `id` = :item_id AND `company_id` = :comp_id AND (`purchase_rate` IS NULL OR `purchase_rate` <= 0)",
                        ['rate' => $pItem['rate'], 'item_id' => $pItem['item_id'], 'comp_id' => $companyId]
                    );
                }

                if ($allowGridSalePriceSync && !empty($gridSalePriceUpdates)) {
                    $this->applyGridSalePriceUpdates($db, (int)$companyId, (int)$userId, $purchaseNumber, $gridSalePriceUpdates);
                }

                // 3. Automated Double-Entry Ledger Posting
                $vendorAccountId = AccountingEngine::getVendorAccountId($companyId, $vendorId, $vendor['name']);
                $purchaseAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Purchase Account', 'expenses', 16);
                $roundOffAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Round Off Account', 'expenses', 18);

                $ledgerLines = [];

                // Debit Purchase Account & Bill Adjustment Ledger Lines
                if (!empty($adjResult['adjustments'])) {
                    $ledgerLines = array_merge(
                        $ledgerLines,
                        BillAdjustmentService::buildRevenueAndAdjustmentLedgerLines((int)$companyId, 'purchase', $purchaseNumber, $adjResult, $purchaseAccountId)
                    );
                } else {
                    $ledgerLines[] = ['account_id' => $purchaseAccountId, 'debit' => $taxableTotal, 'credit' => 0.00, 'narration' => "Purchase Value {$purchaseNumber}"];
                }

                // Debit Input GST Accounts (Regular GST) OR Non-Creditable Purchase GST Cost (Composition GST — ZERO ITC!)
                if ($gstEnabled && $totalTax > 0) {
                    if ($isCompositionPurchase) {
                        $nonCreditGstId = AccountingEngine::getOrCreateAccount($companyId, 'Non-Creditable Purchase GST (Composition Cost)', 'expenses', 16);
                        $ledgerLines[] = ['account_id' => $nonCreditGstId, 'debit' => $totalTax, 'credit' => 0.00, 'narration' => "Non-creditable Purchase GST (ITC Ineligible) on {$purchaseNumber}"];
                    } elseif ($isInterstate) {
                        $inputIgstId = AccountingEngine::getOrCreateAccount($companyId, 'Input IGST', 'liabilities', 8);
                        $ledgerLines[] = ['account_id' => $inputIgstId, 'debit' => $igstTotal, 'credit' => 0.00, 'narration' => "Input IGST on {$purchaseNumber}"];
                    } else {
                        $inputCgstId = AccountingEngine::getOrCreateAccount($companyId, 'Input CGST', 'liabilities', 8);
                        $inputSgstId = AccountingEngine::getOrCreateAccount($companyId, 'Input SGST', 'liabilities', 8);
                        $ledgerLines[] = ['account_id' => $inputCgstId, 'debit' => $cgstTotal, 'credit' => 0.00, 'narration' => "Input CGST on {$purchaseNumber}"];
                        $ledgerLines[] = ['account_id' => $inputSgstId, 'debit' => $sgstTotal, 'credit' => 0.00, 'narration' => "Input SGST on {$purchaseNumber}"];
                    }
                }

                // Reverse Charge Mechanism (RCM) Liability posting (tracked separately for CMP-08 / GSTR-4; non-creditable for Composition)
                if ($isReverseCharge && $rcmTaxAmount > 0) {
                    $rcmExpId = AccountingEngine::getOrCreateAccount($companyId, 'RCM GST Expense (Non-Creditable)', 'expenses', 16);
                    $rcmLiabId = AccountingEngine::getOrCreateAccount($companyId, 'Reverse Charge GST Liability', 'liabilities', 8);
                    $ledgerLines[] = ['account_id' => $rcmExpId, 'debit' => $rcmTaxAmount, 'credit' => 0.00, 'narration' => "RCM GST Expense on {$purchaseNumber}"];
                    $ledgerLines[] = ['account_id' => $rcmLiabId, 'debit' => 0.00, 'credit' => $rcmTaxAmount, 'narration' => "Reverse Charge GST Payable on {$purchaseNumber}"];
                }

                // Round Off adjustment
                if ($roundOff > 0) {
                    $ledgerLines[] = ['account_id' => $roundOffAccountId, 'debit' => $roundOff, 'credit' => 0.00, 'narration' => "Round off {$purchaseNumber}"];
                } elseif ($roundOff < 0) {
                    $ledgerLines[] = ['account_id' => $roundOffAccountId, 'debit' => 0.00, 'credit' => abs($roundOff), 'narration' => "Round off {$purchaseNumber}"];
                }

                // Credit Vendor / Cash / Bank Account (Grand Total)
                if ($splitResult !== null) {
                    $ledgerLines = array_merge(
                        $ledgerLines,
                        \App\Services\VoucherSettlementService::buildLedgerLines('purchase', $purchaseNumber, $vendorAccountId, $splitResult)
                    );
                } elseif ($paymentMode === 'cash') {
                    $cashId = AccountingEngine::getPrimaryCashAccountId($companyId);
                    $ledgerLines[] = ['account_id' => $cashId, 'debit' => 0.00, 'credit' => $grandTotal, 'narration' => "Cash Paid for {$purchaseNumber}"];
                } elseif ($paymentMode === 'bank' || $paymentMode === 'upi') {
                    $bankId = AccountingEngine::getPrimaryBankAccountId($companyId);
                    $ledgerLines[] = ['account_id' => $bankId, 'debit' => 0.00, 'credit' => $grandTotal, 'narration' => "Bank Paid for {$purchaseNumber}"];
                } else {
                    $ledgerLines[] = ['account_id' => $vendorAccountId, 'debit' => 0.00, 'credit' => $grandTotal, 'narration' => "Credit Purchase {$purchaseNumber}"];
                    if ($paidAmount > 0) {
                        $ledgerLines[] = ['account_id' => $vendorAccountId, 'debit' => $paidAmount, 'credit' => 0.00, 'narration' => "Partial Payment Made on {$purchaseNumber}"];
                        if ($paymentMode === 'cheque') {
                            $bankId = AccountingEngine::getPrimaryBankAccountId($companyId);
                            $ledgerLines[] = ['account_id' => $bankId, 'debit' => 0.00, 'credit' => $paidAmount, 'narration' => "Partial Cheque Paid for {$purchaseNumber}"];
                        } else {
                            $cashId = AccountingEngine::getPrimaryCashAccountId($companyId);
                            $ledgerLines[] = ['account_id' => $cashId, 'debit' => 0.00, 'credit' => $paidAmount, 'narration' => "Partial Cash Paid for Credit Purchase {$purchaseNumber}"];
                        }
                    }
                }

                AccountingEngine::postVoucher($companyId, $fyId, 'purchase', $purchaseId, $purchaseNumber, $purchaseDate, $ledgerLines);

                if ($splitResult !== null) {
                    \App\Services\VoucherSettlementService::saveVoucherSettlements(
                        $db,
                        (int)$companyId,
                        (int)$fyId,
                        'purchase',
                        (int)$purchaseId,
                        $splitResult['entries']
                    );
                }
                if (!empty($adjResult['adjustments'])) {
                    BillAdjustmentService::saveVoucherAdjustments(
                        $db,
                        (int)$companyId,
                        (int)$fyId,
                        'purchase',
                        (int)$purchaseId,
                        $adjResult['adjustments']
                    );
                }

                $db->execute(
                    "UPDATE `purchases` SET `initial_paid_amount` = :init_paid WHERE `id` = :id AND `company_id` = :cid",
                    ['init_paid' => $paidAmount, 'id' => $purchaseId, 'cid' => $companyId]
                );
                SettlementEngine::reconcileVendorPayables((int)$companyId, (int)$vendorId, $db);

                AuditLog::log('Purchase Created', 'Purchases', $purchaseId, ['purchase_number' => $purchaseNumber, 'grand_total' => $grandTotal]);
                return $purchaseId;
            });

            $allocMsg = '';
            if (GlobalSettingsService::isPreOrderEnabled((int)$companyId)) {
                try {
                    $allocRes = PreOrderService::allocateFromPurchase((int)$companyId, (int)$purchaseId, (int)$userId);
                    if (!empty($allocRes['allocated_count'])) {
                        $allocMsg = " {$allocRes['allocated_qty']} unit(s) automatically allocated to {$allocRes['allocated_count']} Pre-Order booking(s).";
                    }
                } catch (\Throwable $allocErr) {
                    error_log('PreOrder auto-allocation after purchase store warning: ' . $allocErr->getMessage());
                }
            }

            $this->flash('success', "Purchase Bill recorded successfully. Inventory stock has been updated." . $allocMsg);
            $this->redirect('/purchases/view/' . $purchaseId);

        } catch (Exception $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/purchases/create');
        }
    }

    public function viewBill(int $id): void
    {
        SettlementEngine::syncCompanyIfNeeded((int)Session::getCompanyId());
        $purchase = $this->purchaseModel->getPurchaseWithItems($id);
        if (!$purchase) {
            $this->flash('danger', 'Purchase bill not found.');
            $this->redirect('/purchases');
        }
        if (!\App\Services\PermissionService::canAccessRecord(isset($purchase['created_by']) ? (int)$purchase['created_by'] : null)) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to access this purchase bill.');
        }

        $settlementBreakdown = \App\Services\VoucherSettlementService::getVoucherSettlements((int)Session::getCompanyId(), 'purchase', (int)$purchase['id']);
        $billAdjustments = BillAdjustmentService::getVoucherAdjustments((int)Session::getCompanyId(), 'purchase', (int)$purchase['id']);

        $this->view('transactions.purchases.view', [
            'pageTitle' => 'Purchase ' . $purchase['purchase_number'],
            'purchase' => $purchase,
            'settlementBreakdown' => $settlementBreakdown,
            'billAdjustments' => $billAdjustments,
        ]);
    }

    public function cancel(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $userId = Session::getUserId();
        $reason = trim($this->request->input('cancelled_reason', 'Cancelled by User'));

        $purchase = $this->purchaseModel->find($id);
        if (!$purchase) {
            $this->flash('danger', 'Purchase bill not found.');
            $this->redirect('/purchases');
        }
        if (!\App\Services\PermissionService::canAccessRecord(isset($purchase['created_by']) ? (int)$purchase['created_by'] : null)) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to cancel this purchase bill.');
        }

        if ($purchase['status'] === 'cancelled') {
            $this->flash('warning', 'Purchase is already cancelled.');
            $this->redirect('/purchases/view/' . $id);
        }
        try {
            \App\Services\FinancialYearService::assertWritable((int)$companyId, (int)$purchase['financial_year_id'], null, 'cancel this purchase bill');
        } catch (\Throwable $fyErr) {
            $this->flash('danger', $fyErr->getMessage());
            $this->redirect('/purchases/view/' . $id);
            return;
        }

        $db = Database::getInstance();
        SettlementEngine::ensureSchema();
        try {
            $db->transaction(function(Database $db) use ($companyId, $userId, $id, $purchase, $reason) {
                PreOrderService::reconcilePurchaseReversal($db, (int)$companyId, (int)$id, (int)$userId);

                $db->execute(
                    "UPDATE `purchases` 
                     SET `status` = 'cancelled', `cancelled_reason` = :reason, `cancelled_by` = :uid, `cancelled_at` = NOW() 
                     WHERE `id` = :id AND `company_id` = :comp_id",
                    ['reason' => $reason, 'uid' => $userId, 'id' => $id, 'comp_id' => $companyId]
                );

                StockEngine::cancelTransactionMovements($companyId, 'purchase', $id);
                AccountingEngine::cancelVoucher($companyId, 'purchase', $id);
                BarcodeService::deletePurchaseItemBarcodes($db, (int)$companyId, (int)$id);
                $db->execute("DELETE FROM `payment_allocations` WHERE `company_id` = :comp_id AND `purchase_id` = :id", ['comp_id' => $companyId, 'id' => $id]);
                if (!empty($purchase['vendor_id'])) {
                    SettlementEngine::reconcileVendorPayables((int)$companyId, (int)$purchase['vendor_id'], $db);
                }

                AuditLog::log('Purchase Cancelled', 'Purchases', $id, ['purchase_number' => $purchase['purchase_number']]);
            });

            $this->flash('success', "Purchase [{$purchase['purchase_number']}] cancelled. Inward stock and ledger entries have been reversed.");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect('/purchases/view/' . $id);
    }

    public function edit(int $id): void
    {
        $companyId = Session::getCompanyId();
        $purchase = $this->purchaseModel->getPurchaseWithItems($id);
        if (!$purchase || (int)$purchase['company_id'] !== $companyId) {
            $this->flash('danger', 'Purchase bill not found.');
            $this->redirect('/purchases');
            return;
        }
        if (!\App\Services\PermissionService::canAccessRecord(isset($purchase['created_by']) ? (int)$purchase['created_by'] : null)) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to edit this purchase bill.');
        }

        $vendors = $this->vendorModel->getVendorsWithOutstanding();
        $items = $this->itemModel->getItemsWithDetails();
        $unitModel = new Unit();
        $units = $unitModel->getAvailableUnits($companyId);
        $groupModel = new ItemGroup();
        $groups = $groupModel->all([], 'name ASC');

        $barcodeAutoPerRow = BarcodeService::isPurchaseAutoRowBarcodeEnabled((int)$companyId);
        $enableItemPictureAgainstBarcode = GlobalSettingsService::isItemPictureAgainstBarcodeEnabled((int)$companyId);
        $needsBarcodeSeq = ($barcodeAutoPerRow || $enableItemPictureAgainstBarcode);
        if ($needsBarcodeSeq || GlobalSettingsService::isBarcodeEnabled((int)$companyId)) {
            BarcodeService::ensureLineLevelBarcodeColumns();
        }
        $bcCfg = $needsBarcodeSeq ? BarcodeService::getConfig((int)$companyId) : BarcodeService::DEFAULT_CONFIG;
        $barcodeAllowDuplicate = !empty($bcCfg['allow_duplicate']);
        $bcPreview = $needsBarcodeSeq ? BarcodeService::previewNextBarcode((int)$companyId) : ['number' => 1000, 'barcode' => '1000'];
        GstCompositionService::ensureSchema();
        SettlementEngine::ensureSchema();
        // Show pure initial bill payment in edit form so voucher allocations are never double-posted on save
        if (array_key_exists('initial_paid_amount', $purchase) && $purchase['initial_paid_amount'] !== null) {
            $purchase['paid_amount'] = (float)$purchase['initial_paid_amount'];
        }
        $purRegime = !empty($purchase['gst_regime'])
            ? (string)$purchase['gst_regime']
            : GstCompositionService::getEffectiveRegimeForDate((int)$companyId, $purchase['purchase_date'] ?? null);
        $isCompositionPurchase = ($purRegime === GstCompositionService::REGIME_COMPOSITION);

        if ($enableItemPictureAgainstBarcode && !empty($purchase['items'])) {
            $unitRows = BarcodePictureService::getUnitBarcodesWithPictures((int)$companyId, (int)$id);
            $byPi = [];
            foreach ($unitRows as $ur) {
                $piId = (int)$ur['purchase_item_id'];
                if (!empty($ur['picture_id']) && ($ur['storage_driver'] ?? '') === BarcodePictureService::DRIVER_OFFLINE_LOCAL) {
                    $ur['image_url'] = url('/api/barcode-pictures/' . (int)$ur['picture_id'] . '/image');
                }
                $byPi[$piId][] = $ur;
            }
            foreach ($purchase['items'] as &$pIt) {
                $pIt['unit_barcodes'] = $byPi[(int)$pIt['id']] ?? [];
            }
            unset($pIt);
        } elseif (($barcodeAutoPerRow || GlobalSettingsService::isBarcodeEnabled((int)$companyId)) && !empty($purchase['items'])) {
            $byPi = BarcodeService::getPurchaseBarcodesByLine(Database::getInstance(), (int)$companyId, (int)$id);
            foreach ($purchase['items'] as &$pIt) {
                $pIt['unit_barcodes'] = $byPi[(int)$pIt['id']] ?? [];
            }
            unset($pIt);
        }

        $enableSettlementWindow = GlobalSettingsService::isPurchaseSettlementWindowEnabled((int)$companyId);
        $settlementModes = $enableSettlementWindow ? \App\Services\VoucherSettlementService::getAvailablePaymentModes((int)$companyId) : [];
        $existingSettlements = $enableSettlementWindow ? \App\Services\VoucherSettlementService::getVoucherSettlements((int)$companyId, 'purchase', (int)$purchase['id']) : [];
        $existingAdjustments = BillAdjustmentService::getVoucherAdjustments((int)$companyId, 'purchase', (int)$purchase['id']);
        $enableBillAdjustments = (GlobalSettingsService::isBillAdjustmentsPurchaseEnabled((int)$companyId) || !empty($existingAdjustments))
            && \App\Services\PermissionService::can(null, 'purchases.use_bill_adjustments');
        $billAdjustmentMasters = $enableBillAdjustments ? BillAdjustmentService::getMasters((int)$companyId, 'purchase', true) : [];
        $submitToken = bin2hex(random_bytes(16));
        Session::set('_purchase_edit_token_' . $purchase['id'], $submitToken);

        $this->view('transactions.purchases.form', [
            'pageTitle' => 'Edit Purchase Bill: ' . $purchase['purchase_number'],
            'purchase' => $purchase,
            'vendors' => $vendors,
            'items' => $items,
            'units' => $units,
            'groups' => $groups,
            'nextPurchaseNumber' => $purchase['purchase_number'],
            'states' => INDIAN_STATES,
            'enableItemDiscount' => GlobalSettingsService::isPurchaseItemDiscountEnabled((int)$companyId),
            'enableItemDiscountPercent' => GlobalSettingsService::isPurchaseItemDiscountPercentEnabled((int)$companyId),
            'taxInclusive' => !empty($purchase['tax_inclusive']),
            'enableSetSalePrice' => GlobalSettingsService::isSetSalePriceInPurchaseEnabled((int)$companyId),
            'setSalePriceMode' => GlobalSettingsService::getSetSalePriceDisplayMode((int)$companyId),
            'barcodeAutoPerRow' => $barcodeAutoPerRow,
            'barcodeAllowDuplicate' => $barcodeAllowDuplicate,
            'enableItemPictureAgainstBarcode' => $enableItemPictureAgainstBarcode,
            'barcodeNextNumber' => (int)($bcPreview['next_number'] ?? $bcCfg['next_number'] ?? 1000),
            'barcodeUsePrefix' => !empty($bcCfg['use_prefix']),
            'barcodePrefix' => (string)($bcCfg['prefix'] ?? ''),
            'isCompositionPurchase' => $isCompositionPurchase,
            'enableSettlementWindow' => $enableSettlementWindow,
            'settlementModes' => $settlementModes,
            'existingSettlements' => $existingSettlements,
            'enableBillAdjustments' => $enableBillAdjustments,
            'billAdjustmentMasters' => $billAdjustmentMasters,
            'existingAdjustments' => $existingAdjustments,
            'submitToken' => $submitToken,
        ]);
    }

    public function update(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $userId = Session::getUserId();
        $gstEnabled = Session::get('gst_enabled', true);
        $companyStateCode = Session::get('company_state_code', '27');

        $purchase = $this->purchaseModel->find($id);
        if (!$purchase || (int)$purchase['company_id'] !== $companyId) {
            $this->flash('danger', 'Purchase bill not found.');
            $this->redirect('/purchases');
            return;
        }
        if (!\App\Services\PermissionService::canAccessRecord(isset($purchase['created_by']) ? (int)$purchase['created_by'] : null)) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to modify this purchase bill.');
        }

        $vendorId = (int)$this->request->input('vendor_id');
        $supplierInvoiceNo = trim($this->request->input('supplier_invoice_number', ''));
        $purchaseDate = parseDateToDb($this->request->input('purchase_date')) ?: date('Y-m-d');
        $purchaseFyId = (int)($purchase['financial_year_id'] ?: $fyId);
        try {
            \App\Services\FinancialYearService::assertWritable((int)$companyId, $purchaseFyId, $purchaseDate, 'update this purchase bill');
        } catch (\Throwable $fyErr) {
            $this->flash('danger', $fyErr->getMessage());
            $this->redirect('/purchases/edit/' . $id);
            return;
        }
        $dueDate = parseDateToDb($this->request->input('due_date'));
        $paymentMode = strtolower(trim((string)$this->request->input('payment_mode', 'credit')));
        $notes = trim($this->request->input('notes', ''));

        $rawItems = $this->request->input('items', []);
        if (empty($vendorId) || empty($rawItems)) {
            $this->flash('danger', 'Please select a vendor and at least one line item.');
            $this->redirect('/purchases/edit/' . $id);
            return;
        }

        $vendor = $this->vendorModel->find($vendorId);
        if (!$vendor) {
            $this->flash('danger', 'Selected vendor does not exist.');
            $this->redirect('/purchases/edit/' . $id);
            return;
        }

        $vendorStateCode = $vendor['state_code'] ?: '27';
        $isInterstate = GstEngine::isInterstate($companyStateCode, $vendorStateCode);

        GstCompositionService::ensureSchema();
        SettlementEngine::ensureSchema();
        $settlementWindowEnabled = GlobalSettingsService::isPurchaseSettlementWindowEnabled((int)$companyId);
        $useSplitSettlement = $settlementWindowEnabled && ((string)$this->request->input('settlement_window_used', '0') === '1');
        if ($useSplitSettlement) {
            \App\Services\VoucherSettlementService::ensureSchema();
        }
        $rawSettlements = $this->request->input('settlements', []);
        if (!is_array($rawSettlements)) {
            $rawSettlements = [];
        }
        $existingPurAdjRows = BillAdjustmentService::getVoucherAdjustments((int)$companyId, 'purchase', (int)$id);
        $existingPurSnapshotsById = [];
        foreach ($existingPurAdjRows as $er) {
            $existingPurSnapshotsById[(int)$er['id']] = $er;
        }
        $billAdjEnabledUpdate = (GlobalSettingsService::isBillAdjustmentsPurchaseEnabled((int)$companyId) || !empty($existingPurAdjRows))
            && \App\Services\PermissionService::can(null, 'purchases.use_bill_adjustments');
        $rawBillAdjustments = $billAdjEnabledUpdate ? $this->request->input('bill_adjustments', []) : [];
        if (!is_array($rawBillAdjustments)) {
            $rawBillAdjustments = [];
        }
        if ($billAdjEnabledUpdate) {
            BillAdjustmentService::ensureSchemaAndPermissions();
        }

        // Duplicate submission guard when Settlement Window token is sent
        $editTokenKey = '_purchase_edit_token_' . $id;
        $editConsumedKey = '_purchase_edit_consumed_' . $id;
        $incomingToken = trim((string)$this->request->input('submit_token', ''));
        $expectedToken = (string)Session::get($editTokenKey, '');
        $lastConsumedToken = (string)Session::get($editConsumedKey, '');
        if ($incomingToken !== '' && (
            ($lastConsumedToken !== '' && hash_equals($lastConsumedToken, $incomingToken))
            || ($expectedToken !== '' && !hash_equals($expectedToken, $incomingToken))
        )) {
            $this->flash('warning', 'This purchase bill update was already submitted. Duplicate submission prevented.');
            $this->redirect('/purchases/view/' . $id);
            return;
        }
        if ($incomingToken !== '') {
            Session::remove($editTokenKey);
            Session::set($editConsumedKey, $incomingToken);
        }
        $effectiveRegime = !empty($purchase['gst_regime'])
            ? (string)$purchase['gst_regime']
            : GstCompositionService::getEffectiveRegimeForDate((int)$companyId, $purchaseDate);
        $isCompositionPurchase = ($effectiveRegime === GstCompositionService::REGIME_COMPOSITION);
        $itcEligible = ($gstEnabled && !$isCompositionPurchase) ? 1 : 0;
        $isReverseCharge = !empty($this->request->input('is_reverse_charge')) ? 1 : 0;
        $inputRcmTaxAmount = max(0.0, round((float)$this->request->input('rcm_tax_amount', 0), 2));

        // Preserve original purchase bill's tax_inclusive pricing basis when editing historical bills
        $taxInclusive = $gstEnabled && !empty($purchase['tax_inclusive']);
        $autoRowBarcode = BarcodeService::isPurchaseAutoRowBarcodeEnabled((int)$companyId);
        $enableItemPictureAgainstBarcode = GlobalSettingsService::isItemPictureAgainstBarcodeEnabled((int)$companyId);
        $enableBarcodeModule = GlobalSettingsService::isBarcodeEnabled((int)$companyId);
        $barcodeAllowDuplicate = ($enableBarcodeModule || $enableItemPictureAgainstBarcode)
            ? !empty(BarcodeService::getConfig((int)$companyId)['allow_duplicate'])
            : false;
        if ($autoRowBarcode || $enableItemPictureAgainstBarcode || $enableBarcodeModule) {
            BarcodeService::ensureSchemaAndPermissions();
            BarcodeService::ensureLineLevelBarcodeColumns();
        }
        if ($enableItemPictureAgainstBarcode) {
            BarcodePictureService::ensureSchema();
        }
        $hasPurchaseBarcodeCol = BarcodeService::hasPurchaseItemBarcodeColumn();
        $db = Database::getInstance();
        $oldPicturesById = BarcodePictureService::getExistingPicturesByIdForPurchase($db, (int)$companyId, (int)$id);

        try {
            $db->transaction(function(Database $db) use (
                $companyId, $fyId, $purchaseFyId, $userId, $gstEnabled, $effectiveRegime, $isCompositionPurchase, $itcEligible,
                $isReverseCharge, $inputRcmTaxAmount, $id, $purchase, $vendorId, $vendor, $supplierInvoiceNo,
                $purchaseDate, $dueDate, $paymentMode, $notes, $isInterstate, $rawItems, $vendorStateCode,
                $taxInclusive, $autoRowBarcode, $barcodeAllowDuplicate, $enableItemPictureAgainstBarcode, $enableBarcodeModule, $hasPurchaseBarcodeCol,
                $useSplitSettlement, $rawSettlements, $oldPicturesById, $rawBillAdjustments, $existingPurSnapshotsById
            ) {
                $purchaseNumber = $purchase['purchase_number'];

                // Snapshot existing purchase lines & barcodes BEFORE replacing lines so we preserve
                // existing/referenced barcodes, keep original barcodes on qty increase, and block unsafe reductions.
                $oldPurchaseItems = $db->fetchAll(
                    "SELECT `id`, `item_id`, `item_name`, `quantity` FROM `purchase_items` WHERE `company_id` = :cid AND `purchase_id` = :pid ORDER BY `id` ASC",
                    ['cid' => $companyId, 'pid' => $id]
                );
                $oldPurchaseItemsById = [];
                $unmatchedOldLineIdsByItem = [];
                foreach ($oldPurchaseItems as $opi) {
                    $oid = (int)$opi['id'];
                    $oldPurchaseItemsById[$oid] = $opi;
                    $unmatchedOldLineIdsByItem[(int)$opi['item_id']][] = $oid;
                }
                $existingBarcodesByLine = BarcodeService::getPurchaseBarcodesByLine($db, (int)$companyId, (int)$id);
                $existingBarcodesByCode = [];
                $existingBarcodeById = [];
                foreach ($existingBarcodesByLine as $lineId => $bcList) {
                    foreach ($bcList as $bcRow) {
                        $existingBarcodeById[(int)$bcRow['id']] = $bcRow;
                        $bcKey = strtolower(trim((string)($bcRow['barcode'] ?? '')));
                        if ($bcKey !== '') {
                            $existingBarcodesByCode[$bcKey] = $bcRow;
                        }
                    }
                }
                $claimedOldLineIds = [];

                $allowItemDiscount = GlobalSettingsService::isPurchaseItemDiscountEnabled((int)$companyId);
                $allowItemDiscountPct = GlobalSettingsService::isPurchaseItemDiscountPercentEnabled((int)$companyId);
                $allowGridSalePriceSync = GlobalSettingsService::isSetSalePriceInPurchaseEnabled((int)$companyId)
                    && GlobalSettingsService::getSetSalePriceDisplayMode((int)$companyId) === GlobalSettingsService::SALE_PRICE_MODE_GRID
                    && \App\Services\PermissionService::can(null, 'items.edit');
                $gridSalePriceUpdates = [];
                $grossTotal = 0.00;
                $itemDiscountTotal = 0.00;
                $taxableTotal = 0.00;
                $cgstTotal = 0.00;
                $sgstTotal = 0.00;
                $igstTotal = 0.00;
                $processedItems = [];
                $usedBillBarcodes = [];

                foreach ($rawItems as $raw) {
                    $itemId = (int)($raw['item_id'] ?? 0);
                    $qty = (float)($raw['quantity'] ?? 0);
                    $rate = (float)($raw['rate'] ?? 0);
                    $rawMode = strtolower(trim((string)($raw['discount_mode'] ?? 'percent')));
                    if (!$allowItemDiscount && !$allowItemDiscountPct) {
                        $discPct = 0.0;
                        $discAmt = 0.0;
                        $discMode = 'percent';
                    } elseif ($allowItemDiscount && !$allowItemDiscountPct) {
                        $discPct = 0.0;
                        $discAmt = max(0.0, (float)($raw['discount_amount'] ?? 0));
                        $discMode = 'amount';
                    } elseif (!$allowItemDiscount && $allowItemDiscountPct) {
                        $discPct = max(0.0, (float)($raw['discount_percent'] ?? 0));
                        $discAmt = 0.0;
                        $discMode = 'percent';
                    } else {
                        $discPct = max(0.0, (float)($raw['discount_percent'] ?? 0));
                        $discAmt = max(0.0, (float)($raw['discount_amount'] ?? 0));
                        $discMode = ($rawMode === 'amount') ? 'amount' : 'percent';
                    }
                    $gstRate = (float)($raw['gst_rate'] ?? 0);

                    if ($itemId <= 0 || $qty <= 0) continue;

                    $itemRecord = $this->itemModel->find($itemId);
                    $itemName = $itemRecord ? $itemRecord['name'] : ($raw['item_name'] ?? 'Item');
                    $hsnSac = $itemRecord ? $itemRecord['hsn_sac'] : null;
                    $unitName = $raw['unit_name'] ?? 'PCS';

                    $computed = GstEngine::computeLineItem($qty, $rate, $discPct, $discAmt, $gstRate, $isInterstate, $gstEnabled, $discMode, $taxInclusive);

                    $grossTotal += $computed['gross_amount'];
                    $itemDiscountTotal += $computed['discount_amount'];
                    $taxableTotal += $computed['taxable_amount'];
                    $cgstTotal += $computed['cgst_amount'];
                    $sgstTotal += $computed['sgst_amount'];
                    $igstTotal += $computed['igst_amount'];

                    $submittedBarcode = trim((string)($raw['barcode'] ?? ''));
                    $isAutoRowBarcode = !empty($raw['barcode_auto']) && (string)$raw['barcode_auto'] === '1';
                    $decodedUnits = json_decode((string)($raw['unit_barcodes_json'] ?? '[]'), true);
                    $decodedUnits = is_array($decodedUnits) ? $decodedUnits : [];
                    $rowBarcode = null;
                    $rowUnitBarcodes = [];
                    $rowUnitPictures = [];

                    // Match submitted row to its original purchase_item_id deterministically
                    $reqOldLineId = (int)($raw['purchase_item_id'] ?? 0);
                    $matchedOldLineId = 0;
                    if ($reqOldLineId > 0 && isset($oldPurchaseItemsById[$reqOldLineId]) && !isset($claimedOldLineIds[$reqOldLineId]) && (int)$oldPurchaseItemsById[$reqOldLineId]['item_id'] === $itemId) {
                        $matchedOldLineId = $reqOldLineId;
                    } elseif ($submittedBarcode !== '' && isset($existingBarcodesByCode[strtolower($submittedBarcode)])) {
                        $candRow = $existingBarcodesByCode[strtolower($submittedBarcode)];
                        $candLineId = (int)($candRow['purchase_item_id'] ?? 0);
                        if ($candLineId > 0 && !isset($claimedOldLineIds[$candLineId]) && (int)($candRow['item_id'] ?? 0) === $itemId) {
                            $matchedOldLineId = $candLineId;
                        }
                    }
                    if ($matchedOldLineId === 0 && !empty($unmatchedOldLineIdsByItem[$itemId])) {
                        foreach ($unmatchedOldLineIdsByItem[$itemId] as $candId) {
                            if (!isset($claimedOldLineIds[$candId])) {
                                $matchedOldLineId = $candId;
                                break;
                            }
                        }
                    }
                    if ($matchedOldLineId > 0) {
                        $claimedOldLineIds[$matchedOldLineId] = true;
                    }
                    $oldLineRows = $matchedOldLineId > 0 ? ($existingBarcodesByLine[$matchedOldLineId] ?? []) : [];
                    $referencedOldRows = array_values(array_filter($oldLineRows, fn($r) => !empty($r['is_referenced'])));
                    $unreferencedOldRows = array_values(array_filter($oldLineRows, fn($r) => empty($r['is_referenced'])));

                    if ($enableItemPictureAgainstBarcode || $autoRowBarcode) {
                        if ($enableItemPictureAgainstBarcode) {
                            $decodedPics = json_decode((string)($raw['unit_pictures_json'] ?? '{}'), true);
                            $rowUnitPictures = is_array($decodedPics) ? $decodedPics : [];
                        }
                        if ($barcodeAllowDuplicate && (int)ceil($qty) < count($referencedOldRows)) {
                            throw new Exception("Cannot reduce quantity for \"{$itemName}\" to {$qty} because " . count($referencedOldRows) . " barcode(s) on this line have already been sold or referenced by another transaction.");
                        }
                        // Build preferred barcodes: preserve referenced barcodes first, then existing unreferenced barcodes (keeps originals on qty increase!)
                        $preferredUnits = [];
                        $orderedExisting = array_merge($referencedOldRows, $unreferencedOldRows);
                        $desiredCount = $barcodeAllowDuplicate ? max(1, min(200, (int)ceil($qty))) : 1;
                        for ($uIdx = 0; $uIdx < $desiredCount; $uIdx++) {
                            if (isset($orderedExisting[$uIdx])) {
                                $exRow = $orderedExisting[$uIdx];
                                if (!empty($exRow['is_referenced'])) {
                                    $preferredUnits[$uIdx] = ['barcode' => (string)$exRow['barcode']];
                                } else {
                                    $subBc = trim((string)($decodedUnits[$uIdx]['barcode'] ?? ($uIdx === 0 ? $submittedBarcode : '')));
                                    $preferredUnits[$uIdx] = ['barcode' => $subBc !== '' ? $subBc : (string)$exRow['barcode']];
                                }
                            } elseif (isset($decodedUnits[$uIdx])) {
                                $preferredUnits[$uIdx] = $decodedUnits[$uIdx];
                            }
                        }
                        $rowUnitBarcodes = BarcodeService::allocateLineBarcodes(
                            $db,
                            (int)$companyId,
                            $itemId,
                            (string)($itemRecord['barcode'] ?? ''),
                            $qty,
                            $submittedBarcode,
                            $preferredUnits,
                            $barcodeAllowDuplicate,
                            $usedBillBarcodes,
                            (int)$id,
                            null
                        );
                        $rowBarcode = $rowUnitBarcodes[0]['barcode'] ?? $submittedBarcode;
                    } elseif ($enableBarcodeModule && ($submittedBarcode !== '' || !empty($referencedOldRows) || !empty($oldLineRows))) {
                        $prefBc = !empty($referencedOldRows)
                            ? (string)$referencedOldRows[0]['barcode']
                            : ($submittedBarcode !== '' ? $submittedBarcode : (string)($oldLineRows[0]['barcode'] ?? ''));
                        $rowUnitBarcodes = BarcodeService::allocateLineBarcodes(
                            $db,
                            (int)$companyId,
                            $itemId,
                            (string)($itemRecord['barcode'] ?? ''),
                            $qty,
                            $prefBc,
                            [],
                            false,
                            $usedBillBarcodes,
                            (int)$id,
                            null
                        );
                        $rowBarcode = $rowUnitBarcodes[0]['barcode'] ?? $prefBc;
                    } elseif ($submittedBarcode !== '') {
                        $rowBarcode = $submittedBarcode;
                    }

                    $rowSellingRate = ($allowGridSalePriceSync && isset($raw['sale_price']) && is_numeric($raw['sale_price']) && (float)$raw['sale_price'] > 0)
                        ? round((float)$raw['sale_price'], 2)
                        : (float)($itemRecord['selling_rate'] ?? 0);
                    $rowMrp = (float)($itemRecord['mrp'] ?? 0);

                    $processedItems[] = [
                        'item_id' => $itemId,
                        'item_name' => $itemName,
                        'barcode' => $rowBarcode,
                        'hsn_sac' => $hsnSac,
                        'quantity' => $qty,
                        'unit_name' => $unitName,
                        'rate' => $rate,
                        'discount_percent' => $computed['discount_percent'],
                        'discount_amount' => $computed['discount_amount'],
                        'taxable_amount' => $computed['taxable_amount'],
                        'gst_rate' => $computed['gst_rate'],
                        'cgst_rate' => $computed['cgst_rate'],
                        'cgst_amount' => $computed['cgst_amount'],
                        'sgst_rate' => $computed['sgst_rate'],
                        'sgst_amount' => $computed['sgst_amount'],
                        'igst_rate' => $computed['igst_rate'],
                        'igst_amount' => $computed['igst_amount'],
                        'total_amount' => $computed['total_amount'],
                        '_row_selling_rate' => $rowSellingRate,
                        '_row_mrp' => $rowMrp,
                        '_unit_barcodes' => $rowUnitBarcodes,
                        '_unit_pictures' => $rowUnitPictures,
                    ];

                    if ($allowGridSalePriceSync && !empty($raw['sale_price_modified']) && (string)$raw['sale_price_modified'] === '1') {
                        $gridSalePriceUpdates[$itemId] = [
                            'item_id' => $itemId,
                            'quantity' => $qty,
                            'rate' => $rate,
                            'taxable_amount' => $isCompositionPurchase ? $computed['total_amount'] : $computed['taxable_amount'],
                            'mode' => strtolower(trim((string)($raw['sale_price_mode'] ?? 'manual'))),
                            'markup_percent' => $raw['sale_markup_percent'] ?? null,
                            'sale_price' => $raw['sale_price'] ?? null,
                        ];
                    }
                }

                if (empty($processedItems)) {
                    throw new Exception("Bill must contain at least one valid line item.");
                }

                $adjResult = BillAdjustmentService::computeVoucherAdjustments(
                    (int)$companyId,
                    'purchase',
                    $processedItems,
                    $rawBillAdjustments,
                    $isInterstate,
                    $gstEnabled,
                    $isCompositionPurchase,
                    $existingPurSnapshotsById
                );
                $taxableTotal = $adjResult['net_taxable_total'];
                $cgstTotal = $adjResult['cgst_total'];
                $sgstTotal = $adjResult['sgst_total'];
                $igstTotal = $adjResult['igst_total'];
                $totalTax = $adjResult['total_tax'];
                $rcmTaxAmount = $isReverseCharge ? ($inputRcmTaxAmount > 0 ? $inputRcmTaxAmount : $totalTax) : 0.00;
                $preRound = $adjResult['pre_round_total'];
                $grandTotal = $adjResult['grand_total'];
                $roundOff = $adjResult['round_off'];
                $inventoryCapNet = (float)($adjResult['inventory_cap_net'] ?? 0.00);
                $totalItemsStockBase = 0.0;
                foreach ($processedItems as $_pi) {
                    $totalItemsStockBase += $isCompositionPurchase ? (float)$_pi['total_amount'] : (float)$_pi['taxable_amount'];
                }

                $splitResult = null;
                if ($useSplitSettlement) {
                    $splitResult = \App\Services\VoucherSettlementService::parseAndValidateSplits(
                        (int)$companyId,
                        $rawSettlements,
                        (float)$grandTotal
                    );
                    $paidAmount = $splitResult['total_settled'];
                    $balanceAmount = $splitResult['balance_due'];
                    $paymentStatus = $splitResult['payment_status'];
                    $paymentMode = $splitResult['header_payment_mode'];
                } else {
                    $paidAmount = (float)$this->request->input('paid_amount', $purchase['paid_amount'] ?? 0.00);
                    if ($paymentMode === 'cash' || $paymentMode === 'upi' || $paymentMode === 'bank') {
                        $paidAmount = $grandTotal;
                    } else {
                        $paidAmount = max(0.00, min($grandTotal, round($paidAmount, 2)));
                    }
                    $balanceAmount = max(0, round($grandTotal - $paidAmount, 2));
                    $paymentStatus = ($balanceAmount == 0) ? 'paid' : (($paidAmount > 0) ? 'partial' : 'unpaid');
                }

                // Reconcile any Pre-Order allocations before replacing purchase line items
                PreOrderService::reconcilePurchaseReversal($db, (int)$companyId, (int)$id, (int)$userId);

                // Verify no removed line has already-sold / referenced barcodes
                foreach ($oldPurchaseItemsById as $oid => $opi) {
                    if (isset($claimedOldLineIds[$oid])) continue;
                    foreach ($existingBarcodesByLine[$oid] ?? [] as $bcRow) {
                        if (!empty($bcRow['is_referenced'])) {
                            throw new Exception("Cannot remove line \"{$opi['item_name']}\" because barcode \"{$bcRow['barcode']}\" has already been sold or referenced by another transaction.");
                        }
                    }
                }

                // Clear old stock movements, ledger entries, and purchase items (item_barcodes are reconciled in-place!)
                $db->execute(
                    "DELETE FROM `stock_movements` 
                     WHERE `company_id` = :comp_id AND `transaction_type` = 'purchase' AND `transaction_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );
                $db->execute(
                    "DELETE FROM `ledger_entries` 
                     WHERE `company_id` = :comp_id AND `voucher_type` = 'purchase' AND `voucher_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );
                $db->execute(
                    "DELETE FROM `purchase_items` 
                     WHERE `company_id` = :comp_id AND `purchase_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );
                $keptBarcodeIds = [];

                // Update Purchase Header
                $sqlPur = "UPDATE `purchases` SET 
                    `supplier_invoice_number` = :sinv,
                    `purchase_date` = :pdate,
                    `due_date` = :due,
                    `vendor_id` = :vid,
                    `vendor_name` = :vname,
                    `vendor_gstin` = :vgst,
                    `vendor_state` = :vstate,
                    `vendor_state_code` = :vcode,
                    `is_interstate` = :is_inter,
                    `gst_regime` = :gst_regime,
                    `itc_eligible` = :itc_elig,
                    `is_reverse_charge` = :is_rcm,
                    `rcm_tax_amount` = :rcm_tax,
                    `payment_mode` = :pmode,
                    `gross_amount` = :gross,
                    `discount_amount` = :disc_amt,
                    `taxable_amount` = :taxable,
                    `cgst_amount` = :cgst,
                    `sgst_amount` = :sgst,
                    `igst_amount` = :igst,
                    `total_tax_amount` = :tax_amt,
                    `round_off` = :round_off,
                    `grand_total` = :grand,
                    `paid_amount` = :paid,
                    `balance_amount` = :balance,
                    `payment_status` = :pstatus,
                    `notes` = :notes,
                    `status` = 'active',
                    `cancelled_reason` = NULL,
                    `cancelled_by` = NULL,
                    `cancelled_at` = NULL
                    WHERE `id` = :id AND `company_id` = :comp_id";

                $db->execute($sqlPur, [
                    'id' => $id,
                    'comp_id' => $companyId,
                    'sinv' => $supplierInvoiceNo,
                    'pdate' => $purchaseDate,
                    'due' => $dueDate,
                    'vid' => $vendorId,
                    'vname' => $vendor['name'],
                    'vgst' => $vendor['gstin'],
                    'vstate' => $vendor['state'],
                    'vcode' => $vendorStateCode,
                    'is_inter' => $isInterstate ? 1 : 0,
                    'gst_regime' => $effectiveRegime,
                    'itc_elig' => $itcEligible,
                    'is_rcm' => $isReverseCharge,
                    'rcm_tax' => $rcmTaxAmount,
                    'pmode' => $paymentMode,
                    'gross' => $grossTotal,
                    'disc_amt' => round($itemDiscountTotal, 2),
                    'taxable' => $taxableTotal,
                    'cgst' => $cgstTotal,
                    'sgst' => $sgstTotal,
                    'igst' => $igstTotal,
                    'tax_amt' => $totalTax,
                    'round_off' => $roundOff,
                    'grand' => $grandTotal,
                    'paid' => $paidAmount,
                    'balance' => $balanceAmount,
                    'pstatus' => $paymentStatus,
                    'notes' => $notes
                ]);

                // Insert Purchase Items & Record Inward Stock Movement
                if ($hasPurchaseBarcodeCol) {
                    $stmtItem = $db->getConnection()->prepare(
                        "INSERT INTO `purchase_items` 
                         (`company_id`, `purchase_id`, `item_id`, `item_name`, `barcode`, `hsn_sac`, `quantity`, `unit_name`, `rate`, `discount_percent`, `discount_amount`, `taxable_amount`, `gst_rate`, `cgst_rate`, `cgst_amount`, `sgst_rate`, `sgst_amount`, `igst_rate`, `igst_amount`, `total_amount`) 
                         VALUES 
                         (:company_id, :purchase_id, :item_id, :item_name, :barcode, :hsn_sac, :quantity, :unit_name, :rate, :discount_percent, :discount_amount, :taxable_amount, :gst_rate, :cgst_rate, :cgst_amount, :sgst_rate, :sgst_amount, :igst_rate, :igst_amount, :total_amount)"
                    );
                } else {
                    $stmtItem = $db->getConnection()->prepare(
                        "INSERT INTO `purchase_items` 
                         (`company_id`, `purchase_id`, `item_id`, `item_name`, `hsn_sac`, `quantity`, `unit_name`, `rate`, `discount_percent`, `discount_amount`, `taxable_amount`, `gst_rate`, `cgst_rate`, `cgst_amount`, `sgst_rate`, `sgst_amount`, `igst_rate`, `igst_amount`, `total_amount`) 
                         VALUES 
                         (:company_id, :purchase_id, :item_id, :item_name, :hsn_sac, :quantity, :unit_name, :rate, :discount_percent, :discount_amount, :taxable_amount, :gst_rate, :cgst_rate, :cgst_amount, :sgst_rate, :sgst_amount, :igst_rate, :igst_amount, :total_amount)"
                    );
                }

                foreach ($processedItems as $pItem) {
                    $rowSellingRate = (float)($pItem['_row_selling_rate'] ?? 0);
                    $rowMrp = (float)($pItem['_row_mrp'] ?? 0);
                    $rowUnitBarcodes = is_array($pItem['_unit_barcodes'] ?? null) ? $pItem['_unit_barcodes'] : [];
                    $rowUnitPictures = is_array($pItem['_unit_pictures'] ?? null) ? $pItem['_unit_pictures'] : [];
                    $rowBarcode = $pItem['barcode'] ?? null;
                    $insertData = $pItem;
                    unset($insertData['_row_selling_rate'], $insertData['_row_mrp'], $insertData['_unit_barcodes'], $insertData['_unit_pictures']);
                    if (!$hasPurchaseBarcodeCol) {
                        unset($insertData['barcode']);
                    }
                    $stmtItem->execute(array_merge(['company_id' => $companyId, 'purchase_id' => $id], $insertData));
                    $purchaseItemId = $db->lastInsertId();

                    $recordedItemBarcodeId = null;
                    if (!empty($rowUnitBarcodes)) {
                        $recordedUnits = [];
                        foreach ($rowUnitBarcodes as $uRow) {
                            $uQty = isset($uRow['unit_qty']) ? (float)$uRow['unit_qty'] : ($barcodeAllowDuplicate ? 1.0 : (float)$pItem['quantity']);
                            $bcKey = strtolower(trim((string)$uRow['barcode']));
                            $existingMatch = $existingBarcodesByCode[$bcKey] ?? null;
                            if (
                                $existingMatch &&
                                (int)$existingMatch['item_id'] === (int)$pItem['item_id'] &&
                                !isset($keptBarcodeIds[(int)$existingMatch['id']])
                            ) {
                                $uBcId = (int)$existingMatch['id'];
                                $db->execute(
                                    "UPDATE `item_barcodes`
                                     SET `purchase_item_id` = :piid,
                                         `unit_seq` = :useq,
                                         `purchase_rate` = :prate,
                                         `selling_rate` = :srate,
                                         `mrp` = :mrp,
                                         `initial_qty` = :iqty
                                     WHERE `id` = :id AND `company_id` = :cid",
                                    [
                                        'piid' => (int)$purchaseItemId,
                                        'useq' => (int)($uRow['unit_seq'] ?? 1),
                                        'prate' => (float)$pItem['rate'],
                                        'srate' => $rowSellingRate > 0 ? $rowSellingRate : null,
                                        'mrp' => $rowMrp > 0 ? $rowMrp : null,
                                        'iqty' => $uQty,
                                        'id' => $uBcId,
                                        'cid' => (int)$companyId,
                                    ]
                                );
                            } else {
                                $uBcId = BarcodeService::recordItemBarcode(
                                    $db,
                                    (int)$companyId,
                                    (int)$pItem['item_id'],
                                    (string)$uRow['barcode'],
                                    (int)$id,
                                    (int)$purchaseItemId,
                                    (float)$pItem['rate'],
                                    $rowSellingRate > 0 ? $rowSellingRate : null,
                                    $rowMrp > 0 ? $rowMrp : null,
                                    (int)$purchaseFyId,
                                    $uQty,
                                    (int)($uRow['unit_seq'] ?? 1)
                                );
                            }
                            if ($uBcId !== null) {
                                $keptBarcodeIds[$uBcId] = true;
                                if ($recordedItemBarcodeId === null) {
                                    $recordedItemBarcodeId = $uBcId;
                                }
                            }
                            $recordedUnits[] = [
                                'unit_seq' => (int)$uRow['unit_seq'],
                                'barcode' => (string)$uRow['barcode'],
                                'item_barcode_id' => $uBcId,
                            ];
                        }
                        if (!$barcodeAllowDuplicate && !empty($rowBarcode)) {
                            $db->execute(
                                "UPDATE `items` SET `barcode` = :bc WHERE `id` = :iid AND `company_id` = :cid AND (`barcode` IS NULL OR TRIM(`barcode`) = '')",
                                ['bc' => (string)$rowBarcode, 'iid' => (int)$pItem['item_id'], 'cid' => (int)$companyId]
                            );
                        }
                        if ($enableItemPictureAgainstBarcode && !empty($rowUnitPictures)) {
                            BarcodePictureService::persistPurchaseItemPictures(
                                $db,
                                (int)$companyId,
                                (int)$id,
                                (int)$purchaseItemId,
                                (int)$pItem['item_id'],
                                $recordedUnits,
                                $rowUnitPictures,
                                (int)$userId,
                                $oldPicturesById
                            );
                        }
                    } elseif (($autoRowBarcode || !empty($rowBarcode)) && !empty($rowBarcode)) {
                        $recordedItemBarcodeId = BarcodeService::recordItemBarcode(
                            $db,
                            (int)$companyId,
                            (int)$pItem['item_id'],
                            (string)$rowBarcode,
                            (int)$id,
                            (int)$purchaseItemId,
                            (float)$pItem['rate'],
                            $rowSellingRate > 0 ? $rowSellingRate : null,
                            $rowMrp > 0 ? $rowMrp : null,
                            (int)$purchaseFyId,
                            (float)$pItem['quantity'],
                            1
                        );
                        if ($recordedItemBarcodeId !== null) {
                            $keptBarcodeIds[$recordedItemBarcodeId] = true;
                        }
                    }

                    $movementCostBase = $isCompositionPurchase ? (float)$pItem['total_amount'] : (float)$pItem['taxable_amount'];
                    if (abs($inventoryCapNet) > 0.0001 && $totalItemsStockBase > 0.0001) {
                        $movementCostBase = max(0.0, round($movementCostBase + BillAdjustmentService::computeItemCapitalizedAdjustment($movementCostBase, $totalItemsStockBase, $inventoryCapNet), 2));
                    }
                    $effectiveUnitCost = $pItem['quantity'] > 0
                        ? round($movementCostBase / $pItem['quantity'], 2)
                        : $pItem['rate'];
                    StockEngine::recordMovement(
                        $companyId,
                        $fyId,
                        $pItem['item_id'],
                        'purchase',
                        $id,
                        $purchaseItemId,
                        $purchaseDate,
                        $pItem['quantity'],
                        0.000,
                        $effectiveUnitCost,
                        $movementCostBase,
                        "Purchase Bill {$purchaseNumber} (Updated)",
                        $recordedItemBarcodeId,
                        !empty($rowBarcode) ? (string)$rowBarcode : null
                    );

                    // Auto-sync item purchase_rate if not already set in item master
                    $db->execute(
                        "UPDATE `items` SET `purchase_rate` = :rate WHERE `id` = :item_id AND `company_id` = :comp_id AND (`purchase_rate` IS NULL OR `purchase_rate` <= 0)",
                        ['rate' => $pItem['rate'], 'item_id' => $pItem['item_id'], 'comp_id' => $companyId]
                    );
                }

                // Safely remove ONLY unreferenced old barcodes that are no longer assigned to any line on this bill
                if (!empty($existingBarcodeById)) {
                    foreach ($existingBarcodeById as $oldBcId => $oldBcRow) {
                        if (isset($keptBarcodeIds[$oldBcId])) {
                            continue;
                        }
                        if (!empty($oldBcRow['is_referenced'])) {
                            throw new Exception("Cannot remove barcode \"{$oldBcRow['barcode']}\" because it has already been sold or referenced by another transaction.");
                        }
                        $db->execute(
                            "DELETE FROM `item_barcodes` WHERE `id` = :id AND `company_id` = :cid",
                            ['id' => (int)$oldBcId, 'cid' => (int)$companyId]
                        );
                    }
                }

                if ($allowGridSalePriceSync && !empty($gridSalePriceUpdates)) {
                    $this->applyGridSalePriceUpdates($db, (int)$companyId, (int)$userId, $purchaseNumber, $gridSalePriceUpdates);
                }

                // Double-Entry Ledger Posting
                $vendorAccountId = AccountingEngine::getVendorAccountId($companyId, $vendorId, $vendor['name']);
                $purchaseAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Purchase Account', 'expenses', 16);
                $roundOffAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Round Off Account', 'expenses', 18);

                $ledgerLines = [];
                if (!empty($adjResult['adjustments'])) {
                    $ledgerLines = array_merge(
                        $ledgerLines,
                        BillAdjustmentService::buildRevenueAndAdjustmentLedgerLines((int)$companyId, 'purchase', $purchaseNumber, $adjResult, $purchaseAccountId)
                    );
                } else {
                    $ledgerLines[] = ['account_id' => $purchaseAccountId, 'debit' => $taxableTotal, 'credit' => 0.00, 'narration' => "Purchase Value {$purchaseNumber}"];
                }

                if ($gstEnabled && $totalTax > 0) {
                    if ($isCompositionPurchase) {
                        $nonCreditGstId = AccountingEngine::getOrCreateAccount($companyId, 'Non-Creditable Purchase GST (Composition Cost)', 'expenses', 16);
                        $ledgerLines[] = ['account_id' => $nonCreditGstId, 'debit' => $totalTax, 'credit' => 0.00, 'narration' => "Non-creditable Purchase GST (ITC Ineligible) on {$purchaseNumber}"];
                    } elseif ($isInterstate) {
                        $inputIgstId = AccountingEngine::getOrCreateAccount($companyId, 'Input IGST', 'liabilities', 8);
                        $ledgerLines[] = ['account_id' => $inputIgstId, 'debit' => $igstTotal, 'credit' => 0.00, 'narration' => "Input IGST on {$purchaseNumber}"];
                    } else {
                        $inputCgstId = AccountingEngine::getOrCreateAccount($companyId, 'Input CGST', 'liabilities', 8);
                        $inputSgstId = AccountingEngine::getOrCreateAccount($companyId, 'Input SGST', 'liabilities', 8);
                        $ledgerLines[] = ['account_id' => $inputCgstId, 'debit' => $cgstTotal, 'credit' => 0.00, 'narration' => "Input CGST on {$purchaseNumber}"];
                        $ledgerLines[] = ['account_id' => $inputSgstId, 'debit' => $sgstTotal, 'credit' => 0.00, 'narration' => "Input SGST on {$purchaseNumber}"];
                    }
                }

                if ($isReverseCharge && $rcmTaxAmount > 0) {
                    $rcmExpId = AccountingEngine::getOrCreateAccount($companyId, 'RCM GST Expense (Non-Creditable)', 'expenses', 16);
                    $rcmLiabId = AccountingEngine::getOrCreateAccount($companyId, 'Reverse Charge GST Liability', 'liabilities', 8);
                    $ledgerLines[] = ['account_id' => $rcmExpId, 'debit' => $rcmTaxAmount, 'credit' => 0.00, 'narration' => "RCM GST Expense on {$purchaseNumber}"];
                    $ledgerLines[] = ['account_id' => $rcmLiabId, 'debit' => 0.00, 'credit' => $rcmTaxAmount, 'narration' => "Reverse Charge GST Payable on {$purchaseNumber}"];
                }

                if ($roundOff > 0) {
                    $ledgerLines[] = ['account_id' => $roundOffAccountId, 'debit' => $roundOff, 'credit' => 0.00, 'narration' => "Round off {$purchaseNumber}"];
                } elseif ($roundOff < 0) {
                    $ledgerLines[] = ['account_id' => $roundOffAccountId, 'debit' => 0.00, 'credit' => abs($roundOff), 'narration' => "Round off {$purchaseNumber}"];
                }

                if ($splitResult !== null) {
                    $ledgerLines = array_merge(
                        $ledgerLines,
                        \App\Services\VoucherSettlementService::buildLedgerLines('purchase', $purchaseNumber, $vendorAccountId, $splitResult)
                    );
                } elseif ($paymentMode === 'cash') {
                    $cashId = AccountingEngine::getPrimaryCashAccountId($companyId);
                    $ledgerLines[] = ['account_id' => $cashId, 'debit' => 0.00, 'credit' => $grandTotal, 'narration' => "Cash Paid for {$purchaseNumber}"];
                } elseif ($paymentMode === 'bank' || $paymentMode === 'upi') {
                    $bankId = AccountingEngine::getPrimaryBankAccountId($companyId);
                    $ledgerLines[] = ['account_id' => $bankId, 'debit' => 0.00, 'credit' => $grandTotal, 'narration' => "Bank Paid for {$purchaseNumber}"];
                } else {
                    $ledgerLines[] = ['account_id' => $vendorAccountId, 'debit' => 0.00, 'credit' => $grandTotal, 'narration' => "Credit Purchase {$purchaseNumber}"];
                    if ($paidAmount > 0) {
                        $ledgerLines[] = ['account_id' => $vendorAccountId, 'debit' => $paidAmount, 'credit' => 0.00, 'narration' => "Partial Payment Made on {$purchaseNumber}"];
                        if ($paymentMode === 'cheque') {
                            $bankId = AccountingEngine::getPrimaryBankAccountId($companyId);
                            $ledgerLines[] = ['account_id' => $bankId, 'debit' => 0.00, 'credit' => $paidAmount, 'narration' => "Partial Cheque Paid for {$purchaseNumber}"];
                        } else {
                            $cashId = AccountingEngine::getPrimaryCashAccountId($companyId);
                            $ledgerLines[] = ['account_id' => $cashId, 'debit' => 0.00, 'credit' => $paidAmount, 'narration' => "Partial Cash Paid for Credit Purchase {$purchaseNumber}"];
                        }
                    }
                }

                AccountingEngine::postVoucher($companyId, $fyId, 'purchase', $id, $purchaseNumber, $purchaseDate, $ledgerLines);

                if ($splitResult !== null) {
                    \App\Services\VoucherSettlementService::saveVoucherSettlements(
                        $db,
                        (int)$companyId,
                        (int)$purchaseFyId,
                        'purchase',
                        (int)$id,
                        $splitResult['entries']
                    );
                } else {
                    \App\Services\VoucherSettlementService::deleteVoucherSettlements($db, (int)$companyId, 'purchase', (int)$id);
                }

                BillAdjustmentService::saveVoucherAdjustments(
                    $db,
                    (int)$companyId,
                    (int)$purchaseFyId,
                    'purchase',
                    (int)$id,
                    $adjResult['adjustments']
                );

                $db->execute(
                    "UPDATE `purchases` SET `initial_paid_amount` = :init_paid WHERE `id` = :id AND `company_id` = :cid",
                    ['init_paid' => $paidAmount, 'id' => $id, 'cid' => $companyId]
                );
                if (!empty($purchase['vendor_id']) && (int)$purchase['vendor_id'] !== (int)$vendorId) {
                    SettlementEngine::reconcileVendorPayables((int)$companyId, (int)$purchase['vendor_id'], $db);
                }
                SettlementEngine::reconcileVendorPayables((int)$companyId, (int)$vendorId, $db);

                AuditLog::log('Purchase Updated', 'Purchases', $id, ['purchase_number' => $purchaseNumber, 'grand_total' => $grandTotal]);
            });

            if (!empty($oldPicturesById)) {
                $newPics = BarcodePictureService::getExistingPicturesByIdForPurchase($db, (int)$companyId, (int)$id);
                $keptRefs = array_values(array_filter(array_map(static fn($r) => (string)($r['storage_ref'] ?? ''), $newPics)));
                BarcodePictureService::cleanupOrphanedOfflineFiles((int)$companyId, $oldPicturesById, $keptRefs);
            }

            $allocMsg = '';
            if (GlobalSettingsService::isPreOrderEnabled((int)$companyId)) {
                try {
                    $allocRes = PreOrderService::allocateFromPurchase((int)$companyId, (int)$id, (int)$userId);
                    if (!empty($allocRes['allocated_count'])) {
                        $allocMsg = " {$allocRes['allocated_qty']} unit(s) allocated to {$allocRes['allocated_count']} Pre-Order booking(s).";
                    }
                } catch (\Throwable $allocErr) {
                    error_log('PreOrder auto-allocation after purchase update warning: ' . $allocErr->getMessage());
                }
            }

            $this->flash('success', "Purchase Bill [{$purchase['purchase_number']}] updated successfully." . $allocMsg);
            $this->redirect('/purchases/view/' . $id);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/purchases/edit/' . $id);
        }
    }

    public function delete(int $id): void
    {
        $companyId = Session::getCompanyId();
        $purchase = $this->purchaseModel->find($id);
        if (!$purchase || (int)$purchase['company_id'] !== $companyId) {
            $this->flash('danger', 'Purchase bill not found.');
            $this->redirect('/purchases');
            return;
        }
        if (!\App\Services\PermissionService::canAccessRecord(isset($purchase['created_by']) ? (int)$purchase['created_by'] : null)) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to modify this purchase bill.');
        }

        try {
            \App\Services\FinancialYearService::assertWritable((int)$companyId, (int)$purchase['financial_year_id'], null, 'delete this purchase bill');
        } catch (\Throwable $fyErr) {
            $this->flash('danger', $fyErr->getMessage());
            $this->redirect('/purchases');
            return;
        }

        $db = Database::getInstance();
        $oldPictures = BarcodePictureService::getExistingPicturesByIdForPurchase($db, (int)$companyId, (int)$id);
        try {
            $db->transaction(function(Database $db) use ($companyId, $id, $purchase) {
                // 1. Delete associated stock movements
                $db->execute(
                    "DELETE FROM `stock_movements` 
                     WHERE `company_id` = :comp_id AND `transaction_type` = 'purchase' AND `transaction_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 2. Delete associated double-entry ledger entries, split settlements & bill adjustments
                \App\Services\VoucherSettlementService::deleteVoucherSettlements($db, (int)$companyId, 'purchase', (int)$id);
                BillAdjustmentService::deleteVoucherAdjustments($db, (int)$companyId, 'purchase', (int)$id);
                $db->execute(
                    "DELETE FROM `ledger_entries` 
                     WHERE `company_id` = :comp_id AND `voucher_type` = 'purchase' AND `voucher_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 3. Delete payment allocations if any
                $db->execute(
                    "DELETE FROM `payment_allocations` 
                     WHERE `company_id` = :comp_id AND `purchase_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 4. Reconcile Pre-Order allocations & delete purchase item barcodes + line items
                PreOrderService::reconcilePurchaseReversal($db, (int)$companyId, (int)$id, (int)(Session::getUserId() ?? 0));
                BarcodeService::deletePurchaseItemBarcodes($db, (int)$companyId, (int)$id);
                $db->execute(
                    "DELETE FROM `purchase_items` 
                     WHERE `company_id` = :comp_id AND `purchase_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 5. Delete purchase record
                $db->execute(
                    "DELETE FROM `purchases` 
                     WHERE `company_id` = :comp_id AND `id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                if (!empty($purchase['vendor_id'])) {
                    SettlementEngine::reconcileVendorPayables((int)$companyId, (int)$purchase['vendor_id'], $db);
                }

                // 6. Synchronize numbering series to highest remaining purchase number + 1
                $highestRemaining = NumberingEngine::getHighestExistingNumber($companyId, (int)$purchase['financial_year_id'], 'purchase');
                $db->execute(
                    "UPDATE `numbering_series` SET `next_number` = :next_num 
                     WHERE `company_id` = :comp_id AND `financial_year_id` = :fy_id AND `voucher_type` = 'purchase'",
                    ['next_num' => $highestRemaining + 1, 'comp_id' => $companyId, 'fy_id' => (int)$purchase['financial_year_id']]
                );

                AuditLog::log('Purchase Deleted', 'Purchases', $id, ['purchase_number' => $purchase['purchase_number'], 'grand_total' => $purchase['grand_total']]);
            });

            if (!empty($oldPictures)) {
                BarcodePictureService::cleanupOrphanedOfflineFiles((int)$companyId, $oldPictures, []);
            }

            $this->flash('success', "Purchase bill [{$purchase['purchase_number']}] has been permanently deleted.");
        } catch (\Throwable $e) {
            error_log("Failed to delete purchase {$id}: " . $e->getMessage());
            $this->flash('danger', 'Failed to delete purchase bill: ' . $e->getMessage());
        }

        $this->redirect('/purchases');
    }

    /**
     * Persist modified Item Master Sale Prices entered inline in Purchase Item Grid mode.
     * Enforces tenant isolation, authoritative server-side Cost Basis calculation, and audit logging.
     */
    private function applyGridSalePriceUpdates(Database $db, int $companyId, int $userId, string $purchaseNumber, array $updates): void
    {
        foreach ($updates as $entry) {
            $itemId = (int)($entry['item_id'] ?? 0);
            if ($itemId <= 0) {
                continue;
            }

            $item = $db->fetchOne(
                "SELECT `id`, `name`, `selling_rate` FROM `items` WHERE `id` = :id AND `company_id` = :comp_id AND `is_deleted` = 0 LIMIT 1",
                ['id' => $itemId, 'comp_id' => $companyId]
            );
            if (!$item) {
                continue;
            }

            $qty = max(0.0, (float)($entry['quantity'] ?? 0));
            $rate = max(0.0, (float)($entry['rate'] ?? 0));
            $taxable = max(0.0, (float)($entry['taxable_amount'] ?? 0));
            $costBasis = $qty > 0.0 ? round($taxable / $qty, 2) : round($rate, 2);
            $mode = (($entry['mode'] ?? '') === 'percentage') ? 'percentage' : 'manual';

            if ($mode === 'percentage') {
                $rawPct = $entry['markup_percent'] ?? null;
                if ($rawPct === null || $rawPct === '' || !is_numeric($rawPct)) {
                    continue;
                }
                $markupPercent = round((float)$rawPct, 2);
                if ($markupPercent < -100.0) {
                    continue;
                }
                $newSalePrice = max(0.0, round($costBasis * (1.0 + ($markupPercent / 100.0)), 2));
            } else {
                $rawPrice = $entry['sale_price'] ?? null;
                if ($rawPrice === null || $rawPrice === '' || !is_numeric($rawPrice)) {
                    continue;
                }
                $newSalePrice = round((float)$rawPrice, 2);
                if ($newSalePrice < 0.0) {
                    continue;
                }
                $markupPercent = $costBasis > 0.0
                    ? round((($newSalePrice - $costBasis) / $costBasis) * 100.0, 2)
                    : 0.00;
            }

            $oldSalePrice = round((float)($item['selling_rate'] ?? 0), 2);
            if (abs($newSalePrice - $oldSalePrice) < 0.005) {
                continue;
            }

            $db->execute(
                "UPDATE `items` SET `selling_rate` = :sale_price, `updated_at` = NOW() WHERE `id` = :id AND `company_id` = :comp_id",
                ['sale_price' => $newSalePrice, 'id' => $itemId, 'comp_id' => $companyId]
            );

            AuditLog::log('Item Sale Price Updated via Purchase Grid', 'Items', $itemId, [
                'item_name' => $item['name'] ?? '',
                'purchase_number' => $purchaseNumber,
                'old_selling_rate' => $oldSalePrice,
                'new_selling_rate' => $newSalePrice,
                'cost_basis' => $costBasis,
                'markup_percent' => $markupPercent,
                'calculation_method' => $mode,
                'updated_by' => $userId,
            ]);
        }
    }
}
