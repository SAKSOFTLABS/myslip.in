<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Vendor;
use App\Models\ItemGroup;
use App\Models\Item;
use App\Models\Purchase;
use App\Services\ExportEngine;
use App\Services\SettlementEngine;
use App\Services\BarcodePictureService;
use App\Services\GlobalSettingsService;

/**
 * PurchaseReportController
 * 
 * Handles Comprehensive Purchase & Purchase Return Reports:
 * 1. Bill Wise Purchase Report (with returns, payments, balances, sorting, filters, export)
 * 2. Item Wise Purchase Report (with item-wise returns, net quantities, gross & net purchases, export)
 * 3. Item Purchase History (chronological line item purchase ledger)
 * 4. Payment History (initial payment + voucher allocations + debit notes)
 */
class PurchaseReportController extends Controller
{
    // =========================================================================
    // 1. BILL WISE PURCHASE REPORT
    // =========================================================================

    /**
     * Display Bill Wise Purchase Report
     */
    public function billWise(): void
    {
        $companyId = Session::getCompanyId();
        SettlementEngine::syncCompanyIfNeeded((int)$companyId);
        $db = Database::getInstance();

        // Capture filters
        $datePreset = trim($this->request->input('date_preset', ''));
        [$fromDate, $toDate] = $this->resolveDatePreset($datePreset, $this->request->input('from_date'), $this->request->input('to_date'));

        $search = trim($this->request->input('search', ''));
        $purchaseNumber = trim($this->request->input('purchase_number', ''));
        $supplierInvoiceNumber = trim($this->request->input('supplier_invoice_number', ''));
        $vendorId = (int)$this->request->input('vendor_id', 0);
        $vendorSearch = trim($this->request->input('vendor_search', ''));
        $createdBy = (int)$this->request->input('created_by', 0);
        $paymentType = trim($this->request->input('payment_type', 'all'));
        $paymentStatus = trim($this->request->input('payment_status', 'all'));
        $billStatus = trim($this->request->input('bill_status', 'all'));

        $minAmount = ($this->request->input('min_amount') !== null && $this->request->input('min_amount') !== '') ? (float)$this->request->input('min_amount') : null;
        $maxAmount = ($this->request->input('max_amount') !== null && $this->request->input('max_amount') !== '') ? (float)$this->request->input('max_amount') : null;
        $minBalance = ($this->request->input('min_balance') !== null && $this->request->input('min_balance') !== '') ? (float)$this->request->input('min_balance') : null;
        $maxBalance = ($this->request->input('max_balance') !== null && $this->request->input('max_balance') !== '') ? (float)$this->request->input('max_balance') : null;
        $discountFilter = trim($this->request->input('discount_filter', 'all'));
        $purchaseTypeFilter = trim($this->request->input('purchase_type_filter', 'all'));
        $cardFilter = trim($this->request->input('card_filter', ''));

        $sort = trim($this->request->input('sort', 'purchase_date'));
        $direction = strtolower(trim($this->request->input('direction', 'desc'))) === 'asc' ? 'asc' : 'desc';

        $perPage = (int)$this->request->input('per_page', 25);
        if (!in_array($perPage, [25, 50, 100], true)) {
            $perPage = 25;
        }
        $page = max(1, (int)$this->request->input('page', 1));

        $filterParams = [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'date_preset' => $datePreset,
            'search' => $search,
            'purchase_number' => $purchaseNumber,
            'supplier_invoice_number' => $supplierInvoiceNumber,
            'vendor_id' => $vendorId,
            'vendor_search' => $vendorSearch,
            'created_by' => $createdBy,
            'payment_type' => $paymentType,
            'payment_status' => $paymentStatus,
            'bill_status' => $billStatus,
            'min_amount' => $minAmount,
            'max_amount' => $maxAmount,
            'min_balance' => $minBalance,
            'max_balance' => $maxBalance,
            'discount_filter' => $discountFilter,
            'purchase_type_filter' => $purchaseTypeFilter,
            'card_filter' => $cardFilter,
            'sort' => $sort,
            'direction' => $direction
        ];

        $dataset = $this->buildBillWiseDataset($companyId, $filterParams, $perPage, $page);

        // Fetch dropdown options for filters
        $vendors = (new Vendor())->all(['status' => 'active'], 'name ASC');
        $users = $db->fetchAll(
            "SELECT u.id, u.full_name 
             FROM `users` u 
             JOIN `company_users` cu ON u.id = cu.user_id 
             WHERE cu.company_id = :comp_id AND cu.status = 'active' 
             ORDER BY u.full_name ASC",
            ['comp_id' => $companyId]
        );

        $this->view('reports.purchases.bill_wise', [
            'pageTitle' => 'Bill Wise Purchase Report',
            'summary' => $dataset['summary'],
            'rows' => $dataset['rows'],
            'totalRecords' => $dataset['totalRecords'],
            'totalPages' => $dataset['totalPages'],
            'currentPage' => $page,
            'perPage' => $perPage,
            'vendors' => $vendors,
            'users' => $users,
            'filters' => $filterParams,
            'gstEnabled' => Session::get('gst_enabled', false)
        ]);
    }

