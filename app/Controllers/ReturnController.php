<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\SalesReturn;
use App\Models\PurchaseReturn;
use App\Models\Customer;
use App\Models\Vendor;
use App\Models\Item;
use App\Models\AuditLog;
use App\Services\GstEngine;
use App\Services\StockEngine;
use App\Services\AccountingEngine;
use App\Services\NumberingEngine;
use App\Services\GlobalSettingsService;
use Exception;

class ReturnController extends Controller
{
    private SalesReturn $salesReturnModel;
    private PurchaseReturn $purchaseReturnModel;
    private Customer $customerModel;
    private Vendor $vendorModel;
    private Item $itemModel;

    public function __construct()
    {
        parent::__construct();
        $this->salesReturnModel = new SalesReturn();
        $this->purchaseReturnModel = new PurchaseReturn();
        $this->customerModel = new Customer();
        $this->vendorModel = new Vendor();
        $this->itemModel = new Item();
    }

    /**
     * Legacy /returns route -> Sales Returns
     */
    public function index(): void
    {
        $this->salesIndex();
    }

    /**
     * Sales Returns (Credit Notes) List
     */
    public function salesIndex(): void
    {
        $companyId = Session::getCompanyId();
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $db = Database::getInstance();

        $search = trim((string)$this->request->input('search', ''));
        $startDate = parseDateToDb($this->request->input('start_date') ?: $this->request->input('from_date'));
        $endDate = parseDateToDb($this->request->input('end_date') ?: $this->request->input('to_date'));

        $sql = "SELECT sr.*, c.mobile as customer_phone
                FROM `sales_returns` sr
                LEFT JOIN `customers` c ON sr.customer_id = c.id
                WHERE sr.company_id = :comp_id";
        $params = ['comp_id' => $companyId];
        if ($fyId > 0) {
            $sql .= " AND sr.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if ($search !== '') {
            $like = "%{$search}%";
            $sql .= " AND (sr.return_number LIKE :s1 OR sr.customer_name LIKE :s2 OR sr.reason LIKE :s3)";
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
        }
        if ($startDate) {
            $sql .= " AND sr.return_date >= :start_date";
            $params['start_date'] = $startDate;
        }
        if ($endDate) {
            $sql .= " AND sr.return_date <= :end_date";
            $params['end_date'] = $endDate;
        }

        $sql .= " ORDER BY sr.return_date DESC, sr.id DESC";
        $salesReturns = $db->fetchAll($sql, $params);

        $this->view('transactions.returns.sales_index', [
            'pageTitle' => 'Sales Returns (Credit Notes)',
            'salesReturns' => $salesReturns,
            'search' => $search,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]);
    }

    /**
     * Purchase Returns (Debit Notes) List
     */
    public function purchasesIndex(): void
    {
        $companyId = Session::getCompanyId();
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $db = Database::getInstance();

        $search = trim((string)$this->request->input('search', ''));
        $startDate = parseDateToDb($this->request->input('start_date') ?: $this->request->input('from_date'));
        $endDate = parseDateToDb($this->request->input('end_date') ?: $this->request->input('to_date'));

        $sql = "SELECT pr.*, v.mobile as vendor_phone
                FROM `purchase_returns` pr
                LEFT JOIN `vendors` v ON pr.vendor_id = v.id
                WHERE pr.company_id = :comp_id";
        $params = ['comp_id' => $companyId];
        if ($fyId > 0) {
            $sql .= " AND pr.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if ($search !== '') {
            $like = "%{$search}%";
            $sql .= " AND (pr.return_number LIKE :s1 OR pr.vendor_name LIKE :s2 OR pr.reason LIKE :s3)";
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
        }
        if ($startDate) {
            $sql .= " AND pr.return_date >= :start_date";
            $params['start_date'] = $startDate;
        }
        if ($endDate) {
            $sql .= " AND pr.return_date <= :end_date";
            $params['end_date'] = $endDate;
        }

        $sql .= " ORDER BY pr.return_date DESC, pr.id DESC";
        $purchaseReturns = $db->fetchAll($sql, $params);

        $this->view('transactions.returns.purchases_index', [
            'pageTitle' => 'Purchase Returns (Debit Notes)',
            'purchaseReturns' => $purchaseReturns,
            'search' => $search,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]);
    }

