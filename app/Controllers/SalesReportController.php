<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Customer;
use App\Models\ItemGroup;
use App\Models\User;
use App\Services\ExportEngine;
use App\Services\StockEngine;
use App\Services\SettlementEngine;

class SalesReportController extends Controller
{
    /**
     * Helper to resolve Date Presets
     */
    private function resolveDatePreset(?string $preset, ?string $rawFrom, ?string $rawTo): array
    {
        $fromDate = '';
        $toDate = '';

        if (!empty($preset)) {
            $m = (int)date('n');
            $y = (int)date('Y');
            switch ($preset) {
                case 'today':
                    $fromDate = date('Y-m-d');
                    $toDate = date('Y-m-d');
                    break;
                case 'yesterday':
                    $fromDate = date('Y-m-d', strtotime('-1 day'));
                    $toDate = date('Y-m-d', strtotime('-1 day'));
                    break;
                case 'this_week':
                    $fromDate = date('Y-m-d', strtotime('monday this week'));
                    $toDate = date('Y-m-d');
                    break;
                case 'prev_week':
                    $fromDate = date('Y-m-d', strtotime('monday last week'));
                    $toDate = date('Y-m-d', strtotime('sunday last week'));
                    break;
                case 'this_month':
                    $fromDate = date('Y-m-01');
                    $toDate = date('Y-m-t');
                    break;
                case 'prev_month':
                    $fromDate = date('Y-m-01', strtotime('first day of last month'));
                    $toDate = date('Y-m-t', strtotime('last day of last month'));
                    break;
                case 'current_fy':
                    $fyStart = ($m >= 4) ? $y : ($y - 1);
                    $fromDate = "{$fyStart}-04-01";
                    $toDate = ($fyStart + 1) . "-03-31";
                    break;
                case 'prev_fy':
                    $prevFyStart = (($m >= 4) ? $y : ($y - 1)) - 1;
                    $fromDate = "{$prevFyStart}-04-01";
                    $toDate = ($prevFyStart + 1) . "-03-31";
                    break;
                case 'all_time':
                    $fromDate = '';
                    $toDate = '';
                    break;
                default:
                    $fromDate = parseDateToDb($rawFrom) ?: '';
                    $toDate = parseDateToDb($rawTo) ?: '';
                    break;
            }
        } else {
            $fromDate = parseDateToDb($rawFrom) ?: '';
            $toDate = parseDateToDb($rawTo) ?: '';
        }

        return [$fromDate, $toDate];
    }

    // =========================================================================
    // 1. BILL WISE SALES REPORT
    // =========================================================================