    /**
     * Export Bill Wise Purchase Report to CSV
     */
    public function exportBillWise(): void
    {
        $companyId = Session::getCompanyId();

        $datePreset = trim($this->request->input('date_preset', ''));
        [$fromDate, $toDate] = $this->resolveDatePreset($datePreset, $this->request->input('from_date'), $this->request->input('to_date'));

        $filterParams = [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'date_preset' => $datePreset,
            'search' => trim($this->request->input('search', '')),
            'purchase_number' => trim($this->request->input('purchase_number', '')),
            'supplier_invoice_number' => trim($this->request->input('supplier_invoice_number', '')),
            'vendor_id' => (int)$this->request->input('vendor_id', 0),
            'vendor_search' => trim($this->request->input('vendor_search', '')),
            'created_by' => (int)$this->request->input('created_by', 0),
            'payment_type' => trim($this->request->input('payment_type', 'all')),
            'payment_status' => trim($this->request->input('payment_status', 'all')),
            'bill_status' => trim($this->request->input('bill_status', 'all')),
            'min_amount' => ($this->request->input('min_amount') !== null && $this->request->input('min_amount') !== '') ? (float)$this->request->input('min_amount') : null,
            'max_amount' => ($this->request->input('max_amount') !== null && $this->request->input('max_amount') !== '') ? (float)$this->request->input('max_amount') : null,
            'min_balance' => ($this->request->input('min_balance') !== null && $this->request->input('min_balance') !== '') ? (float)$this->request->input('min_balance') : null,
            'max_balance' => ($this->request->input('max_balance') !== null && $this->request->input('max_balance') !== '') ? (float)$this->request->input('max_balance') : null,
            'discount_filter' => trim($this->request->input('discount_filter', 'all')),
            'purchase_type_filter' => trim($this->request->input('purchase_type_filter', 'all')),
            'card_filter' => trim($this->request->input('card_filter', '')),
            'sort' => trim($this->request->input('sort', 'purchase_date')),
            'direction' => strtolower(trim($this->request->input('direction', 'desc'))) === 'asc' ? 'asc' : 'desc'
        ];

        $dataset = $this->buildBillWiseDataset($companyId, $filterParams, null, null);
        $gstEnabled = Session::get('gst_enabled', false);

        $headers = [
            'Sl. No.',
            'Date',
            'Purchase Number',
            'Supplier Invoice No',
            'Vendor Name',
            'Vendor Code',
            'Payment Mode',
            'Subtotal (₹)',
            'Discount (₹)'
        ];
        if ($gstEnabled) {
            $headers[] = 'Taxable Amount (₹)';
            $headers[] = 'Tax Amount (₹)';
        }
        $headers = array_merge($headers, [
            'Round Off (₹)',
            'Purchase Total (₹)',
            'Paid Amount (₹)',
            'Balance Due (₹)',
            'Status',
            'Created By'
        ]);

        $csvRows = [];
        $totSubtotal = 0.00;
        $totDiscount = 0.00;
        $totTaxable = 0.00;
        $totTax = 0.00;
        $totTotal = 0.00;
        $totPaid = 0.00;
        $totBalance = 0.00;

        foreach ($dataset['rows'] as $idx => $r) {
            $totSubtotal += (float)$r['gross_amount'];
            $totDiscount += (float)$r['discount_amount'];
            $totTaxable += (float)$r['taxable_amount'];
            $totTax += (float)$r['total_tax_amount'];
            $totTotal += (float)$r['grand_total'];
            $totPaid += (float)$r['paid_amount'];
            $totBalance += (float)$r['balance_amount'];

            $statusLabel = 'Unpaid';
            if ($r['status'] === 'cancelled') {
                $statusLabel = 'Cancelled';
            } elseif ((float)$r['return_amount'] >= (float)$r['grand_total'] && (float)$r['grand_total'] > 0) {
                $statusLabel = 'Returned';
            } elseif ($r['payment_status'] === 'paid') {
                $statusLabel = 'Paid';
            } elseif ($r['payment_status'] === 'partial') {
                $statusLabel = 'Partially Paid';
            }

            $rowItem = [
                $idx + 1,
                date('d-m-Y', strtotime($r['purchase_date'])),
                $r['purchase_number'],
                $r['supplier_invoice_number'] ?: '-',
                $r['vendor_name'],
                $r['vendor_code'] ?: '-',
                strtoupper($r['payment_mode']),
                number_format((float)$r['gross_amount'], 2, '.', ''),
                number_format((float)$r['discount_amount'], 2, '.', '')
            ];
            if ($gstEnabled) {
                $rowItem[] = number_format((float)$r['taxable_amount'], 2, '.', '');
                $rowItem[] = number_format((float)$r['total_tax_amount'], 2, '.', '');
            }
            $rowItem = array_merge($rowItem, [
                number_format((float)$r['round_off'], 2, '.', ''),
                number_format((float)$r['grand_total'], 2, '.', ''),
                number_format((float)$r['paid_amount'], 2, '.', ''),
                number_format((float)$r['balance_amount'], 2, '.', ''),
                $statusLabel,
                $r['created_by_name'] ?: 'Admin'
            ]);
            $csvRows[] = $rowItem;
        }

        $summaryRow = [
            '', 'TOTAL', '', '', '', '', '',
            number_format($totSubtotal, 2, '.', ''),
            number_format($totDiscount, 2, '.', '')
        ];
        if ($gstEnabled) {
            $summaryRow[] = number_format($totTaxable, 2, '.', '');
            $summaryRow[] = number_format($totTax, 2, '.', '');
        }
        $summaryRow = array_merge($summaryRow, [
            '',
            number_format($totTotal, 2, '.', ''),
            number_format($totPaid, 2, '.', ''),
            number_format($totBalance, 2, '.', ''),
            '', ''
        ]);

        ExportEngine::exportCsv('bill_wise_purchase_report_' . date('Ymd_His'), $headers, $csvRows, $summaryRow);
    }