    public function createSalesReturn(): void
    {
        $customers = $this->customerModel->getCustomersWithOutstanding();
        $items = $this->itemModel->getItemsWithDetails();

        $this->view('transactions.returns.sales_form', [
            'pageTitle' => 'New Sales Return (Credit Note)',
            'customers' => $customers,
            'items' => $items,
            'taxInclusive' => GlobalSettingsService::isSalesTaxInclusive((int)$companyId)
        ]);
    }

    public function storeSalesReturn(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $userId = Session::getUserId();
        $gstEnabled = Session::get('gst_enabled', true);
        $companyStateCode = Session::get('company_state_code', '27');

        $customerId = (int)$this->request->input('customer_id');
        $returnDate = parseDateToDb($this->request->input('return_date')) ?: date('Y-m-d');
        $reason = trim((string)$this->request->input('reason', '')) ?: 'Goods Damaged / Customer Returned';
        $rawItems = $this->request->input('items', []);

        if (empty($customerId) || empty($rawItems)) {
            $this->flash('danger', 'Please select customer and return item.');
            $this->redirect('/returns/sales/create');
            return;
        }

        $customer = $this->customerModel->find($customerId);
        if (!$customer) {
            $this->flash('danger', 'Selected customer not found.');
            $this->redirect('/returns/sales/create');
            return;
        }

        $customerStateCode = $customer['state_code'] ?: '27';
        $isInterstate = GstEngine::isInterstate($companyStateCode, $customerStateCode);

        $db = Database::getInstance();

        try {
            $db->transaction(function (Database $db) use (
                $companyId, $fyId, $userId, $gstEnabled, $customerId, $customer, $returnDate,
                $reason, $isInterstate, $rawItems
            ) {
                $returnNumber = NumberingEngine::getNextNumber($companyId, $fyId, 'sales_return');
                $salesTaxInclusive = $gstEnabled && GlobalSettingsService::isSalesTaxInclusive((int)$companyId);

                $taxableTotal = 0.00;
                $cgstTotal = 0.00;
                $sgstTotal = 0.00;
                $igstTotal = 0.00;
                $processedItems = [];

                foreach ($rawItems as $raw) {
                    $itemId = (int)($raw['item_id'] ?? 0);
                    $qty = (float)($raw['quantity'] ?? 0);
                    $rate = (float)($raw['rate'] ?? 0);
                    $discPct = (float)($raw['discount_percent'] ?? 0);
                    $gstRate = (float)($raw['gst_rate'] ?? 0);

                    if ($itemId <= 0 || $qty <= 0) {
                        continue;
                    }

                    $itemRecord = $this->itemModel->find($itemId);
                    $itemName = $itemRecord ? $itemRecord['name'] : 'Item';
                    $hsnSac = $itemRecord ? $itemRecord['hsn_sac'] : null;

                    $computed = GstEngine::computeLineItem($qty, $rate, $discPct, 0.00, $gstRate, $isInterstate, $gstEnabled, 'percent', $salesTaxInclusive);

                    $taxableTotal += $computed['taxable_amount'];
                    $cgstTotal += $computed['cgst_amount'];
                    $sgstTotal += $computed['sgst_amount'];
                    $igstTotal += $computed['igst_amount'];

                    $processedItems[] = [
                        'item_id' => $itemId,
                        'item_name' => $itemName,
                        'hsn_sac' => $hsnSac,
                        'quantity' => $qty,
                        'unit_name' => $raw['unit_name'] ?? 'PCS',
                        'rate' => $rate,
                        'discount_amount' => $computed['discount_amount'],
                        'taxable_amount' => $computed['taxable_amount'],
                        'gst_rate' => $computed['gst_rate'],
                        'cgst_amount' => $computed['cgst_amount'],
                        'sgst_amount' => $computed['sgst_amount'],
                        'igst_amount' => $computed['igst_amount'],
                        'total_amount' => $computed['total_amount']
                    ];
                }

                if (empty($processedItems)) {
                    throw new Exception('Please add at least one valid item with quantity greater than zero.');
                }

                $taxableTotal = round($taxableTotal, 2);
                $cgstTotal = round($cgstTotal, 2);
                $sgstTotal = round($sgstTotal, 2);
                $igstTotal = round($igstTotal, 2);
                $totalTax = round($cgstTotal + $sgstTotal + $igstTotal, 2);
                $grandTotal = round($taxableTotal + $totalTax, 2);

                // Insert Return Header
                $sqlSr = "INSERT INTO `sales_returns`
                    (`company_id`, `financial_year_id`, `return_number`, `return_date`, `customer_id`, `customer_name`, `reason`, `gross_amount`, `taxable_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`, `total_tax_amount`, `grand_total`, `status`, `created_by`)
                    VALUES
                    (:comp_id, :fy_id, :rnum, :rdate, :cid, :cname, :reason, :gross, :taxable, :cgst, :sgst, :igst, :tax_amt, :grand, 'active', :uid)";

                $db->execute($sqlSr, [
                    'comp_id' => $companyId,
                    'fy_id' => $fyId,
                    'rnum' => $returnNumber,
                    'rdate' => $returnDate,
                    'cid' => $customerId,
                    'cname' => $customer['name'],
                    'reason' => $reason,
                    'gross' => $taxableTotal,
                    'taxable' => $taxableTotal,
                    'cgst' => $cgstTotal,
                    'sgst' => $sgstTotal,
                    'igst' => $igstTotal,
                    'tax_amt' => $totalTax,
                    'grand' => $grandTotal,
                    'uid' => $userId
                ]);

                $srId = $db->lastInsertId();

                // Insert Items & Increase Stock Movement
                $stmtItem = $db->getConnection()->prepare(
                    "INSERT INTO `sales_return_items`
                     (`company_id`, `sales_return_id`, `item_id`, `item_name`, `hsn_sac`, `quantity`, `unit_name`, `rate`, `discount_amount`, `taxable_amount`, `gst_rate`, `cgst_amount`, `sgst_amount`, `igst_amount`, `total_amount`)
                     VALUES
                     (:company_id, :sr_id, :item_id, :item_name, :hsn_sac, :quantity, :unit_name, :rate, :discount_amount, :taxable_amount, :gst_rate, :cgst_amount, :sgst_amount, :igst_amount, :total_amount)"
                );

                foreach ($processedItems as $pItem) {
                    $stmtItem->execute(array_merge(['company_id' => $companyId, 'sr_id' => $srId], $pItem));

                    // Sales Return increases stock (qty_in)
                    StockEngine::recordMovement(
                        $companyId,
                        $fyId,
                        $pItem['item_id'],
                        'sales_return',
                        $srId,
                        null,
                        $returnDate,
                        $pItem['quantity'],
                        0.000,
                        $pItem['rate'],
                        $pItem['taxable_amount'],
                        "Sales Return {$returnNumber}"
                    );
                }

                // Reverse Double-Entry Accounting
                $customerAccountId = AccountingEngine::getCustomerAccountId($companyId, $customerId, $customer['name']);
                $salesReturnAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Sales Return Account', 'income', 13);

                $ledgerLines = [];
                $ledgerLines[] = ['account_id' => $salesReturnAccountId, 'debit' => $taxableTotal, 'credit' => 0.00, 'narration' => "Sales Return {$returnNumber}"];

                if ($gstEnabled && $totalTax > 0) {
                    if ($isInterstate) {
                        $igstId = AccountingEngine::getOrCreateAccount($companyId, 'Output IGST', 'liabilities', 8);
                        $ledgerLines[] = ['account_id' => $igstId, 'debit' => $igstTotal, 'credit' => 0.00, 'narration' => "Output IGST Reversal {$returnNumber}"];
                    } else {
                        $cgstId = AccountingEngine::getOrCreateAccount($companyId, 'Output CGST', 'liabilities', 8);
                        $sgstId = AccountingEngine::getOrCreateAccount($companyId, 'Output SGST', 'liabilities', 8);
                        $ledgerLines[] = ['account_id' => $cgstId, 'debit' => $cgstTotal, 'credit' => 0.00, 'narration' => "Output CGST Reversal {$returnNumber}"];
                        $ledgerLines[] = ['account_id' => $sgstId, 'debit' => $sgstTotal, 'credit' => 0.00, 'narration' => "Output SGST Reversal {$returnNumber}"];
                    }
                }

                $ledgerLines[] = ['account_id' => $customerAccountId, 'debit' => 0.00, 'credit' => $grandTotal, 'narration' => "Credit Note for Sales Return {$returnNumber}"];

                AccountingEngine::postVoucher($companyId, $fyId, 'sales_return', $srId, $returnNumber, $returnDate, $ledgerLines);

                AuditLog::log('Sales Return Created', 'Returns', $srId, ['return_number' => $returnNumber]);
                return $srId;
            });

            $this->flash('success', "Sales Return recorded successfully. Stock restored and customer ledger updated.");
            $this->redirect('/returns/sales');
        } catch (Exception $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/returns/sales/create');
        }
    }