    /**
     * Display Bill Wise Sales Report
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
        $invoiceNumber = trim($this->request->input('invoice_number', ''));
        $customerId = (int)$this->request->input('customer_id', 0);
        $customerSearch = trim($this->request->input('customer_search', ''));
        $createdBy = (int)$this->request->input('created_by', 0);
        $paymentType = trim($this->request->input('payment_type', 'all'));
        $paymentStatus = trim($this->request->input('payment_status', 'all'));
        $invoiceStatus = trim($this->request->input('invoice_status', 'all'));

        $minAmount = ($this->request->input('min_amount') !== null && $this->request->input('min_amount') !== '') ? (float)$this->request->input('min_amount') : null;
        $maxAmount = ($this->request->input('max_amount') !== null && $this->request->input('max_amount') !== '') ? (float)$this->request->input('max_amount') : null;
        $minBalance = ($this->request->input('min_balance') !== null && $this->request->input('min_balance') !== '') ? (float)$this->request->input('min_balance') : null;
        $maxBalance = ($this->request->input('max_balance') !== null && $this->request->input('max_balance') !== '') ? (float)$this->request->input('max_balance') : null;
        $discountFilter = trim($this->request->input('discount_filter', 'all')); // all, has_discount, no_discount
        $salesTypeFilter = trim($this->request->input('sales_type_filter', 'all')); // all, cash_sales, credit_sales
        $cardFilter = trim($this->request->input('card_filter', '')); // outstanding, unpaid, paid, returned

        $sort = trim($this->request->input('sort', 'invoice_date'));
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
            'invoice_number' => $invoiceNumber,
            'customer_id' => $customerId,
            'customer_search' => $customerSearch,
            'created_by' => $createdBy,
            'payment_type' => $paymentType,
            'payment_status' => $paymentStatus,
            'invoice_status' => $invoiceStatus,
            'min_amount' => $minAmount,
            'max_amount' => $maxAmount,
            'min_balance' => $minBalance,
            'max_balance' => $maxBalance,
            'discount_filter' => $discountFilter,
            'sales_type_filter' => $salesTypeFilter,
            'card_filter' => $cardFilter,
            'sort' => $sort,
            'direction' => $direction
        ];

        $dataset = $this->buildBillWiseDataset($companyId, $filterParams, $perPage, $page);

        // Fetch dropdown options for filters
        $customers = (new Customer())->all(['status' => 'active'], 'name ASC');
        $users = $db->fetchAll(
            "SELECT u.id, u.full_name 
             FROM `users` u 
             JOIN `company_users` cu ON u.id = cu.user_id 
             WHERE cu.company_id = :comp_id AND cu.status = 'active' 
             ORDER BY u.full_name ASC",
            ['comp_id' => $companyId]
        );

        $this->view('reports.sales.bill_wise', [
            'pageTitle' => 'Bill Wise Sales Report',
            'summary' => $dataset['summary'],
            'rows' => $dataset['rows'],
            'totalRecords' => $dataset['totalRecords'],
            'totalPages' => $dataset['totalPages'],
            'currentPage' => $page,
            'perPage' => $perPage,
            'customers' => $customers,
            'users' => $users,
            'filters' => $filterParams,
            'gstEnabled' => Session::get('gst_enabled', false)
        ]);
    }

    /**
     * Export Bill Wise Sales Report to CSV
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
            'invoice_number' => trim($this->request->input('invoice_number', '')),
            'customer_id' => (int)$this->request->input('customer_id', 0),
            'customer_search' => trim($this->request->input('customer_search', '')),
            'created_by' => (int)$this->request->input('created_by', 0),
            'payment_type' => trim($this->request->input('payment_type', 'all')),
            'payment_status' => trim($this->request->input('payment_status', 'all')),
            'invoice_status' => trim($this->request->input('invoice_status', 'all')),
            'min_amount' => ($this->request->input('min_amount') !== null && $this->request->input('min_amount') !== '') ? (float)$this->request->input('min_amount') : null,
            'max_amount' => ($this->request->input('max_amount') !== null && $this->request->input('max_amount') !== '') ? (float)$this->request->input('max_amount') : null,
            'min_balance' => ($this->request->input('min_balance') !== null && $this->request->input('min_balance') !== '') ? (float)$this->request->input('min_balance') : null,
            'max_balance' => ($this->request->input('max_balance') !== null && $this->request->input('max_balance') !== '') ? (float)$this->request->input('max_balance') : null,
            'discount_filter' => trim($this->request->input('discount_filter', 'all')),
            'sales_type_filter' => trim($this->request->input('sales_type_filter', 'all')),
            'card_filter' => trim($this->request->input('card_filter', '')),
            'sort' => trim($this->request->input('sort', 'invoice_date')),
            'direction' => strtolower(trim($this->request->input('direction', 'desc'))) === 'asc' ? 'asc' : 'desc'
        ];

        $dataset = $this->buildBillWiseDataset($companyId, $filterParams, null, null);

        $gstEnabled = Session::get('gst_enabled', false);

        $headers = [
            'Sl. No.',
            'Date',
            'Invoice Number',
            'Customer Name',
            'Customer Code',
            'Customer Mobile',
            'Payment Type',
            'Subtotal (₹)',
            'Discount (₹)'
        ];
        if ($gstEnabled) {
            $headers[] = 'Taxable Amount (₹)';
            $headers[] = 'Tax Amount (₹)';
        }
        $headers = array_merge($headers, [
            'Round Off (₹)',
            'Invoice Total (₹)',
            'Paid Amount (₹)',
            'Balance Due (₹)',
            'Sales Status',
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
            $totDiscount += (float)$r['total_discount'];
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
                date('d-m-Y', strtotime($r['invoice_date'])),
                $r['invoice_number'],
                $r['customer_name'],
                $r['customer_code'] ?: '-',
                $r['customer_mobile'] ?: '-',
                strtoupper($r['payment_mode']),
                number_format((float)$r['gross_amount'], 2, '.', ''),
                number_format((float)$r['total_discount'], 2, '.', '')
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

        ExportEngine::exportCsv('bill_wise_sales_report_' . date('Ymd_His'), $headers, $csvRows, $summaryRow);
    }

    /**
     * Build Bill Wise Sales dataset
     */
    private function buildBillWiseDataset(int $companyId, array $f, ?int $limit = 25, ?int $page = 1): array
    {
        $db = Database::getInstance();
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $params = ['comp_id' => $companyId, 'comp_id_ret' => $companyId];

        $where = "s.company_id = :comp_id";
        if ($fyId > 0 && !in_array($f['date_preset'] ?? '', ['all_time', 'prev_fy'], true)) {
            $where .= " AND s.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($f['from_date'])) {
            $where .= " AND s.invoice_date >= :from_date";
            $params['from_date'] = $f['from_date'];
        }
        if (!empty($f['to_date'])) {
            $where .= " AND s.invoice_date <= :to_date";
            $params['to_date'] = $f['to_date'];
        }

        if (!empty($f['invoice_number'])) {
            $where .= " AND s.invoice_number LIKE :inv_num";
            $params['inv_num'] = "%{$f['invoice_number']}%";
        }

        if (!empty($f['customer_id'])) {
            $where .= " AND s.customer_id = :cust_id";
            $params['cust_id'] = $f['customer_id'];
        }

        if (!empty($f['customer_search'])) {
            $where .= " AND (s.customer_name LIKE :cust_s1 OR c.customer_code LIKE :cust_s2 OR s.customer_mobile LIKE :cust_s3)";
            $params['cust_s1'] = "%{$f['customer_search']}%";
            $params['cust_s2'] = "%{$f['customer_search']}%";
            $params['cust_s3'] = "%{$f['customer_search']}%";
        }

        if (!empty($f['search'])) {
            $where .= " AND (s.invoice_number LIKE :g_s1 OR s.customer_name LIKE :g_s2 OR c.customer_code LIKE :g_s3 OR s.customer_mobile LIKE :g_s4)";
            $params['g_s1'] = "%{$f['search']}%";
            $params['g_s2'] = "%{$f['search']}%";
            $params['g_s3'] = "%{$f['search']}%";
            $params['g_s4'] = "%{$f['search']}%";
        }

        if (!empty($f['created_by'])) {
            $where .= " AND s.created_by = :created_by";
            $params['created_by'] = $f['created_by'];
        }

        if (!empty($f['payment_type']) && $f['payment_type'] !== 'all') {
            $where .= " AND s.payment_mode = :pmode";
            $params['pmode'] = $f['payment_type'];
        }

        if (!empty($f['payment_status']) && $f['payment_status'] !== 'all') {
            $where .= " AND s.payment_status = :pstatus";
            $params['pstatus'] = $f['payment_status'];
        }

        if (!empty($f['invoice_status']) && $f['invoice_status'] !== 'all') {
            if ($f['invoice_status'] === 'active') {
                $where .= " AND s.status = 'active'";
            } elseif ($f['invoice_status'] === 'cancelled') {
                $where .= " AND s.status = 'cancelled'";
            } elseif ($f['invoice_status'] === 'returned') {
                $where .= " AND s.status = 'active' AND EXISTS (SELECT 1 FROM `sales_returns` sr_c WHERE sr_c.original_sale_id = s.id AND sr_c.company_id = :comp_id_ret_f AND sr_c.status = 'active')";
                $params['comp_id_ret_f'] = $companyId;
            }
        }

        if (($f['min_amount'] ?? null) !== null) {
            $where .= " AND s.grand_total >= :min_amt";
            $params['min_amt'] = $f['min_amount'];
        }
        if (($f['max_amount'] ?? null) !== null) {
            $where .= " AND s.grand_total <= :max_amt";
            $params['max_amt'] = $f['max_amount'];
        }

        if (($f['min_balance'] ?? null) !== null) {
            $where .= " AND s.balance_amount >= :min_bal";
            $params['min_bal'] = $f['min_balance'];
        }
        if (($f['max_balance'] ?? null) !== null) {
            $where .= " AND s.balance_amount <= :max_bal";
            $params['max_bal'] = $f['max_balance'];
        }

        $discFilter = $f['discount_filter'] ?? 'all';
        if ($discFilter === 'has_discount') {
            $where .= " AND (s.item_discount_amount + s.bill_discount_amount) > 0";
        } elseif ($discFilter === 'no_discount') {
            $where .= " AND (s.item_discount_amount + s.bill_discount_amount) = 0";
        }

        $salesType = $f['sales_type_filter'] ?? 'all';
        if ($salesType === 'cash_sales') {
            $where .= " AND s.payment_mode IN ('cash', 'upi', 'bank')";
        } elseif ($salesType === 'credit_sales') {
            $where .= " AND s.payment_mode = 'credit'";
        }

        // Summary Card Shortcuts
        $cardF = $f['card_filter'] ?? '';
        if ($cardF === 'outstanding') {
            $where .= " AND s.balance_amount > 0 AND s.status = 'active'";
        } elseif ($cardF === 'unpaid') {
            $where .= " AND s.payment_status = 'unpaid' AND s.status = 'active'";
        } elseif ($cardF === 'paid') {
            $where .= " AND s.payment_status = 'paid' AND s.status = 'active'";
        } elseif ($cardF === 'returned') {
            $where .= " AND s.status = 'active' AND EXISTS (SELECT 1 FROM `sales_returns` sr_k WHERE sr_k.original_sale_id = s.id AND sr_k.company_id = :comp_id_ret_k AND sr_k.status = 'active')";
            $params['comp_id_ret_k'] = $companyId;
        }

        // Base projection SQL
        $baseSql = "
            SELECT 
                s.id,
                s.invoice_number,
                s.invoice_date,
                s.due_date,
                s.customer_id,
                s.customer_name,
                s.customer_mobile,
                s.customer_gstin,
                s.payment_mode,
                s.sales_type,
                s.reference_no,
                s.gross_amount,
                s.item_discount_amount,
                s.bill_discount_amount,
                (s.item_discount_amount + s.bill_discount_amount) as total_discount,
                s.taxable_amount,
                s.cgst_amount,
                s.sgst_amount,
                s.igst_amount,
                s.total_tax_amount,
                s.round_off,
                s.grand_total,
                s.paid_amount,
                s.balance_amount,
                s.payment_status,
                s.status,
                s.created_by,
                s.created_at,
                c.customer_code,
                u.full_name as created_by_name,
                COALESCE((
                    SELECT SUM(sr.grand_total) 
                    FROM `sales_returns` sr 
                    WHERE sr.original_sale_id = s.id AND sr.company_id = :comp_id_ret AND sr.status = 'active'
                ), 0) as return_amount
            FROM `sales` s
            LEFT JOIN `customers` c ON s.customer_id = c.id
            LEFT JOIN `users` u ON s.created_by = u.id
            WHERE {$where}
        ";

        // Summary Aggregations
        $summarySql = "
            SELECT 
                COUNT(*) as total_bills,
                COALESCE(SUM(CASE WHEN status = 'active' THEN grand_total ELSE 0 END), 0) as total_sales,
                COALESCE(SUM(CASE WHEN status = 'active' THEN total_discount ELSE 0 END), 0) as total_discount,
                COALESCE(SUM(CASE WHEN status = 'active' THEN total_tax_amount ELSE 0 END), 0) as total_tax,
                COALESCE(SUM(CASE WHEN status = 'active' THEN paid_amount ELSE 0 END), 0) as total_received,
                COALESCE(SUM(CASE WHEN status = 'active' THEN balance_amount ELSE 0 END), 0) as total_outstanding,
                COALESCE(SUM(CASE WHEN status = 'active' THEN return_amount ELSE 0 END), 0) as total_returns,
                COALESCE(SUM(CASE WHEN status = 'active' THEN (grand_total - return_amount) ELSE 0 END), 0) as net_sales
            FROM ({$baseSql}) as bill_data
        ";

        $summary = $db->fetchOne($summarySql, $params) ?: [
            'total_bills' => 0,
            'total_sales' => 0,
            'total_discount' => 0,
            'total_tax' => 0,
            'total_received' => 0,
            'total_outstanding' => 0,
            'total_returns' => 0,
            'net_sales' => 0
        ];

        $totalRecords = (int)$summary['total_bills'];

        // Sort configuration
        $sortMap = [
            'invoice_date' => 'bill_data.invoice_date',
            'invoice_number' => 'bill_data.invoice_number',
            'customer_name' => 'bill_data.customer_name',
            'payment_mode' => 'bill_data.payment_mode',
            'gross_amount' => 'bill_data.gross_amount',
            'total_discount' => 'bill_data.total_discount',
            'taxable_amount' => 'bill_data.taxable_amount',
            'total_tax_amount' => 'bill_data.total_tax_amount',
            'grand_total' => 'bill_data.grand_total',
            'paid_amount' => 'bill_data.paid_amount',
            'balance_amount' => 'bill_data.balance_amount',
            'payment_status' => 'bill_data.payment_status'
        ];

        $sortColumn = $sortMap[$f['sort']] ?? 'bill_data.invoice_date';
        $sortDir = ($f['direction'] === 'asc') ? 'ASC' : 'DESC';

        $dataSql = "SELECT bill_data.* FROM ({$baseSql}) as bill_data ORDER BY {$sortColumn} {$sortDir}, bill_data.id DESC";

        if ($limit !== null && $page !== null) {
            $offset = ($page - 1) * $limit;
            $dataSql .= " LIMIT " . (int)$limit . " OFFSET " . (int)$offset;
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

    /**
     * Payment / Receipt History for an Invoice
     */
    public function paymentHistory(int $id): void
    {
        $companyId = Session::getCompanyId();
        SettlementEngine::syncCompanyIfNeeded((int)$companyId);
        $db = Database::getInstance();

        $sale = $db->fetchOne(
            "SELECT s.*, c.customer_code 
             FROM `sales` s 
             LEFT JOIN `customers` c ON s.customer_id = c.id 
             WHERE s.id = :id AND s.company_id = :comp_id",
            ['id' => $id, 'comp_id' => $companyId]
        );

        if (!$sale) {
            $this->jsonError('Invoice not found or unauthorized access.', [], 404);
            return;
        }

        // 1. Initial Invoice Payment record (uses initial_paid_amount so allocated Receipts are never double-counted)
        $payments = [];
        $initPaid = array_key_exists('initial_paid_amount', $sale) && $sale['initial_paid_amount'] !== null
            ? (float)$sale['initial_paid_amount']
            : (float)$sale['paid_amount'];
        if ($initPaid > 0) {
            $payments[] = [
                'type' => 'invoice_payment',
                'date' => $sale['invoice_date'],
                'receipt_number' => 'INIT-PMT-' . $sale['invoice_number'],
                'receipt_id' => null,
                'customer_name' => $sale['customer_name'],
                'payment_mode' => strtoupper($sale['payment_mode']),
                'account_name' => ($sale['payment_mode'] === 'cash') ? 'Cash in Hand' : 'Bank Account',
                'amount' => $initPaid,
                'reference_no' => $sale['reference_no'] ?: 'Recorded at billing',
                'status' => 'active'
            ];
        }

        // 2. Allocated Receipts from receipts & receipt_allocations
        $receiptAllocations = $db->fetchAll(
            "SELECT 
                ra.allocated_amount,
                r.id as receipt_id,
                r.receipt_number,
                r.receipt_date,
                r.payment_mode,
                r.cheque_no,
                r.utr_no,
                r.notes,
                r.status,
                c.name as customer_name,
                a.account_name
             FROM `receipt_allocations` ra
             JOIN `receipts` r ON ra.receipt_id = r.id
             JOIN `customers` c ON r.customer_id = c.id
             LEFT JOIN `accounts` a ON r.deposit_account_id = a.id
             WHERE ra.sale_id = :sale_id AND ra.company_id = :comp_id AND r.status = 'active'
             ORDER BY r.receipt_date ASC, r.id ASC",
            ['sale_id' => $id, 'comp_id' => $companyId]
        );

        foreach ($receiptAllocations as $ra) {
            $payments[] = [
                'type' => 'receipt_voucher',
                'date' => $ra['receipt_date'],
                'receipt_number' => $ra['receipt_number'],
                'receipt_id' => $ra['receipt_id'],
                'customer_name' => $ra['customer_name'],
                'payment_mode' => strtoupper($ra['payment_mode']),
                'account_name' => $ra['account_name'] ?: 'Cash/Bank Account',
                'amount' => (float)$ra['allocated_amount'],
                'reference_no' => $ra['utr_no'] ?: ($ra['cheque_no'] ?: ($ra['notes'] ?: '-')),
                'status' => $ra['status']
            ];
        }

        // 3. Associated Sales Returns if any
        $returns = $db->fetchAll(
            "SELECT sr.id, sr.return_number, sr.return_date, sr.grand_total, sr.reason, sr.status 
             FROM `sales_returns` sr 
             WHERE sr.original_sale_id = :sale_id AND sr.company_id = :comp_id AND sr.status = 'active'
             ORDER BY sr.return_date ASC",
            ['sale_id' => $id, 'comp_id' => $companyId]
        );

        $this->jsonSuccess('Payment history retrieved', [
            'invoice' => [
                'id' => $sale['id'],
                'invoice_number' => $sale['invoice_number'],
                'invoice_date' => formatDate($sale['invoice_date']),
                'customer_name' => $sale['customer_name'],
                'customer_code' => $sale['customer_code'] ?: '-',
                'grand_total' => (float)$sale['grand_total'],
                'paid_amount' => (float)$sale['paid_amount'],
                'balance_amount' => (float)$sale['balance_amount'],
                'payment_status' => $sale['payment_status'],
                'payment_mode' => strtoupper($sale['payment_mode'])
            ],
            'payments' => $payments,
            'returns' => $returns
        ]);
    }

    // =========================================================================
    // 2. ITEM WISE SALES REPORT
    // =========================================================================

    /**
     * Display Item Wise Sales Report
     */
    public function itemWise(): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $datePreset = trim($this->request->input('date_preset', ''));
        [$fromDate, $toDate] = $this->resolveDatePreset($datePreset, $this->request->input('from_date'), $this->request->input('to_date'));

        $search = trim($this->request->input('search', ''));
        $groupId = (int)$this->request->input('group_id', 0);
        $customerId = (int)$this->request->input('customer_id', 0);
        $returnCondition = trim($this->request->input('return_condition', 'all')); // all, returned_items, no_returns

        $minQty = ($this->request->input('min_qty') !== null && $this->request->input('min_qty') !== '') ? (float)$this->request->input('min_qty') : null;
        $maxQty = ($this->request->input('max_qty') !== null && $this->request->input('max_qty') !== '') ? (float)$this->request->input('max_qty') : null;
        $minAmount = ($this->request->input('min_amount') !== null && $this->request->input('min_amount') !== '') ? (float)$this->request->input('min_amount') : null;
        $maxAmount = ($this->request->input('max_amount') !== null && $this->request->input('max_amount') !== '') ? (float)$this->request->input('max_amount') : null;

        $sort = trim($this->request->input('sort', 'gross_sales'));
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
            'customer_id' => $customerId,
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
        $customers = (new Customer())->all(['status' => 'active'], 'name ASC');

        $this->view('reports.sales.item_wise', [
            'pageTitle' => 'Item Wise Sales Report',
            'summary' => $dataset['summary'],
            'rows' => $dataset['rows'],
            'totalRecords' => $dataset['totalRecords'],
            'totalPages' => $dataset['totalPages'],
            'currentPage' => $page,
            'perPage' => $perPage,
            'groups' => $groups,
            'customers' => $customers,
            'filters' => $filterParams,
            'gstEnabled' => Session::get('gst_enabled', false)
        ]);
    }

    /**
     * Export Item Wise Sales Report to CSV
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
            'customer_id' => (int)$this->request->input('customer_id', 0),
            'return_condition' => trim($this->request->input('return_condition', 'all')),
            'min_qty' => ($this->request->input('min_qty') !== null && $this->request->input('min_qty') !== '') ? (float)$this->request->input('min_qty') : null,
            'max_qty' => ($this->request->input('max_qty') !== null && $this->request->input('max_qty') !== '') ? (float)$this->request->input('max_qty') : null,
            'min_amount' => ($this->request->input('min_amount') !== null && $this->request->input('min_amount') !== '') ? (float)$this->request->input('min_amount') : null,
            'max_amount' => ($this->request->input('max_amount') !== null && $this->request->input('max_amount') !== '') ? (float)$this->request->input('max_amount') : null,
            'sort' => trim($this->request->input('sort', 'gross_sales')),
            'direction' => strtolower(trim($this->request->input('direction', 'desc'))) === 'asc' ? 'asc' : 'desc'
        ];

        $dataset = $this->buildItemWiseDataset($companyId, $filterParams, null, null);

        $gstEnabled = Session::get('gst_enabled', false);

        $headers = [
            'Sl. No.',
            'Item Code',
            'Item Name',
            'Barcode',
            'Item Group',
            'Unit',
            'Total Quantity Sold',
            'Returned Quantity',
            'Net Quantity Sold',
            'Total Sales Amount (₹)',
            'Discount (₹)'
        ];
        if ($gstEnabled) {
            $headers[] = 'Taxable Amount (₹)';
            $headers[] = 'Tax Amount (₹)';
        }
        $headers[] = 'Net Sales Amount (₹)';

        $csvRows = [];
        $totSoldQty = 0.000;
        $totRetQty = 0.000;
        $totNetQty = 0.000;
        $totGrossSales = 0.00;
        $totDiscount = 0.00;
        $totTaxable = 0.00;
        $totTax = 0.00;
        $totNetSales = 0.00;

        foreach ($dataset['rows'] as $idx => $r) {
            $totSoldQty += (float)$r['sold_qty'];
            $totRetQty += (float)$r['returned_qty'];
            $totNetQty += (float)$r['net_qty'];
            $totGrossSales += (float)$r['gross_sales'];
            $totDiscount += (float)$r['discount_amount'];
            $totTaxable += (float)$r['taxable_amount'];
            $totTax += (float)$r['tax_amount'];
            $totNetSales += (float)$r['net_sales'];

            $rowItem = [
                $idx + 1,
                $r['item_code'] ?: '-',
                $r['item_name'],
                $r['barcode'] ?: '-',
                $r['group_name'] ?: 'General',
                $r['unit_name'] ?: 'PCS',
                number_format((float)$r['sold_qty'], 3, '.', ''),
                number_format((float)$r['returned_qty'], 3, '.', ''),
                number_format((float)$r['net_qty'], 3, '.', ''),
                number_format((float)$r['gross_sales'], 2, '.', ''),
                number_format((float)$r['discount_amount'], 2, '.', '')
            ];
            if ($gstEnabled) {
                $rowItem[] = number_format((float)$r['taxable_amount'], 2, '.', '');
                $rowItem[] = number_format((float)$r['tax_amount'], 2, '.', '');
            }
            $rowItem[] = number_format((float)$r['net_sales'], 2, '.', '');

            $csvRows[] = $rowItem;
        }

        $summaryRow = [
            '', 'TOTAL', '', '', '', '',
            number_format($totSoldQty, 3, '.', ''),
            number_format($totRetQty, 3, '.', ''),
            number_format($totNetQty, 3, '.', ''),
            number_format($totGrossSales, 2, '.', ''),
            number_format($totDiscount, 2, '.', '')
        ];
        if ($gstEnabled) {
            $summaryRow[] = number_format($totTaxable, 2, '.', '');
            $summaryRow[] = number_format($totTax, 2, '.', '');
        }
        $summaryRow[] = number_format($totNetSales, 2, '.', '');

        ExportEngine::exportCsv('item_wise_sales_report_' . date('Ymd_His'), $headers, $csvRows, $summaryRow);
    }

    /**
     * Build Item Wise Sales Dataset
     */
    private function buildItemWiseDataset(int $companyId, array $f, ?int $limit = 25, ?int $page = 1): array
    {
        $db = Database::getInstance();
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $params = ['comp_id' => $companyId];

        // Inner where on sales_items & sales
        $innerWhere = "s.company_id = :comp_id AND s.status = 'active'";
        if ($fyId > 0 && !in_array($f['date_preset'] ?? '', ['all_time', 'prev_fy'], true)) {
            $innerWhere .= " AND s.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($f['from_date'])) {
            $innerWhere .= " AND s.invoice_date >= :from_date";
            $params['from_date'] = $f['from_date'];
        }
        if (!empty($f['to_date'])) {
            $innerWhere .= " AND s.invoice_date <= :to_date";
            $params['to_date'] = $f['to_date'];
        }

        if (!empty($f['customer_id'])) {
            $innerWhere .= " AND s.customer_id = :cust_id";
            $params['cust_id'] = $f['customer_id'];
        }

        if (!empty($f['group_id'])) {
            $innerWhere .= " AND i.group_id = :group_id";
            $params['group_id'] = $f['group_id'];
        }

        if (!empty($f['search'])) {
            $innerWhere .= " AND (si.item_name LIKE :s_name OR i.code LIKE :s_code OR i.barcode LIKE :s_bar)";
            $params['s_name'] = "%{$f['search']}%";
            $params['s_code'] = "%{$f['search']}%";
            $params['s_bar'] = "%{$f['search']}%";
        }

        // Subquery for item-wise returns in matching company and date period
        $retWhereQty = "sri.item_id = si.item_id AND sri.company_id = :comp_id_sr_q AND sr.status = 'active'";
        $params['comp_id_sr_q'] = $companyId;
        $retWhereAmt = "sri2.item_id = si.item_id AND sri2.company_id = :comp_id_sr_a AND sr2.status = 'active'";
        $params['comp_id_sr_a'] = $companyId;

        if (!empty($f['from_date'])) {
            $retWhereQty .= " AND sr.return_date >= :from_date_rq";
            $params['from_date_rq'] = $f['from_date'];
            $retWhereAmt .= " AND sr2.return_date >= :from_date_ra";
            $params['from_date_ra'] = $f['from_date'];
        }
        if (!empty($f['to_date'])) {
            $retWhereQty .= " AND sr.return_date <= :to_date_rq";
            $params['to_date_rq'] = $f['to_date'];
            $retWhereAmt .= " AND sr2.return_date <= :to_date_ra";
            $params['to_date_ra'] = $f['to_date'];
        }

        $baseAggregation = "
            SELECT 
                si.item_id,
                si.item_name,
                COALESCE(i.code, '') as item_code,
                COALESCE(i.barcode, si.barcode, '') as barcode,
                COALESCE(ig.name, 'General') as group_name,
                COALESCE(u.short_name, si.unit_name, 'PCS') as unit_name,
                SUM(si.quantity) as sold_qty,
                SUM(si.quantity * si.rate) as gross_sales,
                SUM(si.discount_amount) as discount_amount,
                SUM(si.taxable_amount) as taxable_amount,
                SUM(si.cgst_amount + si.sgst_amount + si.igst_amount) as tax_amount,
                SUM(si.total_amount) as total_sales_amount,
                COALESCE((
                    SELECT SUM(sri.quantity) 
                    FROM `sales_return_items` sri 
                    JOIN `sales_returns` sr ON sri.sales_return_id = sr.id 
                    WHERE {$retWhereQty}
                ), 0) as returned_qty,
                COALESCE((
                    SELECT SUM(sri2.taxable_amount) 
                    FROM `sales_return_items` sri2 
                    JOIN `sales_returns` sr2 ON sri2.sales_return_id = sr2.id 
                    WHERE {$retWhereAmt}
                ), 0) as returned_amount
            FROM `sales_items` si
            JOIN `sales` s ON si.sale_id = s.id
            JOIN `items` i ON si.item_id = i.id
            LEFT JOIN `item_groups` ig ON i.group_id = ig.id
            LEFT JOIN `units` u ON i.unit_id = u.id
            WHERE {$innerWhere}
            GROUP BY si.item_id, si.item_name, i.code, i.barcode, ig.name, u.short_name, si.unit_name
        ";

        // Outer projection with net calculations
        $outerSubquery = "
            SELECT 
                item_data.*,
                (item_data.sold_qty - item_data.returned_qty) as net_qty,
                (item_data.taxable_amount - item_data.returned_amount) as net_sales
            FROM ({$baseAggregation}) as item_data
        ";

        // Outer filters (min/max qty, min/max amount, returned conditions)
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
            $outerWhereConditions[] = "calc_data.net_sales >= :min_amount";
            $params['min_amount'] = $f['min_amount'];
        }
        if (($f['max_amount'] ?? null) !== null) {
            $outerWhereConditions[] = "calc_data.net_sales <= :max_amount";
            $params['max_amount'] = $f['max_amount'];
        }

        $outerWhereSql = !empty($outerWhereConditions) ? " WHERE " . implode(" AND ", $outerWhereConditions) : "";

        // Summary Statistics Query
        $summarySql = "
            SELECT 
                COUNT(*) as total_items_sold,
                COALESCE(SUM(sold_qty), 0) as total_sold_qty,
                COALESCE(SUM(returned_qty), 0) as total_returned_qty,
                COALESCE(SUM(net_qty), 0) as net_sold_qty,
                COALESCE(SUM(gross_sales), 0) as total_sales_amount,
                COALESCE(SUM(discount_amount), 0) as total_discount,
                COALESCE(SUM(net_sales), 0) as net_sales
            FROM ({$outerSubquery}) as calc_data
            {$outerWhereSql}
        ";

        $summary = $db->fetchOne($summarySql, $params) ?: [
            'total_items_sold' => 0,
            'total_sold_qty' => 0,
            'total_returned_qty' => 0,
            'net_sold_qty' => 0,
            'total_sales_amount' => 0,
            'total_discount' => 0,
            'net_sales' => 0
        ];

        $totalRecords = (int)$summary['total_items_sold'];

        // Sort configuration
        $sortMap = [
            'item_name' => 'calc_data.item_name',
            'item_code' => 'calc_data.item_code',
            'group_name' => 'calc_data.group_name',
            'sold_qty' => 'calc_data.sold_qty',
            'returned_qty' => 'calc_data.returned_qty',
            'net_qty' => 'calc_data.net_qty',
            'gross_sales' => 'calc_data.gross_sales',
            'discount_amount' => 'calc_data.discount_amount',
            'taxable_amount' => 'calc_data.taxable_amount',
            'tax_amount' => 'calc_data.tax_amount',
            'net_sales' => 'calc_data.net_sales'
        ];

        $sortColumn = $sortMap[$f['sort']] ?? 'calc_data.gross_sales';
        $sortDir = ($f['direction'] === 'asc') ? 'ASC' : 'DESC';

        $dataSql = "SELECT calc_data.* FROM ({$outerSubquery}) as calc_data {$outerWhereSql} ORDER BY {$sortColumn} {$sortDir}, calc_data.item_id ASC";

        if ($limit !== null && $page !== null) {
            $offset = ($page - 1) * $limit;
            $dataSql .= " LIMIT " . (int)$limit . " OFFSET " . (int)$offset;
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

    /**
     * Item Sales History (Chronological list of all sales for a specific item)
     */
    public function itemSalesHistory(int $id): void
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
            $this->redirect('/reports/sales/item-wise');
            return;
        }

        $fromDate = parseDateToDb($this->request->input('from_date')) ?: '';
        $toDate = parseDateToDb($this->request->input('to_date')) ?: '';
        $customerId = (int)$this->request->input('customer_id', 0);
        $invoiceNumber = trim($this->request->input('invoice_number', ''));

        $sql = "
            SELECT 
                si.id as line_id,
                si.quantity,
                si.rate,
                si.discount_amount,
                si.taxable_amount,
                (si.cgst_amount + si.sgst_amount + si.igst_amount) as tax_amount,
                si.total_amount,
                si.cost_rate,
                s.id as sale_id,
                s.invoice_number,
                s.invoice_date,
                s.customer_name,
                s.status as invoice_status,
                s.payment_status
            FROM `sales_items` si
            JOIN `sales` s ON si.sale_id = s.id
            WHERE si.item_id = :item_id AND s.company_id = :comp_id
        ";

        $params = ['item_id' => $id, 'comp_id' => $companyId];

        if (!empty($fromDate)) {
            $sql .= " AND s.invoice_date >= :from_date";
            $params['from_date'] = $fromDate;
        }
        if (!empty($toDate)) {
            $sql .= " AND s.invoice_date <= :to_date";
            $params['to_date'] = $toDate;
        }
        if ($customerId > 0) {
            $sql .= " AND s.customer_id = :cust_id";
            $params['cust_id'] = $customerId;
        }
        if (!empty($invoiceNumber)) {
            $sql .= " AND s.invoice_number LIKE :inv_num";
            $params['inv_num'] = "%{$invoiceNumber}%";
        }

        $sql .= " ORDER BY s.invoice_date DESC, s.id DESC";
        $transactions = $db->fetchAll($sql, $params);

        $customers = (new Customer())->all(['status' => 'active'], 'name ASC');

        $returnQuery = trim($this->request->input('return_query', ''));

        $this->view('reports.sales.item_history', [
            'pageTitle' => 'Sales History: ' . $item['name'],
            'item' => $item,
            'transactions' => $transactions,
            'customers' => $customers,
            'gstEnabled' => Session::get('gst_enabled', false),
            'returnQueryString' => $returnQuery,
            'filters' => [
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'customer_id' => $customerId,
                'invoice_number' => $invoiceNumber
            ]
        ]);
    }