    /**
     * Payment / Voucher History for a Purchase Bill
     */
    public function paymentHistory(int $id): void
    {
        $companyId = Session::getCompanyId();
        SettlementEngine::syncCompanyIfNeeded((int)$companyId);
        $db = Database::getInstance();

        $purchase = $db->fetchOne(
            "SELECT p.*, v.vendor_code 
             FROM `purchases` p 
             LEFT JOIN `vendors` v ON p.vendor_id = v.id 
             WHERE p.id = :id AND p.company_id = :comp_id",
            ['id' => $id, 'comp_id' => $companyId]
        );

        if (!$purchase) {
            $this->jsonError('Purchase bill not found or unauthorized access.', [], 404);
            return;
        }

        $payments = [];
        // 1. Initial Purchase Payment (uses initial_paid_amount so allocated Payment Vouchers are never double-counted)
        $initPaid = array_key_exists('initial_paid_amount', $purchase) && $purchase['initial_paid_amount'] !== null
            ? (float)$purchase['initial_paid_amount']
            : (float)$purchase['paid_amount'];
        if ($initPaid > 0) {
            $payments[] = [
                'type' => 'purchase_payment',
                'date' => $purchase['purchase_date'],
                'receipt_number' => 'INIT-PMT-' . $purchase['purchase_number'],
                'receipt_id' => null,
                'vendor_name' => $purchase['vendor_name'],
                'payment_mode' => strtoupper($purchase['payment_mode']),
                'account_name' => ($purchase['payment_mode'] === 'cash') ? 'Cash in Hand' : 'Bank Account',
                'amount' => $initPaid,
                'reference_no' => $purchase['reference_no'] ?: 'Recorded at purchase entry',
                'status' => 'active'
            ];
        }

        // 2. Allocated Vouchers from payments & payment_allocations
        $paymentAllocations = $db->fetchAll(
            "SELECT 
                pa.allocated_amount,
                pm.id as payment_id,
                pm.payment_number,
                pm.payment_date,
                pm.payment_mode,
                pm.cheque_no,
                pm.utr_no,
                pm.notes,
                pm.status,
                v.name as vendor_name
             FROM `payment_allocations` pa
             JOIN `payments` pm ON pa.payment_id = pm.id
             JOIN `vendors` v ON pm.vendor_id = v.id
             WHERE pa.purchase_id = :pur_id AND pa.company_id = :comp_id AND pm.status = 'active'
             ORDER BY pm.payment_date ASC, pm.id ASC",
            ['pur_id' => $id, 'comp_id' => $companyId]
        );

        foreach ($paymentAllocations as $alloc) {
            $payments[] = [
                'type' => 'voucher_payment',
                'date' => $alloc['payment_date'],
                'receipt_number' => $alloc['payment_number'],
                'receipt_id' => $alloc['payment_id'],
                'vendor_name' => $alloc['vendor_name'],
                'payment_mode' => strtoupper($alloc['payment_mode']),
                'account_name' => ($alloc['payment_mode'] === 'cash') ? 'Cash in Hand' : 'Bank Account',
                'amount' => (float)$alloc['allocated_amount'],
                'reference_no' => $alloc['utr_no'] ?: ($alloc['cheque_no'] ?: 'Payment Voucher'),
                'status' => $alloc['status']
            ];
        }

        // 3. Associated Purchase Returns (Debit Notes)
        $returns = $db->fetchAll(
            "SELECT 
                pr.id,
                pr.return_number,
                pr.return_date,
                pr.grand_total,
                pr.reason,
                pr.status
             FROM `purchase_returns` pr 
             WHERE pr.original_purchase_id = :pur_id AND pr.company_id = :comp_id AND pr.status = 'active'
             ORDER BY pr.return_date ASC",
            ['pur_id' => $id, 'comp_id' => $companyId]
        );

        $this->jsonSuccess('Payment and return history loaded.', [
            'purchase' => [
                'id' => $purchase['id'],
                'purchase_number' => $purchase['purchase_number'],
                'supplier_invoice_number' => $purchase['supplier_invoice_number'],
                'purchase_date' => date('d-m-Y', strtotime($purchase['purchase_date'])),
                'vendor_name' => $purchase['vendor_name'],
                'grand_total' => (float)$purchase['grand_total'],
                'paid_amount' => (float)$purchase['paid_amount'],
                'balance_amount' => (float)$purchase['balance_amount'],
                'payment_status' => $purchase['payment_status'],
                'status' => $purchase['status']
            ],
            'payments' => $payments,
            'returns' => $returns
        ]);
    }

