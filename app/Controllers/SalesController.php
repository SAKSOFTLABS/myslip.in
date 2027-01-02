<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Customer;
use App\Models\Item;
use App\Models\ItemGroup;
use App\Models\Unit;
use App\Models\Company;
use App\Models\InvoiceSetting;
use App\Models\AuditLog;
use App\Services\GstEngine;
use App\Services\StockEngine;
use App\Services\AccountingEngine;
use App\Services\NumberingEngine;
use App\Services\WhatsAppTemplateEngine;
use App\Services\GlobalSettingsService;
use App\Services\GstCompositionService;
use App\Services\SettlementEngine;
use App\Services\BillAdjustmentService;
use Exception;

class SalesController extends Controller
{
    private Sale $saleModel;
    private Customer $customerModel;
    private Item $itemModel;

    public function __construct()
    {
        parent::__construct();
        $this->saleModel = new Sale();
        $this->customerModel = new Customer();
        $this->itemModel = new Item();
    }

    public function index(): void
    {
        SettlementEngine::syncCompanyIfNeeded((int)Session::getCompanyId());
        $startDate = $this->request->input('start_date');
        $endDate = $this->request->input('end_date');
        $search = $this->request->input('search');
        $sort = trim((string)$this->request->input('sort', 'invoice_date'));
        $dir = strtolower(trim((string)$this->request->input('dir', 'desc'))) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['invoice_number', 'invoice_date', 'customer_name', 'payment_mode', 'taxable_amount', 'total_tax_amount', 'grand_total', 'status'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'invoice_date';
        }

        $restrictions = \App\Services\PermissionService::getRestrictions();
        $listFilters = [
            'start_date' => parseDateToDb($startDate),
            'end_date' => parseDateToDb($endDate),
            'search' => $search,
            'sort' => $sort,
            'dir' => $dir
        ];
        if (($restrictions['record_scope'] ?? 'all') === 'own') {
            $listFilters['created_by'] = Session::getUserId();
        }
        if (!empty($restrictions['allowed_customer_ids'])) {
            $listFilters['allowed_customer_ids'] = $restrictions['allowed_customer_ids'];
        }

        $sales = $this->saleModel->getSalesList($listFilters);

        $this->view('transactions.sales.index', [
            'pageTitle' => 'Sales Invoices',
            'sales' => $sales,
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

        $customers = $this->customerModel->getCustomersWithOutstanding();
        $allowedCustomerIds = \App\Services\PermissionService::getRestrictions()['allowed_customer_ids'] ?? [];
        if (!empty($allowedCustomerIds)) {
            $customers = array_values(array_filter($customers, static fn($c) => in_array((int)$c['id'], $allowedCustomerIds, true)));
        }
        $items = $this->itemModel->getItemsWithDetails();
        $nextInvoiceNumber = NumberingEngine::previewNextNumber($companyId, $fyId, 'sale');
        $unitModel = new Unit();
        $units = $unitModel->getAvailableUnits($companyId);
        $groupModel = new ItemGroup();
        $groups = $groupModel->all([], 'name ASC');
        GstCompositionService::ensureSchema();
        $compConfig = GstCompositionService::getCompanyConfig((int)$companyId);
        $isCompositionSale = GstCompositionService::getEffectiveRegimeForDate((int)$companyId, date('Y-m-d')) === GstCompositionService::REGIME_COMPOSITION;

        $enableSettlementWindow = GlobalSettingsService::isSalesSettlementWindowEnabled((int)$companyId);
        $settlementModes = $enableSettlementWindow ? \App\Services\VoucherSettlementService::getAvailablePaymentModes((int)$companyId) : [];
        $enableBillAdjustments = GlobalSettingsService::isBillAdjustmentsSalesEnabled((int)$companyId)
            && \App\Services\PermissionService::can(null, 'sales.use_bill_adjustments');
        $billAdjustmentMasters = $enableBillAdjustments ? BillAdjustmentService::getMasters((int)$companyId, 'sales', true) : [];
        $submitToken = bin2hex(random_bytes(16));
        Session::set('_sale_submit_token', $submitToken);

        $this->view('transactions.sales.form', [
            'pageTitle' => $isCompositionSale ? 'New Bill of Supply (Composition GST)' : 'New Sales Invoice',
            'sale' => null,
            'customers' => $customers,
            'items' => $items,
            'units' => $units,
            'groups' => $groups,
            'nextInvoiceNumber' => $nextInvoiceNumber,
            'states' => INDIAN_STATES,
            'enableItemDiscount' => GlobalSettingsService::isSalesItemDiscountEnabled((int)$companyId),
            'enableItemDiscountPercent' => GlobalSettingsService::isSalesItemDiscountPercentEnabled((int)$companyId),
            'taxInclusive' => !$isCompositionSale && GlobalSettingsService::isSalesTaxInclusive((int)$companyId),
            'showPurchaseCostInSales' => GlobalSettingsService::isShowPurchaseCostInSalesEnabled((int)$companyId),
            'purchaseTaxInclusive' => GlobalSettingsService::isPurchaseTaxInclusive((int)$companyId),
            'isCompositionSale' => $isCompositionSale,
            'compositionConfig' => $compConfig,
            'enableSettlementWindow' => $enableSettlementWindow,
            'settlementModes' => $settlementModes,
            'existingSettlements' => [],
            'enableBillAdjustments' => $enableBillAdjustments,
            'billAdjustmentMasters' => $billAdjustmentMasters,
            'existingAdjustments' => [],
            'submitToken' => $submitToken,
        ]);
    }

    public function store(bool $jsonMode = false): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $userId = Session::getUserId();
        $gstEnabled = Session::get('gst_enabled', true);
        $companyStateCode = Session::get('company_state_code', '27');

        $customerId = (int)$this->request->input('customer_id');
        $invoiceDate = parseDateToDb($this->request->input('invoice_date')) ?: date('Y-m-d');
        try {
            \App\Services\FinancialYearService::assertWritable((int)$companyId, (int)$fyId, $invoiceDate, 'create a sales invoice');
        } catch (\Throwable $fyErr) {
            if ($jsonMode) {
                $this->json(['success' => false, 'message' => $fyErr->getMessage()], 422);
            }
            $this->flash('danger', $fyErr->getMessage());
            $this->redirect('/sales/create');
            return;
        }
        $dueDate = parseDateToDb($this->request->input('due_date'));
        $paymentMode = $this->request->input('payment_mode', 'credit');
        $salesType = $this->request->input('sales_type', 'tax_invoice');
        $referenceNo = trim($this->request->input('reference_no', ''));
        $notes = trim($this->request->input('notes', ''));

        $rawItems = $this->request->input('items', []);
        if (empty($customerId) || empty($rawItems)) {
            if ($jsonMode) {
                $this->json(['success' => false, 'message' => 'Please select a customer and at least one line item.'], 422);
            }
            $this->flash('danger', 'Please select a customer and at least one line item.');
            $this->redirect('/sales/create');
        }

        $customer = $this->customerModel->find($customerId);
        if (!$customer) {
            if ($jsonMode) {
                $this->json(['success' => false, 'message' => 'Selected customer does not exist.'], 422);
            }
            $this->flash('danger', 'Selected customer does not exist.');
            $this->redirect('/sales/create');
        }
        if (!\App\Services\PermissionService::canAccessCustomer($customerId)) {
            if ($jsonMode) {
                $this->json(['success' => false, 'message' => 'You are not assigned to create invoices for this customer.'], 403);
            }
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You are not assigned to create invoices for this customer.');
        }

        $customerStateCode = $customer['state_code'] ?: '27';
        $placeOfSupply = $customer['state'];
        $isInterstate = GstEngine::isInterstate($companyStateCode, $customerStateCode);

        GstCompositionService::ensureSchema();
        SettlementEngine::ensureSchema();
        $settlementWindowEnabled = GlobalSettingsService::isSalesSettlementWindowEnabled((int)$companyId);
        $useSplitSettlement = $settlementWindowEnabled && ((string)$this->request->input('settlement_window_used', '0') === '1');
        if ($useSplitSettlement) {
            \App\Services\VoucherSettlementService::ensureSchema();
        }
        $rawSettlements = $this->request->input('settlements', []);
        if (!is_array($rawSettlements)) {
            $rawSettlements = [];
        }
        $existingAdjRowsForEdit = [];
        $existingSnapshotsById = [];
        $billAdjEnabledForSave = GlobalSettingsService::isBillAdjustmentsSalesEnabled((int)$companyId)
            && \App\Services\PermissionService::can(null, 'sales.use_bill_adjustments');
        $rawBillAdjustments = $billAdjEnabledForSave ? $this->request->input('bill_adjustments', []) : [];
        if (!is_array($rawBillAdjustments)) {
            $rawBillAdjustments = [];
        }
        if ($billAdjEnabledForSave) {
            BillAdjustmentService::ensureSchemaAndPermissions();
        }

        // Duplicate submission guard when Settlement Window token is sent
        $incomingToken = trim((string)$this->request->input('submit_token', ''));
        $expectedToken = (string)Session::get('_sale_submit_token', '');
        $lastConsumedToken = (string)Session::get('_sale_last_consumed_token', '');
        if ($incomingToken !== '' && (
            ($lastConsumedToken !== '' && hash_equals($lastConsumedToken, $incomingToken))
            || ($expectedToken !== '' && !hash_equals($expectedToken, $incomingToken))
        )) {
            if ($jsonMode) {
                $freshToken = bin2hex(random_bytes(16));
                Session::set('_sale_submit_token', $freshToken);
                $this->json([
                    'success' => false,
                    'message' => 'This invoice was already submitted. Duplicate submission prevented.',
                    'next_submit_token' => $freshToken,
                ], 409);
            }
            $this->flash('warning', 'This invoice was already submitted. Duplicate submission prevented.');
            $this->redirect('/sales');
            return;
        }
        if ($incomingToken !== '') {
            Session::remove('_sale_submit_token');
            Session::set('_sale_last_consumed_token', $incomingToken);
        }
        $effectiveRegime = GstCompositionService::getEffectiveRegimeForDate((int)$companyId, $invoiceDate);
        $isCompositionSale = ($effectiveRegime === GstCompositionService::REGIME_COMPOSITION);
        $compConfig = $isCompositionSale ? GstCompositionService::getCompanyConfig((int)$companyId) : null;
        $effectiveGstEnabled = $gstEnabled && !$isCompositionSale;
        if ($isCompositionSale) {
            $salesType = 'bill_of_supply';
        }
        $supplyClassification = $isCompositionSale
            ? trim((string)$this->request->input('supply_classification', GstCompositionService::defaultSupplyClassForCategory((string)($compConfig['composition_category'] ?? 'trader'))))
            : 'taxable_goods';
        $isEcommerceSupply = !empty($this->request->input('is_ecommerce_supply')) ? 1 : 0;
        $ecommerceTcsApplicable = !empty($this->request->input('ecommerce_tcs_applicable')) ? 1 : 0;
        $compositionWarnings = [];

        $taxInclusive = $effectiveGstEnabled && GlobalSettingsService::isSalesTaxInclusive((int)$companyId);
        $hasTaxInclusiveCol = GlobalSettingsService::ensureTransactionTaxInclusiveColumn('sales');
        $db = Database::getInstance();

        try {
            $saleId = $db->transaction(function(Database $db) use (
                $companyId, $fyId, $userId, $effectiveGstEnabled, $isCompositionSale, $effectiveRegime,
                $supplyClassification, $isEcommerceSupply, $ecommerceTcsApplicable, &$compositionWarnings,
                $customerId, $customer, $customerStateCode, $invoiceDate,
                $dueDate, $paymentMode, $salesType, $referenceNo, $notes, $placeOfSupply, $isInterstate, $rawItems,
                $taxInclusive, $hasTaxInclusiveCol, $useSplitSettlement, $rawSettlements, $rawBillAdjustments
            ) {
                // 1. Generate guaranteed invoice number
                $invoiceNumber = NumberingEngine::getNextNumber($companyId, $fyId, 'sale');

                // 2. Compute item lines
                $allowItemDiscount = GlobalSettingsService::isSalesItemDiscountEnabled((int)$companyId);
                $allowItemDiscountPct = GlobalSettingsService::isSalesItemDiscountPercentEnabled((int)$companyId);
                $grossTotal = 0.00;
                $itemDiscountTotal = 0.00;
                $taxableTotal = 0.00;
                $cgstTotal = 0.00;
                $sgstTotal = 0.00;
                $igstTotal = 0.00;
                $processedItems = [];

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
                    $gstRate = $isCompositionSale ? 0.0 : (float)($raw['gst_rate'] ?? 0);

                    if ($itemId <= 0 || $qty <= 0) {
                        continue;
                    }

                    $itemRecord = $this->itemModel->find($itemId);
                    $itemName = $itemRecord ? $itemRecord['name'] : ($raw['item_name'] ?? 'Item');
                    $submittedBc = trim((string)($raw['barcode'] ?? ''));
                    $barcode = $submittedBc !== '' ? $submittedBc : ($itemRecord ? $itemRecord['barcode'] : null);
                    $hsnSac = $itemRecord ? $itemRecord['hsn_sac'] : null;
                    $unitName = $raw['unit_name'] ?? 'PCS';
                    $costRate = StockEngine::getItemCostRate($companyId, $itemId);

                    $computed = GstEngine::computeLineItem($qty, $rate, $discPct, $discAmt, $gstRate, $isInterstate, $effectiveGstEnabled, $discMode, $taxInclusive);

                    $grossTotal += $computed['gross_amount'];
                    $itemDiscountTotal += $computed['discount_amount'];
                    $taxableTotal += $computed['taxable_amount'];
                    $cgstTotal += $computed['cgst_amount'];
                    $sgstTotal += $computed['sgst_amount'];
                    $igstTotal += $computed['igst_amount'];

                    $processedItems[] = [
                        'item_id' => $itemId,
                        'item_name' => $itemName,
                        'barcode' => $barcode,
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
                        'cost_rate' => $costRate
                    ];
                }

                if (empty($processedItems)) {
                    throw new Exception("Invoice must contain at least one valid line item.");
                }

                // Enforce GST Composition statutory rules (inter-state outward, e-commerce TCS, exclusions, Sec 10(1) mixed-service cap)
                if ($isCompositionSale) {
                    $compCheck = GstCompositionService::validateCompositionSale((int)$companyId, [
                        'invoice_date' => $invoiceDate,
                        'is_interstate' => $isInterstate,
                        'place_of_supply' => $placeOfSupply,
                        'supply_classification' => $supplyClassification,
                        'is_ecommerce_supply' => $isEcommerceSupply,
                        'ecommerce_tcs_applicable' => $ecommerceTcsApplicable,
                        'taxable_amount' => $taxableTotal,
                        'financial_year_id' => $fyId,
                    ]);
                    $supplyClassification = (string)($compCheck['supply_classification'] ?? $supplyClassification);
                    $compositionWarnings = $compCheck['warnings'] ?? [];
                }

                // Prevent ordinary Sales Entry from selling stock reserved for Pre-Orders
                \App\Services\PreOrderService::validateOrdinarySaleStockAvailability((int)$companyId, $processedItems, isset($id) ? (int)$id : null);

                // Apply configurable Bill Adjustments / Additional Charges (server-side authoritative + multi-rate GST)
                $adjResult = BillAdjustmentService::computeVoucherAdjustments(
                    (int)$companyId,
                    'sale',
                    $processedItems,
                    $rawBillAdjustments,
                    $isInterstate,
                    $effectiveGstEnabled,
                    $isCompositionSale
                );
                $taxableTotal = $adjResult['net_taxable_total'];
                $cgstTotal = $adjResult['cgst_total'];
                $sgstTotal = $adjResult['sgst_total'];
                $igstTotal = $adjResult['igst_total'];
                $totalTax = $adjResult['total_tax'];
                $preRound = $adjResult['pre_round_total'];
                $grandTotal = $adjResult['grand_total'];
                $roundOff = $adjResult['round_off'];

                // Phase 8 & 9: Enforce discount permission, max discount %, and max invoice amount
                $maxLineDiscPct = 0.0;
                foreach ($processedItems as $pi) {
                    if ($pi['discount_percent'] > $maxLineDiscPct) {
                        $maxLineDiscPct = (float)$pi['discount_percent'];
                    }
                }
                $limitError = \App\Services\PermissionService::validateSalesLimits(
                    (float)$grandTotal,
                    $maxLineDiscPct,
                    $itemDiscountTotal > 0 || $maxLineDiscPct > 0
                );
                if ($limitError !== null) {
                    throw new Exception($limitError);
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

                // 3. Insert Sales Header
                if ($hasTaxInclusiveCol) {
                    $sqlSale = "INSERT INTO `sales` 
                        (`company_id`, `financial_year_id`, `invoice_number`, `invoice_date`, `due_date`, `customer_id`, `customer_name`, `customer_mobile`, `customer_gstin`, `customer_state`, `customer_state_code`, `place_of_supply`, `is_interstate`, `tax_inclusive`, `gst_regime`, `supply_classification`, `is_ecommerce_supply`, `ecommerce_tcs_applicable`, `payment_mode`, `sales_type`, `reference_no`, `gross_amount`, `item_discount_amount`, `taxable_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`, `total_tax_amount`, `round_off`, `grand_total`, `paid_amount`, `balance_amount`, `payment_status`, `notes`, `status`, `created_by`) 
                        VALUES 
                        (:comp_id, :fy_id, :inv_num, :inv_date, :due_date, :cust_id, :cust_name, :cust_mobile, :cust_gstin, :cust_state, :cust_scode, :pos, :is_inter, :tax_incl, :gst_regime, :supply_cls, :is_ecom, :ecom_tcs, :pmode, :stype, :ref_no, :gross, :item_disc, :taxable, :cgst, :sgst, :igst, :tax_amt, :round_off, :grand, :paid, :balance, :pstatus, :notes, 'active', :created_by)";
                } else {
                    $sqlSale = "INSERT INTO `sales` 
                        (`company_id`, `financial_year_id`, `invoice_number`, `invoice_date`, `due_date`, `customer_id`, `customer_name`, `customer_mobile`, `customer_gstin`, `customer_state`, `customer_state_code`, `place_of_supply`, `is_interstate`, `gst_regime`, `supply_classification`, `is_ecommerce_supply`, `ecommerce_tcs_applicable`, `payment_mode`, `sales_type`, `reference_no`, `gross_amount`, `item_discount_amount`, `taxable_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`, `total_tax_amount`, `round_off`, `grand_total`, `paid_amount`, `balance_amount`, `payment_status`, `notes`, `status`, `created_by`) 
                        VALUES 
                        (:comp_id, :fy_id, :inv_num, :inv_date, :due_date, :cust_id, :cust_name, :cust_mobile, :cust_gstin, :cust_state, :cust_scode, :pos, :is_inter, :gst_regime, :supply_cls, :is_ecom, :ecom_tcs, :pmode, :stype, :ref_no, :gross, :item_disc, :taxable, :cgst, :sgst, :igst, :tax_amt, :round_off, :grand, :paid, :balance, :pstatus, :notes, 'active', :created_by)";
                }

                $saleParams = [
                    'comp_id' => $companyId,
                    'fy_id' => $fyId,
                    'inv_num' => $invoiceNumber,
                    'inv_date' => $invoiceDate,
                    'due_date' => $dueDate,
                    'cust_id' => $customerId,
                    'cust_name' => $customer['name'],
                    'cust_mobile' => $customer['mobile'],
                    'cust_gstin' => $customer['gstin'],
                    'cust_state' => $customer['state'],
                    'cust_scode' => $customerStateCode,
                    'pos' => $placeOfSupply,
                    'is_inter' => $isInterstate ? 1 : 0,
                    'gst_regime' => $effectiveRegime,
                    'supply_cls' => $supplyClassification,
                    'is_ecom' => $isEcommerceSupply,
                    'ecom_tcs' => $ecommerceTcsApplicable,
                    'pmode' => $paymentMode,
                    'stype' => $salesType,
                    'ref_no' => $referenceNo,
                    'gross' => $grossTotal,
                    'item_disc' => $itemDiscountTotal,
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
                    $saleParams['tax_incl'] = $taxInclusive ? 1 : 0;
                }
                $db->execute($sqlSale, $saleParams);

                $saleId = $db->lastInsertId();

                // 4. Insert Sales Items & Stock Movement Ledger
                $stmtItem = $db->getConnection()->prepare(
                    "INSERT INTO `sales_items` 
                     (`company_id`, `sale_id`, `item_id`, `item_name`, `barcode`, `hsn_sac`, `quantity`, `unit_name`, `rate`, `discount_percent`, `discount_amount`, `taxable_amount`, `gst_rate`, `cgst_rate`, `cgst_amount`, `sgst_rate`, `sgst_amount`, `igst_rate`, `igst_amount`, `total_amount`, `cost_rate`) 
                     VALUES 
                     (:company_id, :sale_id, :item_id, :item_name, :barcode, :hsn_sac, :quantity, :unit_name, :rate, :discount_percent, :discount_amount, :taxable_amount, :gst_rate, :cgst_rate, :cgst_amount, :sgst_rate, :sgst_amount, :igst_rate, :igst_amount, :total_amount, :cost_rate)"
                );

                foreach ($processedItems as $pItem) {
                    $stmtItem->execute(array_merge(['company_id' => $companyId, 'sale_id' => $saleId], $pItem));
                    $saleItemId = $db->lastInsertId();

                    // Record Outward Stock Movement (preserving purchase-batch barcode linkage)
                    $saleRowBc = trim((string)($pItem['barcode'] ?? ''));
                    $saleItemBarcodeId = $saleRowBc !== ''
                        ? \App\Services\BarcodeService::resolveItemBarcodeId($db, (int)$companyId, (int)$pItem['item_id'], $saleRowBc)
                        : null;
                    StockEngine::recordMovement(
                        $companyId,
                        $fyId,
                        $pItem['item_id'],
                        'sale',
                        $saleId,
                        $saleItemId,
                        $invoiceDate,
                        0.000,
                        $pItem['quantity'],
                        $pItem['rate'],
                        $pItem['taxable_amount'],
                        "Sale Invoice {$invoiceNumber}",
                        $saleItemBarcodeId,
                        $saleRowBc !== '' ? $saleRowBc : null
                    );
                }

                // 5. Automated Double-Entry Ledger Posting
                $customerAccountId = AccountingEngine::getCustomerAccountId($companyId, $customerId, $customer['name']);
                $salesAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Sales Account', 'income', 13);
                $roundOffAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Round Off Account', 'expenses', 18);

                $ledgerLines = [];

                if ($splitResult !== null) {
                    $ledgerLines = array_merge(
                        $ledgerLines,
                        \App\Services\VoucherSettlementService::buildLedgerLines('sale', $invoiceNumber, $customerAccountId, $splitResult)
                    );
                } elseif ($paymentMode === 'cash') {
                    $cashAccountId = AccountingEngine::getPrimaryCashAccountId($companyId);
                    $ledgerLines[] = ['account_id' => $cashAccountId, 'debit' => $grandTotal, 'credit' => 0.00, 'narration' => "Cash Sale {$invoiceNumber}"];
                } elseif ($paymentMode === 'bank' || $paymentMode === 'upi') {
                    $bankAccountId = AccountingEngine::getPrimaryBankAccountId($companyId);
                    $ledgerLines[] = ['account_id' => $bankAccountId, 'debit' => $grandTotal, 'credit' => 0.00, 'narration' => "Bank/UPI Sale {$invoiceNumber}"];
                } else {
                    $ledgerLines[] = ['account_id' => $customerAccountId, 'debit' => $grandTotal, 'credit' => 0.00, 'narration' => "Credit Sale {$invoiceNumber}"];
                    if ($paidAmount > 0) {
                        if ($paymentMode === 'cheque') {
                            $bankAccountId = AccountingEngine::getPrimaryBankAccountId($companyId);
                            $ledgerLines[] = ['account_id' => $bankAccountId, 'debit' => $paidAmount, 'credit' => 0.00, 'narration' => "Partial Cheque Received on {$invoiceNumber}"];
                        } else {
                            $cashAccountId = AccountingEngine::getPrimaryCashAccountId($companyId);
                            $ledgerLines[] = ['account_id' => $cashAccountId, 'debit' => $paidAmount, 'credit' => 0.00, 'narration' => "Partial Cash Received on Credit Sale {$invoiceNumber}"];
                        }
                        $ledgerLines[] = ['account_id' => $customerAccountId, 'debit' => 0.00, 'credit' => $paidAmount, 'narration' => "Partial Payment Received on {$invoiceNumber}"];
                    }
                }

                // Credit Sales Account & Bill Adjustment Ledger Lines
                // (Eligible bill trade discounts reduce net Sales directly; never double-posted to Discount Allowed)
                if (!empty($adjResult['adjustments'])) {
                    $ledgerLines = array_merge(
                        $ledgerLines,
                        BillAdjustmentService::buildRevenueAndAdjustmentLedgerLines((int)$companyId, 'sale', $invoiceNumber, $adjResult, $salesAccountId)
                    );
                } else {
                    if (!empty($adjResult['adjustments'])) {
                    $ledgerLines = array_merge(
                        $ledgerLines,
                        BillAdjustmentService::buildRevenueAndAdjustmentLedgerLines((int)$companyId, 'sale', $invoiceNumber, $adjResult, $salesAccountId)
                    );
                } else {
                    $ledgerLines[] = ['account_id' => $salesAccountId, 'debit' => 0.00, 'credit' => $taxableTotal, 'narration' => "Sales Value for {$invoiceNumber}"];
                }
                }

                // Credit GST Accounts if applicable (never posted for Composition Bill of Supply)
                if ($effectiveGstEnabled && $totalTax > 0) {
                    if ($isInterstate) {
                        $igstAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Output IGST', 'liabilities', 8);
                        $ledgerLines[] = ['account_id' => $igstAccountId, 'debit' => 0.00, 'credit' => $igstTotal, 'narration' => "Output IGST on {$invoiceNumber}"];
                    } else {
                        $cgstAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Output CGST', 'liabilities', 8);
                        $sgstAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Output SGST', 'liabilities', 8);
                        $ledgerLines[] = ['account_id' => $cgstAccountId, 'debit' => 0.00, 'credit' => $cgstTotal, 'narration' => "Output CGST on {$invoiceNumber}"];
                        $ledgerLines[] = ['account_id' => $sgstAccountId, 'debit' => 0.00, 'credit' => $sgstTotal, 'narration' => "Output SGST on {$invoiceNumber}"];
                    }
                }

                // Round Off posting
                if ($roundOff > 0) {
                    // Credit round off income / liability
                    $ledgerLines[] = ['account_id' => $roundOffAccountId, 'debit' => 0.00, 'credit' => $roundOff, 'narration' => "Round Off on {$invoiceNumber}"];
                } elseif ($roundOff < 0) {
                    // Debit round off expense
                    $ledgerLines[] = ['account_id' => $roundOffAccountId, 'debit' => abs($roundOff), 'credit' => 0.00, 'narration' => "Round Off on {$invoiceNumber}"];
                }

                AccountingEngine::postVoucher($companyId, $fyId, 'sale', $saleId, $invoiceNumber, $invoiceDate, $ledgerLines);

                if ($splitResult !== null) {
                    \App\Services\VoucherSettlementService::saveVoucherSettlements(
                        $db,
                        (int)$companyId,
                        (int)$fyId,
                        'sale',
                        (int)$saleId,
                        $splitResult['entries']
                    );
                }
                if (!empty($adjResult['adjustments'])) {
                    BillAdjustmentService::saveVoucherAdjustments(
                        $db,
                        (int)$companyId,
                        (int)$fyId,
                        'sale',
                        (int)$saleId,
                        $adjResult['adjustments']
                    );
                }

                $db->execute(
                    "UPDATE `sales` SET `initial_paid_amount` = :init_paid WHERE `id` = :id AND `company_id` = :cid",
                    ['init_paid' => $paidAmount, 'id' => $saleId, 'cid' => $companyId]
                );
                SettlementEngine::reconcileCustomerReceivables((int)$companyId, (int)$customerId, $db);

                AuditLog::log('Invoice Created', 'Sales', $saleId, ['invoice_number' => $invoiceNumber, 'grand_total' => $grandTotal]);
                return $saleId;
            });

            $flashMsg = $isCompositionSale ? 'Bill of Supply (Composition GST) created successfully.' : 'Invoice created successfully.';
            if (!empty($compositionWarnings)) {
                $flashMsg .= ' ' . implode(' ', $compositionWarnings);
            }

            if ($jsonMode) {
                $savedSale = $this->saleModel->find((int)$saleId);
                $freshToken = bin2hex(random_bytes(16));
                Session::set('_sale_submit_token', $freshToken);
                $nextPreview = NumberingEngine::previewNextNumber((int)$companyId, (int)$fyId, 'sale');
                $this->json([
                    'success' => true,
                    'sale_id' => (int)$saleId,
                    'invoice_number' => (string)($savedSale['invoice_number'] ?? ''),
                    'grand_total' => (float)($savedSale['grand_total'] ?? 0),
                    'paid_amount' => (float)($savedSale['paid_amount'] ?? 0),
                    'balance_amount' => (float)($savedSale['balance_amount'] ?? 0),
                    'payment_status' => (string)($savedSale['payment_status'] ?? 'paid'),
                    'view_url' => url('/sales/view/' . $saleId),
                    'print_url' => url('/invoices/print/' . $saleId),
                    'next_invoice_number' => $nextPreview,
                    'next_submit_token' => $freshToken,
                    'warnings' => $compositionWarnings,
                    'message' => $flashMsg,
                ]);
            }

            if (!empty($compositionWarnings)) {
                $this->flash('warning', $flashMsg);
            } else {
                $this->flash('success', $flashMsg);
            }
            
            // Check if Save & Print was clicked
            if ($this->request->input('action') === 'save_and_print') {
                $this->redirect('/invoices/print/' . $saleId);
            }

            $this->redirect('/sales/view/' . $saleId);

        } catch (Exception $e) {
            if ($jsonMode) {
                if ($incomingToken !== '' && Session::get('_sale_last_consumed_token', '') === $incomingToken) {
                    Session::remove('_sale_last_consumed_token');
                }
                $freshToken = bin2hex(random_bytes(16));
                Session::set('_sale_submit_token', $freshToken);
                $this->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'next_submit_token' => $freshToken,
                ], 422);
            }
            $this->flash('danger', $e->getMessage());
            $this->redirect('/sales/create');
        }
    }

    public function viewInvoice(int $id): void
    {
        $companyId = Session::getCompanyId();
        SettlementEngine::syncCompanyIfNeeded((int)$companyId);
        $sale = $this->saleModel->getSaleWithItems($id);
        if (!$sale) {
            $this->flash('danger', 'Invoice not found.');
            $this->redirect('/sales');
            return;
        }
        if (!\App\Services\PermissionService::canAccessRecord(isset($sale['created_by']) ? (int)$sale['created_by'] : null)
            || (!empty($sale['customer_id']) && !\App\Services\PermissionService::canAccessCustomer((int)$sale['customer_id']))) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to view this invoice.');
        }

        if (empty($sale['customer_mobile']) && !empty($sale['customer_id'])) {
            $customer = $this->customerModel->find((int)$sale['customer_id']);
            if ($customer && !empty($customer['mobile'])) {
                $sale['customer_mobile'] = $customer['mobile'];
            }
        }

        $company = (new Company())->find($companyId);
        $invoiceSettings = (new InvoiceSetting())->getSettingsForCompany($companyId);
        $token = substr(hash('sha256', $sale['id'] . $sale['invoice_number'] . ($sale['created_at'] ?? 'myslip')), 0, 16);
        $publicInvoiceUrl = full_url('/invoices/view/' . $sale['id'] . '?token=' . $token);
        $whatsappMessage = WhatsAppTemplateEngine::renderForInvoice(
            $invoiceSettings['whatsapp_message_template'] ?? null,
            $sale,
            $company,
            $publicInvoiceUrl
        );

        $settlementBreakdown = \App\Services\VoucherSettlementService::getVoucherSettlements((int)$companyId, 'sale', (int)$sale['id']);
        $billAdjustments = BillAdjustmentService::getVoucherAdjustments((int)$companyId, 'sale', (int)$sale['id']);

        $this->view('transactions.sales.view', [
            'pageTitle' => 'Invoice ' . $sale['invoice_number'],
            'sale' => $sale,
            'whatsappMessage' => $whatsappMessage,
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

        $sale = $this->saleModel->find($id);
        if (!$sale) {
            $this->flash('danger', 'Invoice not found.');
            $this->redirect('/sales');
        }
        if (!\App\Services\PermissionService::canAccessRecord(isset($sale['created_by']) ? (int)$sale['created_by'] : null)
            || (!empty($sale['customer_id']) && !\App\Services\PermissionService::canAccessCustomer((int)$sale['customer_id']))) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to cancel this invoice.');
        }

        if ($sale['status'] === 'cancelled') {
            $this->flash('warning', 'Invoice is already cancelled.');
            $this->redirect('/sales/view/' . $id);
        }
        try {
            \App\Services\FinancialYearService::assertWritable((int)$companyId, (int)$sale['financial_year_id'], null, 'cancel this sales invoice');
        } catch (\Throwable $fyErr) {
            $this->flash('danger', $fyErr->getMessage());
            $this->redirect('/sales/view/' . $id);
            return;
        }

        $db = Database::getInstance();
        $db->transaction(function(Database $db) use ($companyId, $userId, $id, $sale, $reason) {
            // 1. Mark Sale as cancelled
            $db->execute(
                "UPDATE `sales` 
                 SET `status` = 'cancelled', `cancelled_reason` = :reason, `cancelled_by` = :uid, `cancelled_at` = NOW() 
                 WHERE `id` = :id AND `company_id` = :comp_id",
                [
                    'reason' => $reason,
                    'uid' => $userId,
                    'id' => $id,
                    'comp_id' => $companyId
                ]
            );

            // 2. Reverse Stock Movement
            StockEngine::cancelTransactionMovements($companyId, 'sale', $id);

            // 3. Reverse Accounting Ledger
            AccountingEngine::cancelVoucher($companyId, 'sale', $id);
            $db->execute("DELETE FROM `receipt_allocations` WHERE `company_id` = :comp_id AND `sale_id` = :id", ['comp_id' => $companyId, 'id' => $id]);
            if (!empty($sale['customer_id'])) {
                SettlementEngine::reconcileCustomerReceivables((int)$companyId, (int)$sale['customer_id'], $db);
            }

            AuditLog::log('Invoice Cancelled', 'Sales', $id, ['invoice_number' => $sale['invoice_number'], 'reason' => $reason]);
        });

        $this->flash('success', "Invoice [{$sale['invoice_number']}] cancelled successfully. Stock and accounting ledgers have been restored.");
        $this->redirect('/sales/view/' . $id);
    }

    public function edit(int $id): void
    {
        $companyId = Session::getCompanyId();
        $sale = $this->saleModel->getSaleWithItems($id);
        if (!$sale || (int)$sale['company_id'] !== $companyId) {
            $this->flash('danger', 'Invoice not found.');
            $this->redirect('/sales');
            return;
        }
        if (!\App\Services\PermissionService::canAccessRecord(isset($sale['created_by']) ? (int)$sale['created_by'] : null)
            || (!empty($sale['customer_id']) && !\App\Services\PermissionService::canAccessCustomer((int)$sale['customer_id']))) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to edit this invoice.');
        }
        if (((float)($sale['paid_amount'] ?? 0) > 0 || in_array($sale['payment_status'] ?? '', ['paid', 'partial'], true))
            && !\App\Services\PermissionService::can(null, 'sales.edit_paid_invoice')) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to edit paid or partially paid invoices (sales.edit_paid_invoice).');
        }

        $customers = $this->customerModel->getCustomersWithOutstanding();
        $allowedCustomerIds = \App\Services\PermissionService::getRestrictions()['allowed_customer_ids'] ?? [];
        if (!empty($allowedCustomerIds)) {
            $customers = array_values(array_filter($customers, static fn($c) => in_array((int)$c['id'], $allowedCustomerIds, true)));
        }
        $items = $this->itemModel->getItemsWithDetails();
        $unitModel = new Unit();
        $units = $unitModel->getAvailableUnits($companyId);
        $groupModel = new ItemGroup();
        $groups = $groupModel->all([], 'name ASC');
        GstCompositionService::ensureSchema();
        SettlementEngine::ensureSchema();
        if (array_key_exists('initial_paid_amount', $sale) && $sale['initial_paid_amount'] !== null) {
            $sale['paid_amount'] = (float)$sale['initial_paid_amount'];
        }
        $compConfig = GstCompositionService::getCompanyConfig((int)$companyId);
        $saleRegime = !empty($sale['gst_regime'])
            ? (string)$sale['gst_regime']
            : GstCompositionService::getEffectiveRegimeForDate((int)$companyId, $sale['invoice_date'] ?? null);
        $isCompositionSale = ($saleRegime === GstCompositionService::REGIME_COMPOSITION);

        $enableSettlementWindow = GlobalSettingsService::isSalesSettlementWindowEnabled((int)$companyId);
        $settlementModes = $enableSettlementWindow ? \App\Services\VoucherSettlementService::getAvailablePaymentModes((int)$companyId) : [];
        $existingSettlements = $enableSettlementWindow ? \App\Services\VoucherSettlementService::getVoucherSettlements((int)$companyId, 'sale', (int)$sale['id']) : [];
        $existingAdjustments = BillAdjustmentService::getVoucherAdjustments((int)$companyId, 'sale', (int)$sale['id']);
        $enableBillAdjustments = (GlobalSettingsService::isBillAdjustmentsSalesEnabled((int)$companyId) || !empty($existingAdjustments))
            && \App\Services\PermissionService::can(null, 'sales.use_bill_adjustments');
        $billAdjustmentMasters = $enableBillAdjustments ? BillAdjustmentService::getMasters((int)$companyId, 'sales', true) : [];
        $submitToken = bin2hex(random_bytes(16));
        Session::set('_sale_edit_token_' . $sale['id'], $submitToken);

        $this->view('transactions.sales.form', [
            'pageTitle' => ($isCompositionSale ? 'Edit Bill of Supply: ' : 'Edit Sales Invoice: ') . $sale['invoice_number'],
            'sale' => $sale,
            'customers' => $customers,
            'items' => $items,
            'units' => $units,
            'groups' => $groups,
            'nextInvoiceNumber' => $sale['invoice_number'],
            'states' => INDIAN_STATES,
            'enableItemDiscount' => GlobalSettingsService::isSalesItemDiscountEnabled((int)$companyId),
            'enableItemDiscountPercent' => GlobalSettingsService::isSalesItemDiscountPercentEnabled((int)$companyId),
            'taxInclusive' => !$isCompositionSale && !empty($sale['tax_inclusive']),
            'showPurchaseCostInSales' => GlobalSettingsService::isShowPurchaseCostInSalesEnabled((int)$companyId),
            'purchaseTaxInclusive' => GlobalSettingsService::isPurchaseTaxInclusive((int)$companyId),
            'isCompositionSale' => $isCompositionSale,
            'compositionConfig' => $compConfig,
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

        $sale = $this->saleModel->find($id);
        if (!$sale || (int)$sale['company_id'] !== $companyId) {
            $this->flash('danger', 'Invoice not found.');
            $this->redirect('/sales');
            return;
        }
        if (!\App\Services\PermissionService::canAccessRecord(isset($sale['created_by']) ? (int)$sale['created_by'] : null)
            || (!empty($sale['customer_id']) && !\App\Services\PermissionService::canAccessCustomer((int)$sale['customer_id']))) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to modify this invoice.');
        }
        if (((float)($sale['paid_amount'] ?? 0) > 0 || in_array($sale['payment_status'] ?? '', ['paid', 'partial'], true))
            && !\App\Services\PermissionService::can(null, 'sales.edit_paid_invoice')) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to edit paid or partially paid invoices.');
        }

        $customerId = (int)$this->request->input('customer_id');
        $invoiceDate = parseDateToDb($this->request->input('invoice_date')) ?: date('Y-m-d');
        $saleFyId = (int)($sale['financial_year_id'] ?: $fyId);
        try {
            \App\Services\FinancialYearService::assertWritable((int)$companyId, $saleFyId, $invoiceDate, 'update this sales invoice');
        } catch (\Throwable $fyErr) {
            $this->flash('danger', $fyErr->getMessage());
            $this->redirect('/sales/edit/' . $id);
            return;
        }
        $dueDate = parseDateToDb($this->request->input('due_date'));
        $paymentMode = $this->request->input('payment_mode', 'credit');
        $salesType = $this->request->input('sales_type', 'tax_invoice');
        $referenceNo = trim($this->request->input('reference_no', ''));
        $notes = trim($this->request->input('notes', ''));

        $rawItems = $this->request->input('items', []);
        if (empty($customerId) || empty($rawItems)) {
            $this->flash('danger', 'Please select a customer and at least one line item.');
            $this->redirect('/sales/edit/' . $id);
            return;
        }

        $customer = $this->customerModel->find($customerId);
        if (!$customer) {
            $this->flash('danger', 'Selected customer does not exist.');
            $this->redirect('/sales/edit/' . $id);
            return;
        }

        $customerStateCode = $customer['state_code'] ?: '27';
        $placeOfSupply = $customer['state'];
        $isInterstate = GstEngine::isInterstate($companyStateCode, $customerStateCode);

        GstCompositionService::ensureSchema();
        SettlementEngine::ensureSchema();
        $settlementWindowEnabled = GlobalSettingsService::isSalesSettlementWindowEnabled((int)$companyId);
        $useSplitSettlement = $settlementWindowEnabled && ((string)$this->request->input('settlement_window_used', '0') === '1');
        if ($useSplitSettlement) {
            \App\Services\VoucherSettlementService::ensureSchema();
        }
        $rawSettlements = $this->request->input('settlements', []);
        if (!is_array($rawSettlements)) {
            $rawSettlements = [];
        }
        $existingAdjRowsForEdit = BillAdjustmentService::getVoucherAdjustments((int)$companyId, 'sale', (int)$id);
        $existingSnapshotsById = [];
        foreach ($existingAdjRowsForEdit as $er) {
            $existingSnapshotsById[(int)$er['id']] = $er;
        }
        $billAdjEnabledForSave = (GlobalSettingsService::isBillAdjustmentsSalesEnabled((int)$companyId) || !empty($existingAdjRowsForEdit))
            && \App\Services\PermissionService::can(null, 'sales.use_bill_adjustments');
        $rawBillAdjustments = $billAdjEnabledForSave ? $this->request->input('bill_adjustments', []) : [];
        if (!is_array($rawBillAdjustments)) {
            $rawBillAdjustments = [];
        }
        if ($billAdjEnabledForSave) {
            BillAdjustmentService::ensureSchemaAndPermissions();
        }

        // Duplicate submission guard when Settlement Window token is sent
        $editTokenKey = '_sale_edit_token_' . $id;
        $editConsumedKey = '_sale_edit_consumed_' . $id;
        $incomingToken = trim((string)$this->request->input('submit_token', ''));
        $expectedToken = (string)Session::get($editTokenKey, '');
        $lastConsumedToken = (string)Session::get($editConsumedKey, '');
        if ($incomingToken !== '' && (
            ($lastConsumedToken !== '' && hash_equals($lastConsumedToken, $incomingToken))
            || ($expectedToken !== '' && !hash_equals($expectedToken, $incomingToken))
        )) {
            $this->flash('warning', 'This invoice update was already submitted. Duplicate submission prevented.');
            $this->redirect('/sales/view/' . $id);
            return;
        }
        if ($incomingToken !== '') {
            Session::remove($editTokenKey);
            Session::set($editConsumedKey, $incomingToken);
        }
        // Preserve historical invoice regime when editing past invoices across a Regular <-> Composition switch
        $effectiveRegime = !empty($sale['gst_regime'])
            ? (string)$sale['gst_regime']
            : GstCompositionService::getEffectiveRegimeForDate((int)$companyId, $invoiceDate);
        $isCompositionSale = ($effectiveRegime === GstCompositionService::REGIME_COMPOSITION);
        $compConfig = $isCompositionSale ? GstCompositionService::getCompanyConfig((int)$companyId) : null;
        $effectiveGstEnabled = $gstEnabled && !$isCompositionSale;
        if ($isCompositionSale) {
            $salesType = 'bill_of_supply';
        }
        $supplyClassification = $isCompositionSale
            ? trim((string)$this->request->input('supply_classification', $sale['supply_classification'] ?? GstCompositionService::defaultSupplyClassForCategory((string)($compConfig['composition_category'] ?? 'trader'))))
            : ($sale['supply_classification'] ?? 'taxable_goods');
        $isEcommerceSupply = !empty($this->request->input('is_ecommerce_supply')) ? 1 : 0;
        $ecommerceTcsApplicable = !empty($this->request->input('ecommerce_tcs_applicable')) ? 1 : 0;

        // Preserve original invoice's tax_inclusive pricing basis when editing historical invoices
        $taxInclusive = $effectiveGstEnabled && !empty($sale['tax_inclusive']);
        $db = Database::getInstance();

        try {
            $db->transaction(function(Database $db) use (
                $companyId, $fyId, $userId, $effectiveGstEnabled, $isCompositionSale, $effectiveRegime,
                $supplyClassification, $isEcommerceSupply, $ecommerceTcsApplicable,
                $id, $sale, $saleFyId, $customerId, $customer, $customerStateCode,
                $invoiceDate, $dueDate, $paymentMode, $salesType, $referenceNo, $notes, $placeOfSupply, $isInterstate, $rawItems,
                $taxInclusive, $useSplitSettlement, $rawSettlements, $rawBillAdjustments, $existingSnapshotsById
            ) {
                $invoiceNumber = $sale['invoice_number'];

                // 1. Compute item lines
                $allowItemDiscount = GlobalSettingsService::isSalesItemDiscountEnabled((int)$companyId);
                $allowItemDiscountPct = GlobalSettingsService::isSalesItemDiscountPercentEnabled((int)$companyId);
                $grossTotal = 0.00;
                $itemDiscountTotal = 0.00;
                $taxableTotal = 0.00;
                $cgstTotal = 0.00;
                $sgstTotal = 0.00;
                $igstTotal = 0.00;
                $processedItems = [];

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
                    $gstRate = $isCompositionSale ? 0.0 : (float)($raw['gst_rate'] ?? 0);

                    if ($itemId <= 0 || $qty <= 0) {
                        continue;
                    }

                    $itemRecord = $this->itemModel->find($itemId);
                    $itemName = $itemRecord ? $itemRecord['name'] : ($raw['item_name'] ?? 'Item');
                    $submittedBc = trim((string)($raw['barcode'] ?? ''));
                    $barcode = $submittedBc !== '' ? $submittedBc : ($itemRecord ? $itemRecord['barcode'] : null);
                    $hsnSac = $itemRecord ? $itemRecord['hsn_sac'] : null;
                    $unitName = $raw['unit_name'] ?? 'PCS';
                    $costRate = StockEngine::getItemCostRate($companyId, $itemId);

                    $computed = GstEngine::computeLineItem($qty, $rate, $discPct, $discAmt, $gstRate, $isInterstate, $effectiveGstEnabled, $discMode, $taxInclusive);

                    $grossTotal += $computed['gross_amount'];
                    $itemDiscountTotal += $computed['discount_amount'];
                    $taxableTotal += $computed['taxable_amount'];
                    $cgstTotal += $computed['cgst_amount'];
                    $sgstTotal += $computed['sgst_amount'];
                    $igstTotal += $computed['igst_amount'];

                    $processedItems[] = [
                        'item_id' => $itemId,
                        'item_name' => $itemName,
                        'barcode' => $barcode,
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
                        'cost_rate' => $costRate
                    ];
                }

                if (empty($processedItems)) {
                    throw new Exception("Invoice must contain at least one valid line item.");
                }

                // Enforce GST Composition statutory rules (inter-state outward, e-commerce TCS, exclusions, Sec 10(1) mixed-service cap)
                if ($isCompositionSale) {
                    $compCheck = GstCompositionService::validateCompositionSale((int)$companyId, [
                        'invoice_date' => $invoiceDate,
                        'is_interstate' => $isInterstate,
                        'place_of_supply' => $placeOfSupply,
                        'supply_classification' => $supplyClassification,
                        'is_ecommerce_supply' => $isEcommerceSupply,
                        'ecommerce_tcs_applicable' => $ecommerceTcsApplicable,
                        'taxable_amount' => $taxableTotal,
                        'financial_year_id' => $fyId,
                    ]);
                    $supplyClassification = (string)($compCheck['supply_classification'] ?? $supplyClassification);
                    $compositionWarnings = $compCheck['warnings'] ?? [];
                }

                // Prevent ordinary Sales Entry from selling stock reserved for Pre-Orders
                \App\Services\PreOrderService::validateOrdinarySaleStockAvailability((int)$companyId, $processedItems, isset($id) ? (int)$id : null);

                // Apply configurable Bill Adjustments / Additional Charges (server-side authoritative + multi-rate GST)
                $adjResult = BillAdjustmentService::computeVoucherAdjustments(
                    (int)$companyId,
                    'sale',
                    $processedItems,
                    $rawBillAdjustments,
                    $isInterstate,
                    $effectiveGstEnabled,
                    $isCompositionSale,
                    $existingSnapshotsById
                );
                $taxableTotal = $adjResult['net_taxable_total'];
                $cgstTotal = $adjResult['cgst_total'];
                $sgstTotal = $adjResult['sgst_total'];
                $igstTotal = $adjResult['igst_total'];
                $totalTax = $adjResult['total_tax'];
                $preRound = $adjResult['pre_round_total'];
                $grandTotal = $adjResult['grand_total'];
                $roundOff = $adjResult['round_off'];

                // Phase 8 & 9: Enforce discount permission, max discount %, and max invoice amount
                $maxLineDiscPct = 0.0;
                foreach ($processedItems as $pi) {
                    if ($pi['discount_percent'] > $maxLineDiscPct) {
                        $maxLineDiscPct = (float)$pi['discount_percent'];
                    }
                }
                $limitError = \App\Services\PermissionService::validateSalesLimits(
                    (float)$grandTotal,
                    $maxLineDiscPct,
                    $itemDiscountTotal > 0 || $maxLineDiscPct > 0
                );
                if ($limitError !== null) {
                    throw new Exception($limitError);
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
                    $paidAmount = (float)$this->request->input('paid_amount', $sale['paid_amount'] ?? 0.00);
                    if ($paymentMode === 'cash' || $paymentMode === 'upi' || $paymentMode === 'bank') {
                        $paidAmount = $grandTotal;
                    } else {
                        $paidAmount = max(0.00, min($grandTotal, round($paidAmount, 2)));
                    }
                    $balanceAmount = max(0, round($grandTotal - $paidAmount, 2));
                    $paymentStatus = ($balanceAmount == 0) ? 'paid' : (($paidAmount > 0) ? 'partial' : 'unpaid');
                }

                // 2. Clear old stock movements, ledger entries, and sales items
                $db->execute(
                    "DELETE FROM `stock_movements` 
                     WHERE `company_id` = :comp_id AND `transaction_type` = 'sale' AND `transaction_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );
                $db->execute(
                    "DELETE FROM `ledger_entries` 
                     WHERE `company_id` = :comp_id AND `voucher_type` = 'sale' AND `voucher_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );
                $db->execute(
                    "DELETE FROM `sales_items` 
                     WHERE `company_id` = :comp_id AND `sale_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 3. Update Sales Header
                if ($isCompositionSale) {
                    $compCheck = GstCompositionService::validateCompositionSale((int)$companyId, [
                        'invoice_date' => $invoiceDate,
                        'is_interstate' => $isInterstate,
                        'place_of_supply' => $placeOfSupply,
                        'supply_classification' => $supplyClassification,
                        'is_ecommerce_supply' => $isEcommerceSupply,
                        'ecommerce_tcs_applicable' => $ecommerceTcsApplicable,
                        'taxable_amount' => max(0.0, $taxableTotal - (float)($sale['taxable_amount'] ?? 0)),
                        'financial_year_id' => $fyId,
                    ]);
                    $supplyClassification = (string)($compCheck['supply_classification'] ?? $supplyClassification);
                }

                $sqlUpdate = "UPDATE `sales` SET 
                    `invoice_date` = :inv_date,
                    `due_date` = :due_date,
                    `customer_id` = :cust_id,
                    `customer_name` = :cust_name,
                    `customer_mobile` = :cust_mobile,
                    `customer_gstin` = :cust_gstin,
                    `customer_state` = :cust_state,
                    `customer_state_code` = :cust_scode,
                    `place_of_supply` = :pos,
                    `is_interstate` = :is_inter,
                    `gst_regime` = :gst_regime,
                    `supply_classification` = :supply_cls,
                    `is_ecommerce_supply` = :is_ecom,
                    `ecommerce_tcs_applicable` = :ecom_tcs,
                    `payment_mode` = :pmode,
                    `sales_type` = :stype,
                    `reference_no` = :ref_no,
                    `gross_amount` = :gross,
                    `item_discount_amount` = :item_disc,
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

                $db->execute($sqlUpdate, [
                    'id' => $id,
                    'comp_id' => $companyId,
                    'inv_date' => $invoiceDate,
                    'due_date' => $dueDate,
                    'cust_id' => $customerId,
                    'cust_name' => $customer['name'],
                    'cust_mobile' => $customer['mobile'],
                    'cust_gstin' => $customer['gstin'],
                    'cust_state' => $customer['state'],
                    'cust_scode' => $customerStateCode,
                    'pos' => $placeOfSupply,
                    'is_inter' => $isInterstate ? 1 : 0,
                    'gst_regime' => $effectiveRegime,
                    'supply_cls' => $supplyClassification,
                    'is_ecom' => $isEcommerceSupply,
                    'ecom_tcs' => $ecommerceTcsApplicable,
                    'pmode' => $paymentMode,
                    'stype' => $salesType,
                    'ref_no' => $referenceNo,
                    'gross' => $grossTotal,
                    'item_disc' => $itemDiscountTotal,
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

                // 4. Insert new items and stock movements
                $stmtItem = $db->getConnection()->prepare(
                    "INSERT INTO `sales_items` 
                     (`company_id`, `sale_id`, `item_id`, `item_name`, `barcode`, `hsn_sac`, `quantity`, `unit_name`, `rate`, `discount_percent`, `discount_amount`, `taxable_amount`, `gst_rate`, `cgst_rate`, `cgst_amount`, `sgst_rate`, `sgst_amount`, `igst_rate`, `igst_amount`, `total_amount`, `cost_rate`) 
                     VALUES 
                     (:company_id, :sale_id, :item_id, :item_name, :barcode, :hsn_sac, :quantity, :unit_name, :rate, :discount_percent, :discount_amount, :taxable_amount, :gst_rate, :cgst_rate, :cgst_amount, :sgst_rate, :sgst_amount, :igst_rate, :igst_amount, :total_amount, :cost_rate)"
                );

                foreach ($processedItems as $pItem) {
                    $stmtItem->execute(array_merge(['company_id' => $companyId, 'sale_id' => $id], $pItem));
                    $saleItemId = $db->lastInsertId();

                    $saleRowBc = trim((string)($pItem['barcode'] ?? ''));
                    $saleItemBarcodeId = $saleRowBc !== ''
                        ? \App\Services\BarcodeService::resolveItemBarcodeId($db, (int)$companyId, (int)$pItem['item_id'], $saleRowBc)
                        : null;
                    StockEngine::recordMovement(
                        $companyId,
                        $fyId,
                        $pItem['item_id'],
                        'sale',
                        $id,
                        $saleItemId,
                        $invoiceDate,
                        0.000,
                        $pItem['quantity'],
                        $pItem['rate'],
                        $pItem['taxable_amount'],
                        "Sale Invoice {$invoiceNumber} (Updated)",
                        $saleItemBarcodeId,
                        $saleRowBc !== '' ? $saleRowBc : null
                    );
                }

                // 5. Post double-entry accounting ledger
                $customerAccountId = AccountingEngine::getCustomerAccountId($companyId, $customerId, $customer['name']);
                $salesAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Sales Account', 'income', 13);
                $roundOffAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Round Off Account', 'expenses', 18);

                $ledgerLines = [];
                if ($splitResult !== null) {
                    $ledgerLines = array_merge(
                        $ledgerLines,
                        \App\Services\VoucherSettlementService::buildLedgerLines('sale', $invoiceNumber, $customerAccountId, $splitResult)
                    );
                } elseif ($paymentMode === 'cash') {
                    $cashAccountId = AccountingEngine::getPrimaryCashAccountId($companyId);
                    $ledgerLines[] = ['account_id' => $cashAccountId, 'debit' => $grandTotal, 'credit' => 0.00, 'narration' => "Cash Sale {$invoiceNumber}"];
                } elseif ($paymentMode === 'bank' || $paymentMode === 'upi') {
                    $bankAccountId = AccountingEngine::getPrimaryBankAccountId($companyId);
                    $ledgerLines[] = ['account_id' => $bankAccountId, 'debit' => $grandTotal, 'credit' => 0.00, 'narration' => "Bank/UPI Sale {$invoiceNumber}"];
                } else {
                    $ledgerLines[] = ['account_id' => $customerAccountId, 'debit' => $grandTotal, 'credit' => 0.00, 'narration' => "Credit Sale {$invoiceNumber}"];
                    if ($paidAmount > 0) {
                        if ($paymentMode === 'cheque') {
                            $bankAccountId = AccountingEngine::getPrimaryBankAccountId($companyId);
                            $ledgerLines[] = ['account_id' => $bankAccountId, 'debit' => $paidAmount, 'credit' => 0.00, 'narration' => "Partial Cheque Received on {$invoiceNumber}"];
                        } else {
                            $cashAccountId = AccountingEngine::getPrimaryCashAccountId($companyId);
                            $ledgerLines[] = ['account_id' => $cashAccountId, 'debit' => $paidAmount, 'credit' => 0.00, 'narration' => "Partial Cash Received on Credit Sale {$invoiceNumber}"];
                        }
                        $ledgerLines[] = ['account_id' => $customerAccountId, 'debit' => 0.00, 'credit' => $paidAmount, 'narration' => "Partial Payment Received on {$invoiceNumber}"];
                    }
                }

                if (!empty($adjResult['adjustments'])) {
                    $ledgerLines = array_merge(
                        $ledgerLines,
                        BillAdjustmentService::buildRevenueAndAdjustmentLedgerLines((int)$companyId, 'sale', $invoiceNumber, $adjResult, $salesAccountId)
                    );
                } else {
                    $ledgerLines[] = ['account_id' => $salesAccountId, 'debit' => 0.00, 'credit' => $taxableTotal, 'narration' => "Sales Value for {$invoiceNumber}"];
                }

                if ($effectiveGstEnabled && $totalTax > 0) {
                    if ($isInterstate) {
                        $igstAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Output IGST', 'liabilities', 8);
                        $ledgerLines[] = ['account_id' => $igstAccountId, 'debit' => 0.00, 'credit' => $igstTotal, 'narration' => "Output IGST on {$invoiceNumber}"];
                    } else {
                        $cgstAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Output CGST', 'liabilities', 8);
                        $sgstAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Output SGST', 'liabilities', 8);
                        $ledgerLines[] = ['account_id' => $cgstAccountId, 'debit' => 0.00, 'credit' => $cgstTotal, 'narration' => "Output CGST on {$invoiceNumber}"];
                        $ledgerLines[] = ['account_id' => $sgstAccountId, 'debit' => 0.00, 'credit' => $sgstTotal, 'narration' => "Output SGST on {$invoiceNumber}"];
                    }
                }

                if ($roundOff > 0) {
                    $ledgerLines[] = ['account_id' => $roundOffAccountId, 'debit' => 0.00, 'credit' => $roundOff, 'narration' => "Round Off on {$invoiceNumber}"];
                } elseif ($roundOff < 0) {
                    $ledgerLines[] = ['account_id' => $roundOffAccountId, 'debit' => abs($roundOff), 'credit' => 0.00, 'narration' => "Round Off on {$invoiceNumber}"];
                }

                AccountingEngine::postVoucher($companyId, $fyId, 'sale', $id, $invoiceNumber, $invoiceDate, $ledgerLines);

                if ($splitResult !== null) {
                    \App\Services\VoucherSettlementService::saveVoucherSettlements(
                        $db,
                        (int)$companyId,
                        (int)$saleFyId,
                        'sale',
                        (int)$id,
                        $splitResult['entries']
                    );
                } else {
                    \App\Services\VoucherSettlementService::deleteVoucherSettlements($db, (int)$companyId, 'sale', (int)$id);
                }

                BillAdjustmentService::saveVoucherAdjustments(
                    $db,
                    (int)$companyId,
                    (int)$saleFyId,
                    'sale',
                    (int)$id,
                    $adjResult['adjustments']
                );

                $db->execute(
                    "UPDATE `sales` SET `initial_paid_amount` = :init_paid WHERE `id` = :id AND `company_id` = :cid",
                    ['init_paid' => $paidAmount, 'id' => $id, 'cid' => $companyId]
                );
                if (!empty($sale['customer_id']) && (int)$sale['customer_id'] !== (int)$customerId) {
                    SettlementEngine::reconcileCustomerReceivables((int)$companyId, (int)$sale['customer_id'], $db);
                }
                SettlementEngine::reconcileCustomerReceivables((int)$companyId, (int)$customerId, $db);

                AuditLog::log('Invoice Updated', 'Sales', $id, ['invoice_number' => $invoiceNumber, 'grand_total' => $grandTotal]);
            });

            $this->flash('success', "Invoice [{$sale['invoice_number']}] updated successfully.");
            $this->redirect('/sales/view/' . $id);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/sales/edit/' . $id);
        }
    }

    public function delete(int $id): void
    {
        $companyId = Session::getCompanyId();
        $sale = $this->saleModel->find($id);
        if (!$sale || (int)$sale['company_id'] !== $companyId) {
            $this->flash('danger', 'Invoice not found.');
            $this->redirect('/sales');
            return;
        }
        if (!\App\Services\PermissionService::canAccessRecord(isset($sale['created_by']) ? (int)$sale['created_by'] : null)
            || (!empty($sale['customer_id']) && !\App\Services\PermissionService::canAccessCustomer((int)$sale['customer_id']))) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to delete this invoice.');
        }

        try {
            \App\Services\FinancialYearService::assertWritable((int)$companyId, (int)$sale['financial_year_id'], null, 'delete this sales invoice');
        } catch (\Throwable $fyErr) {
            $this->flash('danger', $fyErr->getMessage());
            $this->redirect('/sales');
            return;
        }

        $db = Database::getInstance();
        try {
            $db->transaction(function(Database $db) use ($companyId, $id, $sale) {
                // 1. Delete associated stock movements
                $db->execute(
                    "DELETE FROM `stock_movements` 
                     WHERE `company_id` = :comp_id AND `transaction_type` = 'sale' AND `transaction_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 2. Delete associated double-entry ledger entries, split settlements & bill adjustments
                \App\Services\VoucherSettlementService::deleteVoucherSettlements($db, (int)$companyId, 'sale', (int)$id);
                BillAdjustmentService::deleteVoucherAdjustments($db, (int)$companyId, 'sale', (int)$id);
                $db->execute(
                    "DELETE FROM `ledger_entries` 
                     WHERE `company_id` = :comp_id AND `voucher_type` = 'sale' AND `voucher_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 3. Delete receipt allocations if any
                $db->execute(
                    "DELETE FROM `receipt_allocations` 
                     WHERE `company_id` = :comp_id AND `sale_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 4. Delete sales line items
                $db->execute(
                    "DELETE FROM `sales_items` 
                     WHERE `company_id` = :comp_id AND `sale_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 5. Delete sales record
                $db->execute(
                    "DELETE FROM `sales` 
                     WHERE `company_id` = :comp_id AND `id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                if (!empty($sale['customer_id'])) {
                    SettlementEngine::reconcileCustomerReceivables((int)$companyId, (int)$sale['customer_id'], $db);
                }

                // 6. Synchronize numbering series to highest remaining invoice number + 1
                $highestRemaining = NumberingEngine::getHighestExistingNumber($companyId, (int)$sale['financial_year_id'], 'sale');
                $db->execute(
                    "UPDATE `numbering_series` SET `next_number` = :next_num 
                     WHERE `company_id` = :comp_id AND `financial_year_id` = :fy_id AND `voucher_type` = 'sale'",
                    ['next_num' => $highestRemaining + 1, 'comp_id' => $companyId, 'fy_id' => (int)$sale['financial_year_id']]
                );

                AuditLog::log('Invoice Deleted', 'Sales', $id, ['invoice_number' => $sale['invoice_number'], 'grand_total' => $sale['grand_total']]);
            });

            $this->flash('success', "Invoice [{$sale['invoice_number']}] has been permanently deleted.");
        } catch (\Throwable $e) {
            error_log("Failed to delete invoice {$id}: " . $e->getMessage());
            $this->flash('danger', 'Failed to delete invoice: ' . $e->getMessage());
        }

        $this->redirect('/sales');
    }
}