    /**
     * Create Purchase Return (Debit Note) Form
     */
    public function createPurchaseReturn(): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $vendors = $this->vendorModel->getVendorsWithOutstanding();
        $items = $this->itemModel->getItemsWithDetails();
        $purchases = $db->fetchAll(
            "SELECT id, purchase_number, purchase_date, vendor_id, vendor_name, grand_total
             FROM `purchases`
             WHERE `company_id` = :comp_id AND `status` = 'active'
             ORDER BY `purchase_date` DESC, `id` DESC
             LIMIT 100",
            ['comp_id' => $companyId]
        );

        $this->view('transactions.returns.purchase_form', [
            'pageTitle' => 'New Purchase Return (Debit Note)',
            'vendors' => $vendors,
            'items' => $items,
            'purchases' => $purchases,
            'taxInclusive' => GlobalSettingsService::isPurchaseTaxInclusive((int)$companyId)
        ]);
    }

    /**
     * Store Purchase Return (Debit Note), Reduce Stock & Post Double-Entry Ledger
     */
    public function storePurchaseReturn(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $userId = Session::getUserId();
        $gstEnabled = Session::get('gst_enabled', true);
        $companyStateCode = Session::get('company_state_code', '27');

        $vendorId = (int)$this->request->input('vendor_id');
        $originalPurchaseId = $this->request->input('original_purchase_id') ? (int)$this->request->input('original_purchase_id') : null;
        $returnDate = parseDateToDb($this->request->input('return_date')) ?: date('Y-m-d');
        $reason = trim((string)$this->request->input('reason', '')) ?: 'Damaged / Returned to Vendor';
        $rawItems = $this->request->input('items', []);

        if (empty($vendorId) || empty($rawItems)) {
            $this->flash('danger', 'Please select a vendor and at least one return item.');
            $this->redirect('/returns/purchases/create');
            return;
        }

        $vendor = $this->vendorModel->find($vendorId);
        if (!$vendor) {
            $this->flash('danger', 'Selected vendor not found.');
            $this->redirect('/returns/purchases/create');
            return;
        }

        $vendorStateCode = $vendor['state_code'] ?: '27';
        $isInterstate = GstEngine::isInterstate($companyStateCode, $vendorStateCode);

        $db = Database::getInstance();

        try {
            $db->transaction(function (Database $db) use (
                $companyId, $fyId, $userId, $gstEnabled, $vendorId, $vendor, $originalPurchaseId,
                $returnDate, $reason, $isInterstate, $rawItems
            ) {
                $returnNumber = NumberingEngine::getNextNumber($companyId, $fyId, 'purchase_return');
                $purchaseTaxInclusive = $gstEnabled && GlobalSettingsService::isPurchaseTaxInclusive((int)$companyId);

                $taxableTotal = 0.00;
                $cgstTotal = 0.00;
                $sgstTotal = 0.00;
                $igstTotal = 0.00;
                $processedItems = [];

                foreach ($rawItems as $raw) {
                    $itemId = (int)($raw['item_id'] ?? 0);
                    $qty = (float)($raw['quantity'] ?? 0);
                    $rate = (float)($raw['rate'] ?? 0);
                    $discPct = (float)($raw['discount_percent'] ?? 0);
                    $gstRate = (float)($raw['gst_rate'] ?? 0);

                    if ($itemId <= 0 || $qty <= 0) {
                        continue;
                    }

                    $itemRecord = $this->itemModel->find($itemId);
                    $itemName = $itemRecord ? $itemRecord['name'] : 'Item';
                    $hsnSac = $itemRecord ? $itemRecord['hsn_sac'] : null;

                    $computed = GstEngine::computeLineItem($qty, $rate, $discPct, 0.00, $gstRate, $isInterstate, $gstEnabled, 'percent', $purchaseTaxInclusive);

                    $taxableTotal += $computed['taxable_amount'];
                    $cgstTotal += $computed['cgst_amount'];
                    $sgstTotal += $computed['sgst_amount'];
                    $igstTotal += $computed['igst_amount'];

                    $processedItems[] = [
                        'item_id' => $itemId,
                        'item_name' => $itemName,
                        'hsn_sac' => $hsnSac,
                        'quantity' => $qty,
                        'unit_name' => $raw['unit_name'] ?? 'PCS',
                        'rate' => $rate,
                        'discount_amount' => $computed['discount_amount'],
                        'taxable_amount' => $computed['taxable_amount'],
                        'gst_rate' => $computed['gst_rate'],
                        'cgst_amount' => $computed['cgst_amount'],
                        'sgst_amount' => $computed['sgst_amount'],
                        'igst_amount' => $computed['igst_amount'],
                        'total_amount' => $computed['total_amount']
                    ];
                }

                if (empty($processedItems)) {
                    throw new Exception('Please add at least one valid item with quantity greater than zero.');
                }

                $taxableTotal = round($taxableTotal, 2);
                $cgstTotal = round($cgstTotal, 2);
                $sgstTotal = round($sgstTotal, 2);
                $igstTotal = round($igstTotal, 2);
                $totalTax = round($cgstTotal + $sgstTotal + $igstTotal, 2);
                $grandTotal = round($taxableTotal + $totalTax, 2);

                // Validate optional original_purchase_id belongs to this company
                $validOrigPurchaseId = null;
                if ($originalPurchaseId) {
                    $orig = $db->fetchOne(
                        "SELECT id FROM `purchases` WHERE `id` = :id AND `company_id` = :comp_id LIMIT 1",
                        ['id' => $originalPurchaseId, 'comp_id' => $companyId]
                    );
                    if ($orig) {
                        $validOrigPurchaseId = (int)$orig['id'];
                    }
                }

                // Insert Purchase Return Header
                $sqlPr = "INSERT INTO `purchase_returns`
                    (`company_id`, `financial_year_id`, `return_number`, `return_date`, `original_purchase_id`, `vendor_id`, `vendor_name`, `reason`, `gross_amount`, `taxable_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`, `total_tax_amount`, `grand_total`, `status`, `created_by`)
                    VALUES
                    (:comp_id, :fy_id, :rnum, :rdate, :orig_pid, :vid, :vname, :reason, :gross, :taxable, :cgst, :sgst, :igst, :tax_amt, :grand, 'active', :uid)";

                $db->execute($sqlPr, [
                    'comp_id' => $companyId,
                    'fy_id' => $fyId,
                    'rnum' => $returnNumber,
                    'rdate' => $returnDate,
                    'orig_pid' => $validOrigPurchaseId,
                    'vid' => $vendorId,
                    'vname' => $vendor['name'],
                    'reason' => $reason,
                    'gross' => $taxableTotal,
                    'taxable' => $taxableTotal,
                    'cgst' => $cgstTotal,
                    'sgst' => $sgstTotal,
                    'igst' => $igstTotal,
                    'tax_amt' => $totalTax,
                    'grand' => $grandTotal,
                    'uid' => $userId
                ]);

                $prId = $db->lastInsertId();

                // Insert Items & Reduce Stock Movement (qty_out)
                $stmtItem = $db->getConnection()->prepare(
                    "INSERT INTO `purchase_return_items`
                     (`company_id`, `purchase_return_id`, `item_id`, `item_name`, `hsn_sac`, `quantity`, `unit_name`, `rate`, `discount_amount`, `taxable_amount`, `gst_rate`, `cgst_amount`, `sgst_amount`, `igst_amount`, `total_amount`)
                     VALUES
                     (:company_id, :pr_id, :item_id, :item_name, :hsn_sac, :quantity, :unit_name, :rate, :discount_amount, :taxable_amount, :gst_rate, :cgst_amount, :sgst_amount, :igst_amount, :total_amount)"
                );

                foreach ($processedItems as $pItem) {
                    $stmtItem->execute(array_merge(['company_id' => $companyId, 'pr_id' => $prId], $pItem));

                    // Purchase Return reduces stock (qty_out)
                    StockEngine::recordMovement(
                        $companyId,
                        $fyId,
                        $pItem['item_id'],
                        'purchase_return',
                        $prId,
                        null,
                        $returnDate,
                        0.000,
                        $pItem['quantity'],
                        $pItem['rate'],
                        $pItem['taxable_amount'],
                        "Purchase Return {$returnNumber}"
                    );
                }

                // Double-Entry Accounting for Purchase Return (Debit Note)
                $vendorAccountId = AccountingEngine::getVendorAccountId($companyId, $vendorId, $vendor['name']);
                $purchaseReturnAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Purchase Return Account', 'expenses', 16);

                $ledgerLines = [];
                // Debit Vendor Account (Reduces vendor payable)
                $ledgerLines[] = ['account_id' => $vendorAccountId, 'debit' => $grandTotal, 'credit' => 0.00, 'narration' => "Debit Note for Purchase Return {$returnNumber}"];

                // Credit Purchase Return Account
                $ledgerLines[] = ['account_id' => $purchaseReturnAccountId, 'debit' => 0.00, 'credit' => $taxableTotal, 'narration' => "Purchase Return {$returnNumber}"];

                // Credit Input GST (Reversing Input Tax Credit)
                if ($gstEnabled && $totalTax > 0) {
                    if ($isInterstate) {
                        $igstId = AccountingEngine::getOrCreateAccount($companyId, 'Input IGST', 'liabilities', 8);
                        $ledgerLines[] = ['account_id' => $igstId, 'debit' => 0.00, 'credit' => $igstTotal, 'narration' => "Input IGST Reversal {$returnNumber}"];
                    } else {
                        $cgstId = AccountingEngine::getOrCreateAccount($companyId, 'Input CGST', 'liabilities', 8);
                        $sgstId = AccountingEngine::getOrCreateAccount($companyId, 'Input SGST', 'liabilities', 8);
                        $ledgerLines[] = ['account_id' => $cgstId, 'debit' => 0.00, 'credit' => $cgstTotal, 'narration' => "Input CGST Reversal {$returnNumber}"];
                        $ledgerLines[] = ['account_id' => $sgstId, 'debit' => 0.00, 'credit' => $sgstTotal, 'narration' => "Input SGST Reversal {$returnNumber}"];
                    }
                }

                AccountingEngine::postVoucher($companyId, $fyId, 'purchase_return', $prId, $returnNumber, $returnDate, $ledgerLines);

                AuditLog::log('Purchase Return Created', 'Returns', $prId, ['return_number' => $returnNumber]);
                return $prId;
            });

            $this->flash('success', "Purchase Return recorded successfully. Stock deducted and vendor ledger updated.");
            $this->redirect('/returns/purchases');
        } catch (Exception $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/returns/purchases/create');
        }
    }
}