    /**
     * Build Bill Wise Purchase dataset
     */
    private function buildBillWiseDataset(int $companyId, array $f, ?int $limit = 25, ?int $page = 1): array
    {
        $db = Database::getInstance();
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $params = ['comp_id' => $companyId, 'comp_id_ret' => $companyId];

        $where = "p.company_id = :comp_id";
        if ($fyId > 0 && !in_array($f['date_preset'] ?? '', ['all_time', 'prev_fy'], true)) {
            $where .= " AND p.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($f['from_date'])) {
            $where .= " AND p.purchase_date >= :from_date";
            $params['from_date'] = $f['from_date'];
        }
        if (!empty($f['to_date'])) {
            $where .= " AND p.purchase_date <= :to_date";
            $params['to_date'] = $f['to_date'];
        }

        if (!empty($f['purchase_number'])) {
            $where .= " AND p.purchase_number LIKE :pur_num";
            $params['pur_num'] = "%{$f['purchase_number']}%";
        }

        if (!empty($f['supplier_invoice_number'])) {
            $where .= " AND p.supplier_invoice_number LIKE :sup_inv";
            $params['sup_inv'] = "%{$f['supplier_invoice_number']}%";
        }

        if (!empty($f['vendor_id'])) {
            $where .= " AND p.vendor_id = :ven_id";
            $params['ven_id'] = $f['vendor_id'];
        }

        if (!empty($f['vendor_search'])) {
            $where .= " AND (p.vendor_name LIKE :ven_s1 OR v.vendor_code LIKE :ven_s2 OR v.mobile LIKE :ven_s3)";
            $params['ven_s1'] = "%{$f['vendor_search']}%";
            $params['ven_s2'] = "%{$f['vendor_search']}%";
            $params['ven_s3'] = "%{$f['vendor_search']}%";
        }

        if (!empty($f['search'])) {
            $where .= " AND (p.purchase_number LIKE :g_s1 OR p.supplier_invoice_number LIKE :g_s2 OR p.vendor_name LIKE :g_s3 OR v.vendor_code LIKE :g_s4)";
            $params['g_s1'] = "%{$f['search']}%";
            $params['g_s2'] = "%{$f['search']}%";
            $params['g_s3'] = "%{$f['search']}%";
            $params['g_s4'] = "%{$f['search']}%";
        }

        if (!empty($f['created_by'])) {
            $where .= " AND p.created_by = :created_by";
            $params['created_by'] = $f['created_by'];
        }

        if (!empty($f['payment_type']) && $f['payment_type'] !== 'all') {
            $where .= " AND p.payment_mode = :pmode";
            $params['pmode'] = $f['payment_type'];
        }

        if (!empty($f['payment_status']) && $f['payment_status'] !== 'all') {
            $where .= " AND p.payment_status = :pstatus";
            $params['pstatus'] = $f['payment_status'];
        }

        if (!empty($f['bill_status']) && $f['bill_status'] !== 'all') {
            if ($f['bill_status'] === 'active') {
                $where .= " AND p.status = 'active'";
            } elseif ($f['bill_status'] === 'cancelled') {
                $where .= " AND p.status = 'cancelled'";
            } elseif ($f['bill_status'] === 'returned') {
                $where .= " AND p.status = 'active' AND EXISTS (SELECT 1 FROM `purchase_returns` pr_c WHERE pr_c.original_purchase_id = p.id AND pr_c.company_id = :comp_id_ret_f AND pr_c.status = 'active')";
                $params['comp_id_ret_f'] = $companyId;
            }
        }

        if (($f['min_amount'] ?? null) !== null) {
            $where .= " AND p.grand_total >= :min_amt";
            $params['min_amt'] = $f['min_amount'];
        }
        if (($f['max_amount'] ?? null) !== null) {
            $where .= " AND p.grand_total <= :max_amt";
            $params['max_amt'] = $f['max_amount'];
        }

        if (($f['min_balance'] ?? null) !== null) {
            $where .= " AND p.balance_amount >= :min_bal";
            $params['min_bal'] = $f['min_balance'];
        }
        if (($f['max_balance'] ?? null) !== null) {
            $where .= " AND p.balance_amount <= :max_bal";
            $params['max_bal'] = $f['max_balance'];
        }

        $discFilter = $f['discount_filter'] ?? 'all';
        if ($discFilter === 'has_discount') {
            $where .= " AND p.discount_amount > 0";
        } elseif ($discFilter === 'no_discount') {
            $where .= " AND p.discount_amount = 0";
        }

        $purchaseType = $f['purchase_type_filter'] ?? 'all';
        if ($purchaseType === 'cash_purchases') {
            $where .= " AND p.payment_mode IN ('cash', 'upi', 'bank')";
        } elseif ($purchaseType === 'credit_purchases') {
            $where .= " AND p.payment_mode = 'credit'";
        }

        // Summary Card Shortcuts
        $cardF = $f['card_filter'] ?? '';
        if ($cardF === 'outstanding') {
            $where .= " AND p.balance_amount > 0 AND p.status = 'active'";
        } elseif ($cardF === 'unpaid') {
            $where .= " AND p.payment_status = 'unpaid' AND p.status = 'active'";
        } elseif ($cardF === 'paid') {
            $where .= " AND p.payment_status = 'paid' AND p.status = 'active'";
        } elseif ($cardF === 'returned') {
            $where .= " AND p.status = 'active' AND EXISTS (SELECT 1 FROM `purchase_returns` pr_k WHERE pr_k.original_purchase_id = p.id AND pr_k.company_id = :comp_id_ret_k AND pr_k.status = 'active')";
            $params['comp_id_ret_k'] = $companyId;
        }

        // Base projection SQL
        $baseSql = "
            SELECT 
                p.id,
                p.purchase_number,
                p.supplier_invoice_number,
                p.purchase_date,
                p.due_date,
                p.vendor_id,
                p.vendor_name,
                p.vendor_gstin,
                p.payment_mode,
                p.reference_no,
                p.gross_amount,
                p.discount_amount,
                p.taxable_amount,
                p.cgst_amount,
                p.sgst_amount,
                p.igst_amount,
                p.total_tax_amount,
                p.round_off,
                p.grand_total,
                p.paid_amount,
                p.balance_amount,
                p.payment_status,
                p.status,
                p.created_by,
                p.created_at,
                v.vendor_code,
                v.mobile as vendor_mobile,
                u.full_name as created_by_name,
                COALESCE((
                    SELECT SUM(pr.grand_total) 
                    FROM `purchase_returns` pr 
                    WHERE pr.original_purchase_id = p.id AND pr.company_id = :comp_id_ret AND pr.status = 'active'
                ), 0) as return_amount
            FROM `purchases` p
            LEFT JOIN `vendors` v ON p.vendor_id = v.id
            LEFT JOIN `users` u ON p.created_by = u.id
            WHERE {$where}
        ";

        // Summary Aggregations
        $summarySql = "
            SELECT 
                COUNT(*) as total_bills,
                COALESCE(SUM(CASE WHEN status = 'active' THEN grand_total ELSE 0 END), 0) as total_purchases,
                COALESCE(SUM(CASE WHEN status = 'active' THEN discount_amount ELSE 0 END), 0) as total_discount,
                COALESCE(SUM(CASE WHEN status = 'active' THEN total_tax_amount ELSE 0 END), 0) as total_tax,
                COALESCE(SUM(CASE WHEN status = 'active' THEN paid_amount ELSE 0 END), 0) as total_paid,
                COALESCE(SUM(CASE WHEN status = 'active' THEN balance_amount ELSE 0 END), 0) as total_outstanding,
                COALESCE(SUM(CASE WHEN status = 'active' THEN return_amount ELSE 0 END), 0) as total_returns,
                COALESCE(SUM(CASE WHEN status = 'active' THEN (grand_total - return_amount) ELSE 0 END), 0) as net_purchases
            FROM ({$baseSql}) as bill_data
        ";

        $summary = $db->fetchOne($summarySql, $params) ?: [
            'total_bills' => 0,
            'total_purchases' => 0,
            'total_discount' => 0,
            'total_tax' => 0,
            'total_paid' => 0,
            'total_outstanding' => 0,
            'total_returns' => 0,
            'net_purchases' => 0
        ];

        $totalRecords = (int)$summary['total_bills'];

        // Sort configuration
        $sortMap = [
            'purchase_date' => 'bill_data.purchase_date',
            'purchase_number' => 'bill_data.purchase_number',
            'supplier_invoice_number' => 'bill_data.supplier_invoice_number',
            'vendor_name' => 'bill_data.vendor_name',
            'payment_mode' => 'bill_data.payment_mode',
            'gross_amount' => 'bill_data.gross_amount',
            'discount_amount' => 'bill_data.discount_amount',
            'taxable_amount' => 'bill_data.taxable_amount',
            'total_tax_amount' => 'bill_data.total_tax_amount',
            'grand_total' => 'bill_data.grand_total',
            'paid_amount' => 'bill_data.paid_amount',
            'balance_amount' => 'bill_data.balance_amount',
            'payment_status' => 'bill_data.payment_status'
        ];

        $sortColumn = $sortMap[$f['sort']] ?? 'bill_data.purchase_date';
        $sortDir = ($f['direction'] === 'asc') ? 'ASC' : 'DESC';

        $dataSql = "SELECT * FROM ({$baseSql}) as bill_data ORDER BY {$sortColumn} {$sortDir}, bill_data.id DESC";

        if ($limit !== null) {
            $offset = ($page - 1) * $limit;
            $dataSql .= " LIMIT {$limit} OFFSET {$offset}";
        }

        $rows = $db->fetchAll($dataSql, $params);
        $totalPages = $limit ? (int)ceil($totalRecords / $limit) : 1;

        return [
            'summary' => $summary,
            'rows' => $rows,
            'totalRecords' => $totalRecords,
            'totalPages' => max(1, $totalPages)
        ];
    }