    // =========================================================================
    // 3. PROFIT REPORT — SALE WISE / BILL WISE
    // =========================================================================

    /**
     * Display Main Profit Report (Sale Wise / Bill Wise)
     * Each row in this main report represents ONE sales invoice.
     */
    public function profit(): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $datePreset = trim($this->request->input('date_preset', ''));
        [$fromDate, $toDate] = $this->resolveDatePreset($datePreset, $this->request->input('from_date'), $this->request->input('to_date'));

        $invoiceNumber = trim($this->request->input('invoice_number', ''));
        $customerId = (int)$this->request->input('customer_id', 0);
        $customerSearch = trim($this->request->input('customer_search', ''));
        $createdBy = (int)$this->request->input('created_by', 0);
        $itemSearch = trim($this->request->input('item_search', ''));
        $groupId = (int)$this->request->input('group_id', 0);

        $profitCondition = trim($this->request->input('profit_condition', 'all')); // all, positive, negative, zero
        $minProfit = ($this->request->input('min_profit') !== null && $this->request->input('min_profit') !== '') ? (float)$this->request->input('min_profit') : null;
        $maxProfit = ($this->request->input('max_profit') !== null && $this->request->input('max_profit') !== '') ? (float)$this->request->input('max_profit') : null;
        $minMargin = ($this->request->input('min_margin') !== null && $this->request->input('min_margin') !== '') ? (float)$this->request->input('min_margin') : null;
        $maxMargin = ($this->request->input('max_margin') !== null && $this->request->input('max_margin') !== '') ? (float)$this->request->input('max_margin') : null;
        $minSales = ($this->request->input('min_sales') !== null && $this->request->input('min_sales') !== '') ? (float)$this->request->input('min_sales') : null;
        $maxSales = ($this->request->input('max_sales') !== null && $this->request->input('max_sales') !== '') ? (float)$this->request->input('max_sales') : null;