    // =========================================================================
    // 2. ITEM WISE PURCHASE REPORT
    // =========================================================================

    /**
     * Display Item Wise Purchase Report
     */
    public function itemWise(): void
    {
        $companyId = Session::getCompanyId();

        $datePreset = trim($this->request->input('date_preset', ''));
        [$fromDate, $toDate] = $this->resolveDatePreset($datePreset, $this->request->input('from_date'), $this->request->input('to_date'));

        $search = trim($this->request->input('search', ''));
        $groupId = (int)$this->request->input('group_id', 0);
        $vendorId = (int)$this->request->input('vendor_id', 0);
        $returnCondition = trim($this->request->input('return_condition', 'all'));

        $minQty = ($this->request->input('min_qty') !== null && $this->request->input('min_qty') !== '') ? (float)$this->request->input('min_qty') : null;
        $maxQty = ($this->request->input('max_qty') !== null && $this->request->input('max_qty') !== '') ? (float)$this->request->input('max_qty') : null;
        $minAmount = ($this->request->input('min_amount') !== null && $this->request->input('min_amount') !== '') ? (float)$this->request->input('min_amount') : null;
        $maxAmount = ($this->request->input('max_amount') !== null && $this->request->input('max_amount') !== '') ? (float)$this->request->input('max_amount') : null;

        $sort = trim($this->request->input('sort', 'gross_purchases'));
        $direction = strtolower(trim($this->request->input('direction', 'desc'))) === 'asc' ? 'asc' : 'desc';

        $perPage = (int)$this->request->input('per_page', 25);
        if (!in_array($perPage, [25, 50, 100], true)) {
            $perPage = 25;
        }
        $page = max(1, (int)$this->request->input('page', 1));

        $filterParams = [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'date_preset' => $datePreset,
            'search' => $search,
            'group_id' => $groupId,
            'vendor_id' => $vendorId,
            'return_condition' => $returnCondition,
            'min_qty' => $minQty,
            'max_qty' => $maxQty,
            'min_amount' => $minAmount,
            'max_amount' => $maxAmount,
            'sort' => $sort,
            'direction' => $direction
        ];

        $dataset = $this->buildItemWiseDataset($companyId, $filterParams, $perPage, $page);

        $groups = (new ItemGroup())->all([], 'name ASC');
        $vendors = (new Vendor())->all(['status' => 'active'], 'name ASC');

        $this->view('reports.purchases.item_wise', [
            'pageTitle' => 'Item Wise Purchase Report',
            'summary' => $dataset['summary'],
            'rows' => $dataset['rows'],
            'totalRecords' => $dataset['totalRecords'],
            'totalPages' => $dataset['totalPages'],
            'currentPage' => $page,
            'perPage' => $perPage,
            'groups' => $groups,
            'vendors' => $vendors,
            'filters' => $filterParams,
            'gstEnabled' => Session::get('gst_enabled', false)
        ]);
    }

    /**
     * Export Item Wise Purchase Report to CSV
     */
    public function exportItemWise(): void
    {
        $companyId = Session::getCompanyId();

        $datePreset = trim($this->request->input('date_preset', ''));
        [$fromDate, $toDate] = $this->resolveDatePreset($datePreset, $this->request->input('from_date'), $this->request->input('to_date'));

        $filterParams = [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'date_preset' => $datePreset,
            'search' => trim($this->request->input('search', '')),
            'group_id' => (int)$this->request->input('group_id', 0),
            'vendor_id' => (int)$this->request->input('vendor_id', 0),
            'return_condition' => trim($this->request->input('return_condition', 'all')),
            'min_qty' => ($this->request->input('min_qty') !== null && $this->request->input('min_qty') !== '') ? (float)$this->request->input('min_qty') : null,
            'max_qty' => ($this->request->input('max_qty') !== null && $this->request->input('max_qty') !== '') ? (float)$this->request->input('max_qty') : null,
            'min_amount' => ($this->request->input('min_amount') !== null && $this->request->input('min_amount') !== '') ? (float)$this->request->input('min_amount') : null,
            'max_amount' => ($this->request->input('max_amount') !== null && $this->request->input('max_amount') !== '') ? (float)$this->request->input('max_amount') : null,
            'sort' => trim($this->request->input('sort', 'gross_purchases')),
            'direction' => strtolower(trim($this->request->input('direction', 'desc'))) === 'asc' ? 'asc' : 'desc'
        ];

        $dataset = $this->buildItemWiseDataset($companyId, $filterParams, null, null);
        $gstEnabled = Session::get('gst_enabled', false);

        $headers = [
            'Sl. No.',
            'Item Name',
            'Barcode',
            'Item Group',
            'Unit',
            'Total Quantity Purchased',
            'Returned Quantity',
            'Net Quantity Purchased',
            'Total Purchase Amount (₹)',
            'Discount (₹)'
        ];
        if ($gstEnabled) {
            $headers[] = 'Taxable Amount (₹)';
            $headers[] = 'Tax Amount (₹)';
        }
        $headers[] = 'Net Purchase Amount (₹)';

        $csvRows = [];
        $totPurchasedQty = 0.000;
        $totRetQty = 0.000;
        $totNetQty = 0.000;
        $totGrossPurchases = 0.00;
        $totDiscount = 0.00;
        $totTaxable = 0.00;
        $totTax = 0.00;
        $totNetPurchases = 0.00;

        foreach ($dataset['rows'] as $idx => $r) {
            $totPurchasedQty += (float)$r['purchased_qty'];
            $totRetQty += (float)$r['returned_qty'];
            $totNetQty += (float)$r['net_qty'];
            $totGrossPurchases += (float)$r['gross_purchases'];
            $totDiscount += (float)$r['discount_amount'];
            $totTaxable += (float)$r['taxable_amount'];
            $totTax += (float)$r['tax_amount'];
            $totNetPurchases += (float)$r['net_purchases'];

            $rowItem = [
                $idx + 1,
                $r['item_name'],
                $r['barcode'] ?: '-',
                $r['group_name'] ?: 'General',
                $r['unit_name'] ?: 'PCS',
                number_format((float)$r['purchased_qty'], 3, '.', ''),
                number_format((float)$r['returned_qty'], 3, '.', ''),
                number_format((float)$r['net_qty'], 3, '.', ''),
                number_format((float)$r['gross_purchases'], 2, '.', ''),
                number_format((float)$r['discount_amount'], 2, '.', '')
            ];
            if ($gstEnabled) {
                $rowItem[] = number_format((float)$r['taxable_amount'], 2, '.', '');
                $rowItem[] = number_format((float)$r['tax_amount'], 2, '.', '');
            }
            $rowItem[] = number_format((float)$r['net_purchases'], 2, '.', '');
            $csvRows[] = $rowItem;
        }

        $summaryRow = [
            '', 'TOTAL', '', '', '',
            number_format($totPurchasedQty, 3, '.', ''),
            number_format($totRetQty, 3, '.', ''),
            number_format($totNetQty, 3, '.', ''),
            number_format($totGrossPurchases, 2, '.', ''),
            number_format($totDiscount, 2, '.', '')
        ];
        if ($gstEnabled) {
            $summaryRow[] = number_format($totTaxable, 2, '.', '');
            $summaryRow[] = number_format($totTax, 2, '.', '');
        }
        $summaryRow[] = number_format($totNetPurchases, 2, '.', '');

        ExportEngine::exportCsv('item_wise_purchase_report_' . date('Ymd_His'), $headers, $csvRows, $summaryRow);
    }