        $sort = trim($this->request->input('sort', 'invoice_date'));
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
            'invoice_number' => $invoiceNumber,
            'customer_id' => $customerId,
            'customer_search' => $customerSearch,
            'created_by' => $createdBy,
            'item_search' => $itemSearch,
            'group_id' => $groupId,
            'profit_condition' => $profitCondition,
            'min_profit' => $minProfit,
            'max_profit' => $maxProfit,
            'min_margin' => $minMargin,
            'max_margin' => $maxMargin,
            'min_sales' => $minSales,
            'max_sales' => $maxSales,
            'sort' => $sort,
            'direction' => $direction
        ];

        $dataset = $this->buildProfitDataset($companyId, $filterParams, $perPage, $page);

        $customers = (new Customer())->all(['status' => 'active'], 'name ASC');
        $groups = (new ItemGroup())->all([], 'name ASC');
        $users = $db->fetchAll(
            "SELECT u.id, u.full_name 
             FROM `users` u 
             JOIN `company_users` cu ON u.id = cu.user_id 
             WHERE cu.company_id = :comp_id AND cu.status = 'active' 
             ORDER BY u.full_name ASC",
            ['comp_id' => $companyId]
        );

        $this->view('reports.sales.profit', [
            'pageTitle' => 'Profit Report (Sale-Wise / Bill-Wise)',
            'summary' => $dataset['summary'],
            'rows' => $dataset['rows'],
            'totalRecords' => $dataset['totalRecords'],
            'totalPages' => $dataset['totalPages'],
            'currentPage' => $page,
            'perPage' => $perPage,
            'customers' => $customers,
            'groups' => $groups,
            'users' => $users,
            'filters' => $filterParams
        ]);
    }

    /**
     * Export Main Profit Report to CSV
     */
    public function exportProfit(): void
    {
        $companyId = Session::getCompanyId();

        $datePreset = trim($this->request->input('date_preset', ''));
        [$fromDate, $toDate] = $this->resolveDatePreset($datePreset, $this->request->input('from_date'), $this->request->input('to_date'));

        $filterParams = [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'date_preset' => $datePreset,
            'invoice_number' => trim($this->request->input('invoice_number', '')),
            'customer_id' => (int)$this->request->input('customer_id', 0),
            'customer_search' => trim($this->request->input('customer_search', '')),
            'created_by' => (int)$this->request->input('created_by', 0),
            'item_search' => trim($this->request->input('item_search', '')),
            'group_id' => (int)$this->request->input('group_id', 0),
            'profit_condition' => trim($this->request->input('profit_condition', 'all')),
            'min_profit' => ($this->request->input('min_profit') !== null && $this->request->input('min_profit') !== '') ? (float)$this->request->input('min_profit') : null,
            'max_profit' => ($this->request->input('max_profit') !== null && $this->request->input('max_profit') !== '') ? (float)$this->request->input('max_profit') : null,
            'min_margin' => ($this->request->input('min_margin') !== null && $this->request->input('min_margin') !== '') ? (float)$this->request->input('min_margin') : null,
            'max_margin' => ($this->request->input('max_margin') !== null && $this->request->input('max_margin') !== '') ? (float)$this->request->input('max_margin') : null,
            'min_sales' => ($this->request->input('min_sales') !== null && $this->request->input('min_sales') !== '') ? (float)$this->request->input('min_sales') : null,
            'max_sales' => ($this->request->input('max_sales') !== null && $this->request->input('max_sales') !== '') ? (float)$this->request->input('max_sales') : null,
            'sort' => trim($this->request->input('sort', 'invoice_date')),
            'direction' => strtolower(trim($this->request->input('direction', 'desc'))) === 'asc' ? 'asc' : 'desc'
        ];

        $dataset = $this->buildProfitDataset($companyId, $filterParams, null, null);

        $headers = [
            'Sl. No.',
            'Sales Date',
            'Invoice Number',
            'Customer Name',
            'Total Items',
            'Total Quantity Sold',
            'Sales Amount (₹)',
            'Discount (₹)',
            'Sales Return Amount (₹)',
            'Net Sales Amount (₹)',
            'Cost of Goods Sold (₹)',
            'Gross Profit (₹)',
            'Gross Profit Margin (%)'
        ];

        $csvRows = [];
        $totGrossSales = 0.00;
        $totDiscount = 0.00;
        $totReturn = 0.00;
        $totNetSales = 0.00;
        $totCogs = 0.00;
        $totGrossProfit = 0.00;

        foreach ($dataset['rows'] as $idx => $r) {
            $totGrossSales += (float)$r['gross_sales'];
            $totDiscount += (float)$r['total_discount'];
            $totReturn += (float)$r['sales_return_amount'];
            $totNetSales += (float)$r['net_sales'];
            $totCogs += (float)$r['net_cogs'];
            $totGrossProfit += (float)$r['gross_profit'];

            $csvRows[] = [
                $idx + 1,
                date('d-m-Y', strtotime($r['invoice_date'])),
                $r['invoice_number'],
                $r['customer_name'],
                $r['total_items'],
                number_format((float)$r['total_qty'], 3, '.', ''),
                number_format((float)$r['gross_sales'], 2, '.', ''),
                number_format((float)$r['total_discount'], 2, '.', ''),
                number_format((float)$r['sales_return_amount'], 2, '.', ''),
                number_format((float)$r['net_sales'], 2, '.', ''),
                number_format((float)$r['net_cogs'], 2, '.', ''),
                number_format((float)$r['gross_profit'], 2, '.', ''),
                number_format((float)$r['profit_margin'], 2, '.', '') . '%'
            ];
        }

        $overallMargin = $totNetSales > 0 ? round(($totGrossProfit / $totNetSales) * 100, 2) : 0.00;

        $summaryRow = [
            '', 'TOTAL', '', '', '', '',
            number_format($totGrossSales, 2, '.', ''),
            number_format($totDiscount, 2, '.', ''),
            number_format($totReturn, 2, '.', ''),
            number_format($totNetSales, 2, '.', ''),
            number_format($totCogs, 2, '.', ''),
            number_format($totGrossProfit, 2, '.', ''),
            number_format($overallMargin, 2, '.', '') . '%'
        ];

        ExportEngine::exportCsv('gross_profit_report_' . date('Ymd_His'), $headers, $csvRows, $summaryRow);
    }

    /**
     * Build Sale-Wise / Bill-Wise Profit Dataset
     */
    private function buildProfitDataset(int $companyId, array $f, ?int $limit = 25, ?int $page = 1): array
    {
        $db = Database::getInstance();
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $params = [
            'comp_id' => $companyId,
            'comp_id_sr' => $companyId,
            'comp_id_src' => $companyId
        ];

        $where = "s.company_id = :comp_id AND s.status = 'active'";
        if ($fyId > 0 && !in_array($f['date_preset'] ?? '', ['all_time', 'prev_fy'], true)) {
            $where .= " AND s.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($f['from_date'])) {
            $where .= " AND s.invoice_date >= :from_date";
            $params['from_date'] = $f['from_date'];
        }
        if (!empty($f['to_date'])) {
            $where .= " AND s.invoice_date <= :to_date";
            $params['to_date'] = $f['to_date'];
        }

        if (!empty($f['invoice_number'])) {
            $where .= " AND s.invoice_number LIKE :inv_num";
            $params['inv_num'] = "%{$f['invoice_number']}%";
        }

        if (!empty($f['customer_id'])) {
            $where .= " AND s.customer_id = :cust_id";
            $params['cust_id'] = $f['customer_id'];
        }

        if (!empty($f['customer_search'])) {
            $where .= " AND (s.customer_name LIKE :cust_s1 OR c.customer_code LIKE :cust_s2)";
            $params['cust_s1'] = "%{$f['customer_search']}%";
            $params['cust_s2'] = "%{$f['customer_search']}%";
        }

        if (!empty($f['created_by'])) {
            $where .= " AND s.created_by = :created_by";
            $params['created_by'] = $f['created_by'];
        }

        // Item filter: show only bills containing that item (while still displaying full bill profit)
        if (!empty($f['item_search'])) {
            $where .= " AND EXISTS (
                SELECT 1 FROM `sales_items` si_f 
                JOIN `items` i_f ON si_f.item_id = i_f.id 
                WHERE si_f.sale_id = s.id AND (si_f.item_name LIKE :it_s1 OR i_f.code LIKE :it_s2)
            )";
            $params['it_s1'] = "%{$f['item_search']}%";
            $params['it_s2'] = "%{$f['item_search']}%";
        }

        if (!empty($f['group_id'])) {
            $where .= " AND EXISTS (
                SELECT 1 FROM `sales_items` si_g 
                JOIN `items` i_g ON si_g.item_id = i_g.id 
                WHERE si_g.sale_id = s.id AND i_g.group_id = :f_group_id
            )";
            $params['f_group_id'] = $f['group_id'];
        }

        // Subquery calculating items, gross sales, and COGS for each invoice
        $baseInvoiceProfitSql = "
            SELECT 
                s.id,
                s.invoice_number,
                s.invoice_date,
                s.customer_id,
                s.customer_name,
                s.payment_status,
                s.payment_mode,
                s.gross_amount,
                s.item_discount_amount,
                s.bill_discount_amount,
                (s.item_discount_amount + s.bill_discount_amount) as total_discount,
                s.taxable_amount,
                s.grand_total,
                s.created_by,
                c.customer_code,
                u.full_name as created_by_name,
                COALESCE(line_stats.total_items, 0) as total_items,
                COALESCE(line_stats.total_qty, 0) as total_qty,
                COALESCE(line_stats.gross_sales, s.gross_amount) as gross_sales,
                COALESCE(line_stats.cogs, 0) as initial_cogs,
                COALESCE((
                    SELECT SUM(sr.taxable_amount) 
                    FROM `sales_returns` sr 
                    WHERE sr.original_sale_id = s.id AND sr.company_id = :comp_id_sr AND sr.status = 'active'
                ), 0) as sales_return_amount,
                COALESCE((
                    SELECT SUM(sri.quantity * CASE WHEN si_ret.cost_rate > 0 THEN si_ret.cost_rate ELSE COALESCE(NULLIF(i_ret.purchase_rate, 0), 0) END)
                    FROM `sales_returns` sr2
                    JOIN `sales_return_items` sri ON sr2.id = sri.sales_return_id
                    LEFT JOIN `sales_items` si_ret ON si_ret.sale_id = s.id AND si_ret.item_id = sri.item_id
                    LEFT JOIN `items` i_ret ON sri.item_id = i_ret.id
                    WHERE sr2.original_sale_id = s.id AND sr2.company_id = :comp_id_src AND sr2.status = 'active'
                ), 0) as return_cogs
            FROM `sales` s
            LEFT JOIN `customers` c ON s.customer_id = c.id
            LEFT JOIN `users` u ON s.created_by = u.id
            LEFT JOIN (
                SELECT 
                    si.sale_id,
                    COUNT(DISTINCT si.item_id) as total_items,
                    SUM(si.quantity) as total_qty,
                    SUM(si.quantity * si.rate) as gross_sales,
                    SUM(si.quantity * CASE WHEN si.cost_rate > 0 THEN si.cost_rate ELSE COALESCE(NULLIF(i.purchase_rate, 0), 0) END) as cogs
                FROM `sales_items` si
                LEFT JOIN `items` i ON si.item_id = i.id
                GROUP BY si.sale_id
            ) as line_stats ON line_stats.sale_id = s.id
            WHERE {$where}
        ";

        // Outer subquery projecting Net Sales, Net COGS, Gross Profit & Profit Margin %
        $calculatedProfitSql = "
            SELECT 
                inv_p.*,
                (inv_p.taxable_amount - inv_p.sales_return_amount) as net_sales,
                GREATEST(0, (inv_p.initial_cogs - inv_p.return_cogs)) as net_cogs,
                ((inv_p.taxable_amount - inv_p.sales_return_amount) - GREATEST(0, (inv_p.initial_cogs - inv_p.return_cogs))) as gross_profit,
                CASE 
                    WHEN (inv_p.taxable_amount - inv_p.sales_return_amount) > 0 
                    THEN ROUND((((inv_p.taxable_amount - inv_p.sales_return_amount) - GREATEST(0, (inv_p.initial_cogs - inv_p.return_cogs))) / (inv_p.taxable_amount - inv_p.sales_return_amount)) * 100, 2)
                    ELSE 0.00
                END as profit_margin
            FROM ({$baseInvoiceProfitSql}) as inv_p
        ";

        // Outer filters on calculated profit metrics
        $outerConditions = [];

        $profitCond = $f['profit_condition'] ?? 'all';
        if ($profitCond === 'positive') {
            $outerConditions[] = "profit_data.gross_profit > 0";
        } elseif ($profitCond === 'negative') {
            $outerConditions[] = "profit_data.gross_profit < 0";
        } elseif ($profitCond === 'zero') {
            $outerConditions[] = "profit_data.gross_profit = 0";
        }

        if (($f['min_profit'] ?? null) !== null) {
            $outerConditions[] = "profit_data.gross_profit >= :min_prof";
            $params['min_prof'] = $f['min_profit'];
        }
        if (($f['max_profit'] ?? null) !== null) {
            $outerConditions[] = "profit_data.gross_profit <= :max_prof";
            $params['max_prof'] = $f['max_profit'];
        }

        if (($f['min_margin'] ?? null) !== null) {
            $outerConditions[] = "profit_data.profit_margin >= :min_marg";
            $params['min_marg'] = $f['min_margin'];
        }
        if (($f['max_margin'] ?? null) !== null) {
            $outerConditions[] = "profit_data.profit_margin <= :max_marg";
            $params['max_marg'] = $f['max_margin'];
        }

        if (($f['min_sales'] ?? null) !== null) {
            $outerConditions[] = "profit_data.net_sales >= :min_sales";
            $params['min_sales'] = $f['min_sales'];
        }
        if (($f['max_sales'] ?? null) !== null) {
            $outerConditions[] = "profit_data.net_sales <= :max_sales";
            $params['max_sales'] = $f['max_sales'];
        }

        $outerWhereSql = !empty($outerConditions) ? " WHERE " . implode(" AND ", $outerConditions) : "";

        // Summary Statistics Query
        $summarySql = "
            SELECT 
                COUNT(*) as total_bills,
                COALESCE(SUM(gross_sales), 0) as total_sales,
                COALESCE(SUM(total_discount), 0) as total_discount,
                COALESCE(SUM(sales_return_amount), 0) as total_returns,
                COALESCE(SUM(net_sales), 0) as net_sales,
                COALESCE(SUM(net_cogs), 0) as total_cogs,
                COALESCE(SUM(gross_profit), 0) as total_gross_profit,
                CASE 
                    WHEN SUM(net_sales) > 0 
                    THEN ROUND((SUM(gross_profit) / SUM(net_sales)) * 100, 2)
                    ELSE 0.00
                END as overall_margin
            FROM ({$calculatedProfitSql}) as profit_data
            {$outerWhereSql}
        ";

        $summary = $db->fetchOne($summarySql, $params) ?: [
            'total_bills' => 0,
            'total_sales' => 0,
            'total_discount' => 0,
            'total_returns' => 0,
            'net_sales' => 0,
            'total_cogs' => 0,
            'total_gross_profit' => 0,
            'overall_margin' => 0
        ];

        $totalRecords = (int)$summary['total_bills'];

        // Sort configuration
        $sortMap = [
            'invoice_date' => 'profit_data.invoice_date',
            'invoice_number' => 'profit_data.invoice_number',
            'customer_name' => 'profit_data.customer_name',
            'total_items' => 'profit_data.total_items',
            'total_qty' => 'profit_data.total_qty',
            'gross_sales' => 'profit_data.gross_sales',
            'total_discount' => 'profit_data.total_discount',
            'sales_return_amount' => 'profit_data.sales_return_amount',
            'net_sales' => 'profit_data.net_sales',
            'net_cogs' => 'profit_data.net_cogs',
            'gross_profit' => 'profit_data.gross_profit',
            'profit_margin' => 'profit_data.profit_margin'
        ];

        $sortColumn = $sortMap[$f['sort']] ?? 'profit_data.invoice_date';
        $sortDir = ($f['direction'] === 'asc') ? 'ASC' : 'DESC';

        $dataSql = "SELECT profit_data.* FROM ({$calculatedProfitSql}) as profit_data {$outerWhereSql} ORDER BY {$sortColumn} {$sortDir}, profit_data.id DESC";

        if ($limit !== null && $page !== null) {
            $offset = ($page - 1) * $limit;
            $dataSql .= " LIMIT " . (int)$limit . " OFFSET " . (int)$offset;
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

    /**
     * Item-wise Profit Details of Selected Bill
     */
    public function profitInvoice(int $id): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        // 1. Fetch Sales Invoice Details
        $sale = $db->fetchOne(
            "SELECT s.*, c.customer_code, u.full_name as created_by_name 
             FROM `sales` s 
             LEFT JOIN `customers` c ON s.customer_id = c.id 
             LEFT JOIN `users` u ON s.created_by = u.id 
             WHERE s.id = :id AND s.company_id = :comp_id",
            ['id' => $id, 'comp_id' => $companyId]
        );

        if (!$sale) {
            $this->flash('danger', 'Sales invoice not found or unauthorized access.');
            $this->redirect('/reports/sales/profit');
            return;
        }

        // 2. Fetch Line Items with applicable cost rates
        $items = $db->fetchAll(
            "SELECT 
                si.*,
                COALESCE(i.code, '') as item_code,
                COALESCE(u.short_name, si.unit_name, 'PCS') as unit_short_name,
                CASE 
                    WHEN si.cost_rate > 0 THEN si.cost_rate 
                    ELSE COALESCE(NULLIF(i.purchase_rate, 0), 0) 
                END as effective_cost_rate
             FROM `sales_items` si
             LEFT JOIN `items` i ON si.item_id = i.id
             LEFT JOIN `units` u ON i.unit_id = u.id
             WHERE si.sale_id = :sale_id AND si.company_id = :comp_id
             ORDER BY si.id ASC",
            ['sale_id' => $id, 'comp_id' => $companyId]
        );

        // 3. Proportional Bill Discount Allocation
        $totalLineTaxable = 0.00;
        foreach ($items as $item) {
            $totalLineTaxable += (float)$item['taxable_amount'];
        }

        $billDiscount = (float)$sale['bill_discount_amount'];
        $allocatedSum = 0.00;

        $processedLines = [];
        $invoiceTotalCogs = 0.00;
        $invoiceTotalGrossProfit = 0.00;

        foreach ($items as $idx => $item) {
            $lineGross = (float)$item['quantity'] * (float)$item['rate'];
            $lineItemDiscount = (float)$item['discount_amount'];
            $lineTaxable = (float)$item['taxable_amount'];

            // Allocate bill discount proportionally
            $allocatedBillDiscount = 0.00;
            if ($billDiscount > 0 && $totalLineTaxable > 0) {
                if ($idx === count($items) - 1) {
                    // Last item gets the exact remaining rounding difference
                    $allocatedBillDiscount = round($billDiscount - $allocatedSum, 2);
                } else {
                    $allocatedBillDiscount = round($billDiscount * ($lineTaxable / $totalLineTaxable), 2);
                    $allocatedSum += $allocatedBillDiscount;
                }
            }

            $lineNetSales = round($lineTaxable - $allocatedBillDiscount, 2);
            $costRate = (float)$item['effective_cost_rate'];
            $lineCogs = round((float)$item['quantity'] * $costRate, 2);
            $lineGrossProfit = round($lineNetSales - $lineCogs, 2);
            $lineMargin = $lineNetSales > 0 ? round(($lineGrossProfit / $lineNetSales) * 100, 2) : 0.00;

            $invoiceTotalCogs += $lineCogs;
            $invoiceTotalGrossProfit += $lineGrossProfit;

            $processedLines[] = array_merge($item, [
                'line_gross' => $lineGross,
                'allocated_bill_discount' => $allocatedBillDiscount,
                'line_net_sales' => $lineNetSales,
                'cost_rate_applied' => $costRate,
                'line_cogs' => $lineCogs,
                'line_gross_profit' => $lineGrossProfit,
                'line_margin' => $lineMargin
            ]);
        }

        // 4. Sales Returns for this invoice
        $returns = $db->fetchAll(
            "SELECT sr.*, 
                    COALESCE((
                        SELECT SUM(sri.quantity * CASE WHEN si_sub.cost_rate > 0 THEN si_sub.cost_rate ELSE COALESCE(NULLIF(i_sub.purchase_rate, 0), 0) END)
                        FROM `sales_return_items` sri
                        LEFT JOIN `sales_items` si_sub ON si_sub.sale_id = :sale_id_sub AND si_sub.item_id = sri.item_id
                        LEFT JOIN `items` i_sub ON sri.item_id = i_sub.id
                        WHERE sri.sales_return_id = sr.id
                    ), 0) as return_cogs
             FROM `sales_returns` sr 
             WHERE sr.original_sale_id = :sale_id AND sr.company_id = :comp_id AND sr.status = 'active'
             ORDER BY sr.return_date ASC",
            ['sale_id' => $id, 'comp_id' => $companyId, 'sale_id_sub' => $id]
        );

        $totalReturnAmount = 0.00;
        $totalReturnCogs = 0.00;
        foreach ($returns as $ret) {
            $totalReturnAmount += (float)$ret['taxable_amount'];
            $totalReturnCogs += (float)$ret['return_cogs'];
        }

        $finalNetSales = round((float)$sale['taxable_amount'] - $totalReturnAmount, 2);
        $finalNetCogs = max(0, round($invoiceTotalCogs - $totalReturnCogs, 2));
        $finalGrossProfit = round($finalNetSales - $finalNetCogs, 2);
        $finalMargin = $finalNetSales > 0 ? round(($finalGrossProfit / $finalNetSales) * 100, 2) : 0.00;

        $returnQueryString = $this->request->input('return_query', '');

        $this->view('reports.sales.profit_invoice', [
            'pageTitle' => 'Item-wise Profit Details: ' . $sale['invoice_number'],
            'sale' => $sale,
            'lines' => $processedLines,
            'returns' => $returns,
            'totalReturnAmount' => $totalReturnAmount,
            'totalReturnCogs' => $totalReturnCogs,
            'finalNetSales' => $finalNetSales,
            'finalNetCogs' => $finalNetCogs,
            'finalGrossProfit' => $finalGrossProfit,
            'finalMargin' => $finalMargin,
            'returnQueryString' => $returnQueryString
        ]);
    }

    /**
     * Export Item-wise Profit Details for an Invoice to CSV
     */
    public function exportProfitInvoice(int $id): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $sale = $db->fetchOne(
            "SELECT s.*, c.customer_code, u.full_name as created_by_name 
             FROM `sales` s 
             LEFT JOIN `customers` c ON s.customer_id = c.id 
             LEFT JOIN `users` u ON s.created_by = u.id 
             WHERE s.id = :id AND s.company_id = :comp_id",
            ['id' => $id, 'comp_id' => $companyId]
        );

        if (!$sale) {
            $this->redirect('/reports/sales/profit');
            return;
        }

        $items = $db->fetchAll(
            "SELECT 
                si.*,
                COALESCE(i.code, '') as item_code,
                COALESCE(u.short_name, si.unit_name, 'PCS') as unit_short_name,
                CASE 
                    WHEN si.cost_rate > 0 THEN si.cost_rate 
                    ELSE COALESCE(NULLIF(i.purchase_rate, 0), 0) 
                END as effective_cost_rate
             FROM `sales_items` si
             LEFT JOIN `items` i ON si.item_id = i.id
             LEFT JOIN `units` u ON i.unit_id = u.id
             WHERE si.sale_id = :sale_id AND si.company_id = :comp_id
             ORDER BY si.id ASC",
            ['sale_id' => $id, 'comp_id' => $companyId]
        );

        $totalLineTaxable = 0.00;
        foreach ($items as $item) {
            $totalLineTaxable += (float)$item['taxable_amount'];
        }

        $billDiscount = (float)$sale['bill_discount_amount'];
        $allocatedSum = 0.00;

        $headers = [
            'Sl. No.',
            'Item Code',
            'Item Name',
            'Unit',
            'Quantity Sold',
            'Sales Rate (₹)',
            'Gross Sales (₹)',
            'Item Discount (₹)',
            'Allocated Bill Discount (₹)',
            'Net Sales (₹)',
            'Cost Rate (₹)',
            'Cost of Goods Sold (₹)',
            'Gross Profit (₹)',
            'Profit Margin (%)'
        ];

        $csvRows = [];
        $totGross = 0.00;
        $totItemDisc = 0.00;
        $totAllocDisc = 0.00;
        $totNet = 0.00;
        $totCogs = 0.00;
        $totProfit = 0.00;

        foreach ($items as $idx => $item) {
            $lineGross = (float)$item['quantity'] * (float)$item['rate'];
            $lineItemDiscount = (float)$item['discount_amount'];
            $lineTaxable = (float)$item['taxable_amount'];

            $allocatedBillDiscount = 0.00;
            if ($billDiscount > 0 && $totalLineTaxable > 0) {
                if ($idx === count($items) - 1) {
                    $allocatedBillDiscount = round($billDiscount - $allocatedSum, 2);
                } else {
                    $allocatedBillDiscount = round($billDiscount * ($lineTaxable / $totalLineTaxable), 2);
                    $allocatedSum += $allocatedBillDiscount;
                }
            }

            $lineNetSales = round($lineTaxable - $allocatedBillDiscount, 2);
            $costRate = (float)$item['effective_cost_rate'];
            $lineCogs = round((float)$item['quantity'] * $costRate, 2);
            $lineGrossProfit = round($lineNetSales - $lineCogs, 2);
            $lineMargin = $lineNetSales > 0 ? round(($lineGrossProfit / $lineNetSales) * 100, 2) : 0.00;

            $totGross += $lineGross;
            $totItemDisc += $lineItemDiscount;
            $totAllocDisc += $allocatedBillDiscount;
            $totNet += $lineNetSales;
            $totCogs += $lineCogs;
            $totProfit += $lineGrossProfit;

            $csvRows[] = [
                $idx + 1,
                $item['item_code'] ?: '-',
                $item['item_name'],
                $item['unit_short_name'] ?: 'PCS',
                number_format((float)$item['quantity'], 3, '.', ''),
                number_format((float)$item['rate'], 2, '.', ''),
                number_format($lineGross, 2, '.', ''),
                number_format($lineItemDiscount, 2, '.', ''),
                number_format($allocatedBillDiscount, 2, '.', ''),
                number_format($lineNetSales, 2, '.', ''),
                number_format($costRate, 2, '.', ''),
                number_format($lineCogs, 2, '.', ''),
                number_format($lineGrossProfit, 2, '.', ''),
                number_format($lineMargin, 2, '.', '') . '%'
            ];
        }

        $overallMargin = $totNet > 0 ? round(($totProfit / $totNet) * 100, 2) : 0.00;

        $summaryRow = [
            '', 'TOTAL', '', '', '', '',
            number_format($totGross, 2, '.', ''),
            number_format($totItemDisc, 2, '.', ''),
            number_format($totAllocDisc, 2, '.', ''),
            number_format($totNet, 2, '.', ''),
            '',
            number_format($totCogs, 2, '.', ''),
            number_format($totProfit, 2, '.', ''),
            number_format($overallMargin, 2, '.', '') . '%'
        ];

        ExportEngine::exportCsv('profit_details_' . $sale['invoice_number'] . '_' . date('Ymd'), $headers, $csvRows, $summaryRow);
    }
}