    /**
     * Build Item Wise Purchase Dataset
     */
    private function buildItemWiseDataset(int $companyId, array $f, ?int $limit = 25, ?int $page = 1): array
    {
        $db = Database::getInstance();
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $params = ['comp_id' => $companyId];

        $innerWhere = "p.company_id = :comp_id AND p.status = 'active'";
        if ($fyId > 0 && !in_array($f['date_preset'] ?? '', ['all_time', 'prev_fy'], true)) {
            $innerWhere .= " AND p.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($f['from_date'])) {
            $innerWhere .= " AND p.purchase_date >= :from_date";
            $params['from_date'] = $f['from_date'];
        }
        if (!empty($f['to_date'])) {
            $innerWhere .= " AND p.purchase_date <= :to_date";
            $params['to_date'] = $f['to_date'];
        }

        if (!empty($f['vendor_id'])) {
            $innerWhere .= " AND p.vendor_id = :ven_id";
            $params['ven_id'] = $f['vendor_id'];
        }

        if (!empty($f['group_id'])) {
            $innerWhere .= " AND i.group_id = :group_id";
            $params['group_id'] = $f['group_id'];
        }

        if (!empty($f['search'])) {
            $innerWhere .= " AND (pi.item_name LIKE :s_name OR i.code LIKE :s_code OR i.barcode LIKE :s_bar)";
            $params['s_name'] = "%{$f['search']}%";
            $params['s_code'] = "%{$f['search']}%";
            $params['s_bar'] = "%{$f['search']}%";
        }

        // Subquery for item-wise purchase returns in matching company and date period
        $retWhereQty = "pri.item_id = pi.item_id AND pri.company_id = :comp_id_pr_q AND pr.status = 'active'";
        $params['comp_id_pr_q'] = $companyId;
        $retWhereAmt = "pri2.item_id = pi.item_id AND pri2.company_id = :comp_id_pr_a AND pr2.status = 'active'";
        $params['comp_id_pr_a'] = $companyId;

        if (!empty($f['from_date'])) {
            $retWhereQty .= " AND pr.return_date >= :from_date_rq";
            $params['from_date_rq'] = $f['from_date'];
            $retWhereAmt .= " AND pr2.return_date >= :from_date_ra";
            $params['from_date_ra'] = $f['from_date'];
        }
        if (!empty($f['to_date'])) {
            $retWhereQty .= " AND pr.return_date <= :to_date_rq";
            $params['to_date_rq'] = $f['to_date'];
            $retWhereAmt .= " AND pr2.return_date <= :to_date_ra";
            $params['to_date_ra'] = $f['to_date'];
        }

        $baseAggregation = "
            SELECT 
                pi.item_id,
                pi.item_name,
                COALESCE(i.code, '') as item_code,
                COALESCE(i.barcode, '') as barcode,
                COALESCE(ig.name, 'General') as group_name,
                COALESCE(u.short_name, pi.unit_name, 'PCS') as unit_name,
                SUM(pi.quantity) as purchased_qty,
                SUM(pi.quantity * pi.rate) as gross_purchases,
                SUM(pi.discount_amount) as discount_amount,
                SUM(pi.taxable_amount) as taxable_amount,
                SUM(pi.cgst_amount + pi.sgst_amount + pi.igst_amount) as tax_amount,
                SUM(pi.total_amount) as total_purchase_amount,
                COALESCE((
                    SELECT SUM(pri.quantity) 
                    FROM `purchase_return_items` pri 
                    JOIN `purchase_returns` pr ON pri.purchase_return_id = pr.id 
                    WHERE {$retWhereQty}
                ), 0) as returned_qty,
                COALESCE((
                    SELECT SUM(pri2.taxable_amount) 
                    FROM `purchase_return_items` pri2 
                    JOIN `purchase_returns` pr2 ON pri2.purchase_return_id = pr2.id 
                    WHERE {$retWhereAmt}
                ), 0) as returned_amount
            FROM `purchase_items` pi
            JOIN `purchases` p ON pi.purchase_id = p.id
            JOIN `items` i ON pi.item_id = i.id
            LEFT JOIN `item_groups` ig ON i.group_id = ig.id
            LEFT JOIN `units` u ON i.unit_id = u.id
            WHERE {$innerWhere}
            GROUP BY pi.item_id, pi.item_name, i.code, i.barcode, ig.name, u.short_name, pi.unit_name
        ";

        $outerSubquery = "
            SELECT 
                item_data.*,
                (item_data.purchased_qty - item_data.returned_qty) as net_qty,
                (item_data.taxable_amount - item_data.returned_amount) as net_purchases
            FROM ({$baseAggregation}) as item_data
        ";

        $outerWhereConditions = [];
        $retCond = $f['return_condition'] ?? 'all';
        if ($retCond === 'returned_items') {
            $outerWhereConditions[] = "calc_data.returned_qty > 0";
        } elseif ($retCond === 'no_returns') {
            $outerWhereConditions[] = "calc_data.returned_qty = 0";
        }

        if (($f['min_qty'] ?? null) !== null) {
            $outerWhereConditions[] = "calc_data.net_qty >= :min_qty";
            $params['min_qty'] = $f['min_qty'];
        }
        if (($f['max_qty'] ?? null) !== null) {
            $outerWhereConditions[] = "calc_data.net_qty <= :max_qty";
            $params['max_qty'] = $f['max_qty'];
        }

        if (($f['min_amount'] ?? null) !== null) {
            $outerWhereConditions[] = "calc_data.net_purchases >= :min_amt";
            $params['min_amt'] = $f['min_amount'];
        }
        if (($f['max_amount'] ?? null) !== null) {
            $outerWhereConditions[] = "calc_data.net_purchases <= :max_amt";
            $params['max_amt'] = $f['max_amount'];
        }

        $outerWhere = !empty($outerWhereConditions) ? " WHERE " . implode(" AND ", $outerWhereConditions) : "";

        // Summary Aggregations
        $summarySql = "
            SELECT 
                COUNT(*) as total_items,
                COALESCE(SUM(purchased_qty), 0) as total_purchased_qty,
                COALESCE(SUM(returned_qty), 0) as total_returned_qty,
                COALESCE(SUM(net_qty), 0) as net_purchased_qty,
                COALESCE(SUM(gross_purchases), 0) as total_purchase_amount,
                COALESCE(SUM(discount_amount), 0) as total_discount,
                COALESCE(SUM(tax_amount), 0) as total_tax,
                COALESCE(SUM(net_purchases), 0) as net_purchases
            FROM ({$outerSubquery}) as calc_data
            {$outerWhere}
        ";

        $summary = $db->fetchOne($summarySql, $params) ?: [
            'total_items' => 0,
            'total_purchased_qty' => 0,
            'total_returned_qty' => 0,
            'net_purchased_qty' => 0,
            'total_purchase_amount' => 0,
            'total_discount' => 0,
            'total_tax' => 0,
            'net_purchases' => 0
        ];

        $totalRecords = (int)$summary['total_items'];

        $sortMap = [
            'item_name' => 'calc_data.item_name',
            'group_name' => 'calc_data.group_name',
            'purchased_qty' => 'calc_data.purchased_qty',
            'returned_qty' => 'calc_data.returned_qty',
            'net_qty' => 'calc_data.net_qty',
            'gross_purchases' => 'calc_data.gross_purchases',
            'discount_amount' => 'calc_data.discount_amount',
            'taxable_amount' => 'calc_data.taxable_amount',
            'tax_amount' => 'calc_data.tax_amount',
            'net_purchases' => 'calc_data.net_purchases'
        ];

        $sortColumn = $sortMap[$f['sort']] ?? 'calc_data.gross_purchases';
        $sortDir = ($f['direction'] === 'asc') ? 'ASC' : 'DESC';

        $dataSql = "
            SELECT * 
            FROM ({$outerSubquery}) as calc_data
            {$outerWhere}
            ORDER BY {$sortColumn} {$sortDir}, calc_data.item_id ASC
        ";

        if ($limit !== null) {
            $offset = ($page - 1) * $limit;
            $dataSql .= " LIMIT {$limit} OFFSET {$offset}";
        }

        $rows = $db->fetchAll($dataSql, $params);
        $totalPages = $limit ? (int)ceil($totalRecords / $limit) : 1;

        return [
            'summary' => $summary,
            'rows' => $rows,
            'totalRecords' => $totalRecords,
            'totalPages' => max(1, $totalPages)
        ];
    }

    // =========================================================================
    // 3. ITEM PURCHASE HISTORY (CHRONOLOGICAL TRANSACTION LEDGER)
    // =========================================================================

    /**
     * Item Purchase History
     */
    public function itemPurchaseHistory(int $id): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $item = $db->fetchOne(
            "SELECT i.*, COALESCE(ig.name, 'General') as group_name, COALESCE(u.short_name, 'PCS') as unit_name 
             FROM `items` i 
             LEFT JOIN `item_groups` ig ON i.group_id = ig.id 
             LEFT JOIN `units` u ON i.unit_id = u.id 
             WHERE i.id = :id AND i.company_id = :comp_id",
            ['id' => $id, 'comp_id' => $companyId]
        );

        if (!$item) {
            $this->flash('danger', 'Item not found.');
            $this->redirect('/reports/purchases/item-wise');
            return;
        }

        $fromDate = parseDateToDb($this->request->input('from_date')) ?: '';
        $toDate = parseDateToDb($this->request->input('to_date')) ?: '';
        $vendorId = (int)$this->request->input('vendor_id', 0);
        $purchaseNumber = trim($this->request->input('purchase_number', ''));

        $sql = "
            SELECT 
                pi.id as line_id,
                pi.quantity,
                pi.rate,
                pi.discount_amount,
                pi.taxable_amount,
                (pi.cgst_amount + pi.sgst_amount + pi.igst_amount) as tax_amount,
                pi.total_amount,
                p.id as purchase_id,
                p.purchase_number,
                p.supplier_invoice_number,
                p.purchase_date,
                p.vendor_name,
                p.status as bill_status,
                p.payment_status
            FROM `purchase_items` pi
            JOIN `purchases` p ON pi.purchase_id = p.id
            WHERE pi.item_id = :item_id AND p.company_id = :comp_id
        ";

        $params = ['item_id' => $id, 'comp_id' => $companyId];

        if (!empty($fromDate)) {
            $sql .= " AND p.purchase_date >= :from_date";
            $params['from_date'] = $fromDate;
        }
        if (!empty($toDate)) {
            $sql .= " AND p.purchase_date <= :to_date";
            $params['to_date'] = $toDate;
        }
        if ($vendorId > 0) {
            $sql .= " AND p.vendor_id = :ven_id";
            $params['ven_id'] = $vendorId;
        }
        if (!empty($purchaseNumber)) {
            $sql .= " AND (p.purchase_number LIKE :pur_num OR p.supplier_invoice_number LIKE :pur_num2)";
            $params['pur_num'] = "%{$purchaseNumber}%";
            $params['pur_num2'] = "%{$purchaseNumber}%";
        }

        $sql .= " ORDER BY p.purchase_date DESC, p.id DESC";
        $transactions = $db->fetchAll($sql, $params);

        $vendors = (new Vendor())->all(['status' => 'active'], 'name ASC');
        $returnQuery = trim($this->request->input('return_query', ''));
        $lineIds = array_map(static fn($r) => (int)($r['line_id'] ?? 0), $transactions);
        $unitPicStats = BarcodePictureService::getStatsByPurchaseItemIds((int)$companyId, $lineIds);
        $itemPictureEnabled = GlobalSettingsService::isItemPictureAgainstBarcodeEnabled((int)$companyId);

        $this->view('reports.purchases.item_history', [
            'pageTitle' => 'Purchase History: ' . $item['name'],
            'item' => $item,
            'transactions' => $transactions,
            'unitPicStats' => $unitPicStats,
            'itemPictureEnabled' => $itemPictureEnabled,
            'vendors' => $vendors,
            'returnQueryString' => $returnQuery,
            'gstEnabled' => Session::get('gst_enabled', false),
            'filters' => [
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'vendor_id' => $vendorId,
                'purchase_number' => $purchaseNumber
            ]
        ]);
    }

    /**
     * Purchase Item-wise Report -> Purchase Bill Drill-Down:
     * Displays individual purchased physical units / barcodes belonging to an item inside a Purchase Bill
     * with a "View Picture" hyperlink for each barcode that has a captured photograph.
     */
    public function itemBillUnits(int $purchaseId, int $itemId): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $db = Database::getInstance();

        $purchase = $db->fetchOne(
            "SELECT p.*, v.vendor_code, v.mobile AS vendor_mobile
             FROM `purchases` p
             LEFT JOIN `vendors` v ON v.id = p.vendor_id
             WHERE p.id = :pid AND p.company_id = :cid
             LIMIT 1",
            ['pid' => $purchaseId, 'cid' => $companyId]
        );
        if (!$purchase) {
            $this->flash('danger', 'Purchase bill not found.');
            $this->redirect('/reports/purchases/item-wise');
            return;
        }

        $item = $db->fetchOne(
            "SELECT i.*, COALESCE(ig.name, 'General') AS group_name, COALESCE(u.short_name, 'PCS') AS unit_name
             FROM `items` i
             LEFT JOIN `item_groups` ig ON i.group_id = ig.id
             LEFT JOIN `units` u ON i.unit_id = u.id
             WHERE i.id = :iid AND i.company_id = :cid
             LIMIT 1",
            ['iid' => $itemId, 'cid' => $companyId]
        );
        if (!$item) {
            $this->flash('danger', 'Item not found.');
            $this->redirect('/reports/purchases/item-wise');
            return;
        }

        $purchaseLines = $db->fetchAll(
            "SELECT * FROM `purchase_items`
             WHERE `company_id` = :cid AND `purchase_id` = :pid AND `item_id` = :iid
             ORDER BY `id` ASC",
            ['cid' => $companyId, 'pid' => $purchaseId, 'iid' => $itemId]
        );

        $units = BarcodePictureService::getUnitBarcodesWithPictures($companyId, $purchaseId, $itemId);
        $returnQuery = trim((string)$this->request->input('return_query', ''));

        $this->view('reports.purchases.item_bill_units', [
            'pageTitle' => $item['name'] . ' — Bill ' . $purchase['purchase_number'],
            'purchase' => $purchase,
            'item' => $item,
            'purchaseLines' => $purchaseLines,
            'units' => $units,
            'isOfflineEdition' => BarcodePictureService::isOfflineEdition(),
            'returnQueryString' => $returnQuery,
            'gstEnabled' => Session::get('gst_enabled', false),
        ]);
    }

    // =========================================================================
    // HELPER: DATE PRESET RESOLVER
    // =========================================================================

    private function resolveDatePreset(string $preset, ?string $from, ?string $to): array
    {
        $today = date('Y-m-d');
        if (!empty($preset)) {
            switch ($preset) {
                case 'today':
                    return [$today, $today];
                case 'this_week':
                    return [date('Y-m-d', strtotime('monday this week')), date('Y-m-d', strtotime('sunday this week'))];
                case 'this_month':
                    return [date('Y-m-01'), date('Y-m-t')];
                case 'current_fy':
                    $month = (int)date('n');
                    $year = (int)date('Y');
                    $startYear = ($month >= 4) ? $year : ($year - 1);
                    return ["{$startYear}-04-01", ($startYear + 1) . "-03-31"];
            }
        }
        return [
            parseDateToDb($from) ?: '',
            parseDateToDb($to) ?: ''
        ];
    }
}
