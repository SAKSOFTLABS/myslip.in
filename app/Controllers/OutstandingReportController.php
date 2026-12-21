<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Customer;
use App\Models\Vendor;
use App\Services\ExportEngine;
use App\Services\PermissionService;

/**
 * OutstandingReportController
 *
 * Displays unpaid and partially paid vouchers using the authoritative
 * `sales` and `purchases` balances (grand_total, paid_amount, balance_amount, payment_status):
 *  1. Amount Receivable (Customers — Sales Vouchers)
 *  2. Amount Payable (Suppliers — Purchase Vouchers)
 */
class OutstandingReportController extends Controller
{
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
                case 'this_week':
                    $fromDate = date('Y-m-d', strtotime('monday this week'));
                    $toDate = date('Y-m-d');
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
    // 1. AMOUNT RECEIVABLE (CUSTOMERS — UNPAID & PARTIALLY PAID SALES VOUCHERS)
    // =========================================================================

    public function receivable(): void
    {
        $companyId = (int)Session::getCompanyId();
        $filters = $this->captureFilters('receivable');
        $perPage = $this->resolvePerPage();
        $page = max(1, (int)$this->request->input('page', 1));

        $dataset = $this->buildReceivableDataset($companyId, $filters, $perPage, $page);

        $customers = (new Customer())->all(['status' => 'active'], 'name ASC');
        $restrictions = PermissionService::getRestrictions();
        if (!empty($restrictions['allowed_customer_ids'])) {
            $allowed = array_map('intval', $restrictions['allowed_customer_ids']);
            $customers = array_values(array_filter($customers, static fn($c) => in_array((int)$c['id'], $allowed, true)));
        }

        $this->view('reports.outstanding.index', [
            'pageTitle' => 'Amount Receivable — Outstanding Report',
            'mode' => 'receivable',
            'summary' => $dataset['summary'],
            'rows' => $dataset['rows'],
            'totalRecords' => $dataset['totalRecords'],
            'totalPages' => $dataset['totalPages'],
            'currentPage' => $page,
            'perPage' => $perPage,
            'parties' => $customers,
            'filters' => $filters,
            'canExport' => can_any(['reports.export_sales', 'sales.export', 'reports.export']),
        ]);
    }

    public function exportReceivable(): void
    {
        $companyId = (int)Session::getCompanyId();
        $filters = $this->captureFilters('receivable');
        $dataset = $this->buildReceivableDataset($companyId, $filters, null, null);

        $headers = [
            'Sl. No.',
            'Voucher Number',
            'Date',
            'Due Date',
            'Customer Name',
            'Mobile',
            'Voucher Amount (₹)',
            'Paid Amount (₹)',
            'Outstanding Amount (₹)',
            'Payment Status',
        ];

        $csvRows = [];
        foreach ($dataset['rows'] as $idx => $r) {
            $csvRows[] = [
                $idx + 1,
                $r['voucher_number'],
                formatDate($r['voucher_date']),
                !empty($r['due_date']) ? formatDate($r['due_date']) : '-',
                $r['party_name'],
                $r['party_mobile'] ?: '-',
                number_format((float)$r['voucher_amount'], 2, '.', ''),
                number_format((float)$r['paid_amount'], 2, '.', ''),
                number_format((float)$r['outstanding_amount'], 2, '.', ''),
                ucfirst((string)$r['payment_status']),
            ];
        }

        $s = $dataset['summary'];
        $summaryRow = [
            '', 'TOTAL', '', '', '', '',
            number_format((float)$s['total_voucher_amount'], 2, '.', ''),
            number_format((float)$s['total_paid_amount'], 2, '.', ''),
            number_format((float)$s['total_outstanding'], 2, '.', ''),
            '',
        ];

        ExportEngine::exportCsv('amount_receivable_report_' . date('Ymd_His'), $headers, $csvRows, $summaryRow);
    }

    // =========================================================================
    // 2. AMOUNT PAYABLE (SUPPLIERS — UNPAID & PARTIALLY PAID PURCHASE VOUCHERS)
    // =========================================================================

    public function payable(): void
    {
        $companyId = (int)Session::getCompanyId();
        $filters = $this->captureFilters('payable');
        $perPage = $this->resolvePerPage();
        $page = max(1, (int)$this->request->input('page', 1));

        $dataset = $this->buildPayableDataset($companyId, $filters, $perPage, $page);
        $vendors = (new Vendor())->all(['status' => 'active'], 'name ASC');

        $this->view('reports.outstanding.index', [
            'pageTitle' => 'Amount Payable — Outstanding Report',
            'mode' => 'payable',
            'summary' => $dataset['summary'],
            'rows' => $dataset['rows'],
            'totalRecords' => $dataset['totalRecords'],
            'totalPages' => $dataset['totalPages'],
            'currentPage' => $page,
            'perPage' => $perPage,
            'parties' => $vendors,
            'filters' => $filters,
            'canExport' => can_any(['reports.export_purchases', 'purchases.export', 'reports.export']),
        ]);
    }

    public function exportPayable(): void
    {
        $companyId = (int)Session::getCompanyId();
        $filters = $this->captureFilters('payable');
        $dataset = $this->buildPayableDataset($companyId, $filters, null, null);

        $headers = [
            'Sl. No.',
            'Voucher Number',
            'Supplier Invoice No',
            'Date',
            'Due Date',
            'Supplier Name',
            'Mobile',
            'Voucher Amount (₹)',
            'Paid Amount (₹)',
            'Outstanding Amount (₹)',
            'Payment Status',
        ];

        $csvRows = [];
        foreach ($dataset['rows'] as $idx => $r) {
            $csvRows[] = [
                $idx + 1,
                $r['voucher_number'],
                $r['reference_no'] ?: '-',
                formatDate($r['voucher_date']),
                !empty($r['due_date']) ? formatDate($r['due_date']) : '-',
                $r['party_name'],
                $r['party_mobile'] ?: '-',
                number_format((float)$r['voucher_amount'], 2, '.', ''),
                number_format((float)$r['paid_amount'], 2, '.', ''),
                number_format((float)$r['outstanding_amount'], 2, '.', ''),
                ucfirst((string)$r['payment_status']),
            ];
        }

        $s = $dataset['summary'];
        $summaryRow = [
            '', 'TOTAL', '', '', '', '', '',
            number_format((float)$s['total_voucher_amount'], 2, '.', ''),
            number_format((float)$s['total_paid_amount'], 2, '.', ''),
            number_format((float)$s['total_outstanding'], 2, '.', ''),
            '',
        ];

        ExportEngine::exportCsv('amount_payable_report_' . date('Ymd_His'), $headers, $csvRows, $summaryRow);
    }

    // =========================================================================
    // DATASET BUILDERS (STRICTLY REUSING EXISTING SALES / PURCHASES BALANCES)
    // =========================================================================

    private function captureFilters(string $mode): array
    {
        $datePreset = trim((string)$this->request->input('date_preset', ''));
        [$fromDate, $toDate] = $this->resolveDatePreset(
            $datePreset,
            $this->request->input('from_date'),
            $this->request->input('to_date')
        );

        $partyParam = $mode === 'receivable' ? 'customer_id' : 'vendor_id';
        $partyId = (int)$this->request->input($partyParam, $this->request->input('party_id', 0));
        $paymentStatus = strtolower(trim((string)$this->request->input('payment_status', 'all')));
        if (!in_array($paymentStatus, ['all', 'unpaid', 'partial', 'overdue'], true)) {
            $paymentStatus = 'all';
        }

        $sort = trim((string)$this->request->input('sort', 'voucher_date'));
        $direction = strtolower(trim((string)$this->request->input('direction', 'desc'))) === 'asc' ? 'asc' : 'desc';

        return [
            'date_preset' => $datePreset,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'party_id' => $partyId,
            'payment_status' => $paymentStatus,
            'search' => trim((string)$this->request->input('search', '')),
            'sort' => $sort,
            'direction' => $direction,
        ];
    }

    private function resolvePerPage(): int
    {
        $perPage = (int)$this->request->input('per_page', 25);
        return in_array($perPage, [25, 50, 100], true) ? $perPage : 25;
    }

    private function buildReceivableDataset(int $companyId, array $f, ?int $limit = 25, ?int $page = 1): array
    {
        $db = Database::getInstance();
        $params = ['comp_id' => $companyId];

        // Core rule: only active Sales vouchers with unpaid or partially paid outstanding balance > 0
        $where = "s.company_id = :comp_id AND s.status = 'active' AND s.balance_amount > 0 AND s.payment_status IN ('unpaid', 'partial')";

        // Enforce RBAC record scope & customer assignment restrictions
        $restrictions = PermissionService::getRestrictions();
        if (($restrictions['record_scope'] ?? 'all') === 'own') {
            $where .= " AND s.created_by = :own_uid";
            $params['own_uid'] = (int)Session::getUserId();
        }
        if (!empty($restrictions['allowed_customer_ids']) && is_array($restrictions['allowed_customer_ids'])) {
            $phs = [];
            foreach (array_values($restrictions['allowed_customer_ids']) as $i => $cid) {
                $k = "acust_{$i}";
                $phs[] = ":{$k}";
                $params[$k] = (int)$cid;
            }
            if (!empty($phs)) {
                $where .= " AND s.customer_id IN (" . implode(',', $phs) . ")";
            }
        }

        if (!empty($f['from_date'])) {
            $where .= " AND s.invoice_date >= :from_date";
            $params['from_date'] = $f['from_date'];
        }
        if (!empty($f['to_date'])) {
            $where .= " AND s.invoice_date <= :to_date";
            $params['to_date'] = $f['to_date'];
        }
        if (!empty($f['party_id'])) {
            $where .= " AND s.customer_id = :party_id";
            $params['party_id'] = (int)$f['party_id'];
        }
        if ($f['payment_status'] === 'unpaid' || $f['payment_status'] === 'partial') {
            $where .= " AND s.payment_status = :pstatus";
            $params['pstatus'] = $f['payment_status'];
        } elseif ($f['payment_status'] === 'overdue') {
            $where .= " AND s.due_date IS NOT NULL AND s.due_date < CURDATE()";
        }
        if (!empty($f['search'])) {
            $like = "%{$f['search']}%";
            $where .= " AND (s.invoice_number LIKE :s1 OR s.customer_name LIKE :s2 OR COALESCE(s.customer_mobile, c.mobile, '') LIKE :s3 OR COALESCE(s.reference_no, '') LIKE :s4)";
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
            $params['s4'] = $like;
        }

        $fromJoin = "FROM `sales` s LEFT JOIN `customers` c ON s.customer_id = c.id WHERE {$where}";

        $summaryRow = $db->fetchOne(
            "SELECT
                COUNT(*) AS total_vouchers,
                COUNT(DISTINCT s.customer_id) AS total_parties,
                COALESCE(SUM(s.grand_total), 0) AS total_voucher_amount,
                COALESCE(SUM(s.paid_amount), 0) AS total_paid_amount,
                COALESCE(SUM(s.balance_amount), 0) AS total_outstanding,
                SUM(CASE WHEN s.payment_status = 'unpaid' THEN 1 ELSE 0 END) AS unpaid_count,
                COALESCE(SUM(CASE WHEN s.payment_status = 'unpaid' THEN s.balance_amount ELSE 0 END), 0) AS unpaid_amount,
                SUM(CASE WHEN s.payment_status = 'partial' THEN 1 ELSE 0 END) AS partial_count,
                COALESCE(SUM(CASE WHEN s.payment_status = 'partial' THEN s.balance_amount ELSE 0 END), 0) AS partial_amount,
                SUM(CASE WHEN s.due_date IS NOT NULL AND s.due_date < CURDATE() THEN 1 ELSE 0 END) AS overdue_count,
                COALESCE(SUM(CASE WHEN s.due_date IS NOT NULL AND s.due_date < CURDATE() THEN s.balance_amount ELSE 0 END), 0) AS overdue_amount
             {$fromJoin}",
            $params
        ) ?: [];

        $totalRecords = (int)($summaryRow['total_vouchers'] ?? 0);
        $totalPages = $limit ? max(1, (int)ceil($totalRecords / $limit)) : 1;

        $sortMap = [
            'voucher_number' => 's.invoice_number',
            'voucher_date' => 's.invoice_date',
            'due_date' => 's.due_date',
            'party_name' => 's.customer_name',
            'voucher_amount' => 's.grand_total',
            'paid_amount' => 's.paid_amount',
            'outstanding_amount' => 's.balance_amount',
            'payment_status' => 's.payment_status',
        ];
        $sortCol = $sortMap[$f['sort'] ?? 'voucher_date'] ?? 's.invoice_date';
        $sortDir = strtoupper($f['direction'] ?? 'desc') === 'ASC' ? 'ASC' : 'DESC';

        $sql = "SELECT
                    s.id,
                    s.invoice_number AS voucher_number,
                    s.invoice_date AS voucher_date,
                    s.due_date,
                    s.customer_id AS party_id,
                    s.customer_name AS party_name,
                    COALESCE(NULLIF(s.customer_mobile, ''), c.mobile, '') AS party_mobile,
                    s.reference_no,
                    s.grand_total AS voucher_amount,
                    s.paid_amount,
                    s.balance_amount AS outstanding_amount,
                    s.payment_status,
                    CASE WHEN s.due_date IS NOT NULL AND s.due_date < CURDATE() THEN DATEDIFF(CURDATE(), s.due_date) ELSE 0 END AS overdue_days
                {$fromJoin}
                ORDER BY {$sortCol} {$sortDir}, s.id {$sortDir}";

        if ($limit !== null) {
            $offset = max(0, (($page ?? 1) - 1) * $limit);
            $sql .= " LIMIT {$limit} OFFSET {$offset}";
        }

        $rows = $db->fetchAll($sql, $params);

        return [
            'summary' => $this->normalizeSummary($summaryRow),
            'rows' => $rows,
            'totalRecords' => $totalRecords,
            'totalPages' => $totalPages,
        ];
    }

    private function buildPayableDataset(int $companyId, array $f, ?int $limit = 25, ?int $page = 1): array
    {
        $db = Database::getInstance();
        $params = ['comp_id' => $companyId];

        // Core rule: only active Purchase vouchers with unpaid or partially paid outstanding balance > 0
        $where = "p.company_id = :comp_id AND p.status = 'active' AND p.balance_amount > 0 AND p.payment_status IN ('unpaid', 'partial')";

        if (PermissionService::isOwnRecordsOnly()) {
            $where .= " AND p.created_by = :own_uid";
            $params['own_uid'] = (int)Session::getUserId();
        }

        if (!empty($f['from_date'])) {
            $where .= " AND p.purchase_date >= :from_date";
            $params['from_date'] = $f['from_date'];
        }
        if (!empty($f['to_date'])) {
            $where .= " AND p.purchase_date <= :to_date";
            $params['to_date'] = $f['to_date'];
        }
        if (!empty($f['party_id'])) {
            $where .= " AND p.vendor_id = :party_id";
            $params['party_id'] = (int)$f['party_id'];
        }
        if ($f['payment_status'] === 'unpaid' || $f['payment_status'] === 'partial') {
            $where .= " AND p.payment_status = :pstatus";
            $params['pstatus'] = $f['payment_status'];
        } elseif ($f['payment_status'] === 'overdue') {
            $where .= " AND p.due_date IS NOT NULL AND p.due_date < CURDATE()";
        }
        if (!empty($f['search'])) {
            $like = "%{$f['search']}%";
            $where .= " AND (p.purchase_number LIKE :s1 OR COALESCE(p.supplier_invoice_number, '') LIKE :s2 OR p.vendor_name LIKE :s3 OR COALESCE(v.mobile, '') LIKE :s4)";
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
            $params['s4'] = $like;
        }

        $fromJoin = "FROM `purchases` p LEFT JOIN `vendors` v ON p.vendor_id = v.id WHERE {$where}";

        $summaryRow = $db->fetchOne(
            "SELECT
                COUNT(*) AS total_vouchers,
                COUNT(DISTINCT p.vendor_id) AS total_parties,
                COALESCE(SUM(p.grand_total), 0) AS total_voucher_amount,
                COALESCE(SUM(p.paid_amount), 0) AS total_paid_amount,
                COALESCE(SUM(p.balance_amount), 0) AS total_outstanding,
                SUM(CASE WHEN p.payment_status = 'unpaid' THEN 1 ELSE 0 END) AS unpaid_count,
                COALESCE(SUM(CASE WHEN p.payment_status = 'unpaid' THEN p.balance_amount ELSE 0 END), 0) AS unpaid_amount,
                SUM(CASE WHEN p.payment_status = 'partial' THEN 1 ELSE 0 END) AS partial_count,
                COALESCE(SUM(CASE WHEN p.payment_status = 'partial' THEN p.balance_amount ELSE 0 END), 0) AS partial_amount,
                SUM(CASE WHEN p.due_date IS NOT NULL AND p.due_date < CURDATE() THEN 1 ELSE 0 END) AS overdue_count,
                COALESCE(SUM(CASE WHEN p.due_date IS NOT NULL AND p.due_date < CURDATE() THEN p.balance_amount ELSE 0 END), 0) AS overdue_amount
             {$fromJoin}",
            $params
        ) ?: [];

        $totalRecords = (int)($summaryRow['total_vouchers'] ?? 0);
        $totalPages = $limit ? max(1, (int)ceil($totalRecords / $limit)) : 1;

        $sortMap = [
            'voucher_number' => 'p.purchase_number',
            'voucher_date' => 'p.purchase_date',
            'due_date' => 'p.due_date',
            'party_name' => 'p.vendor_name',
            'voucher_amount' => 'p.grand_total',
            'paid_amount' => 'p.paid_amount',
            'outstanding_amount' => 'p.balance_amount',
            'payment_status' => 'p.payment_status',
        ];
        $sortCol = $sortMap[$f['sort'] ?? 'voucher_date'] ?? 'p.purchase_date';
        $sortDir = strtoupper($f['direction'] ?? 'desc') === 'ASC' ? 'ASC' : 'DESC';

        $sql = "SELECT
                    p.id,
                    p.purchase_number AS voucher_number,
                    p.purchase_date AS voucher_date,
                    p.due_date,
                    p.vendor_id AS party_id,
                    p.vendor_name AS party_name,
                    COALESCE(v.mobile, '') AS party_mobile,
                    p.supplier_invoice_number AS reference_no,
                    p.grand_total AS voucher_amount,
                    p.paid_amount,
                    p.balance_amount AS outstanding_amount,
                    p.payment_status,
                    CASE WHEN p.due_date IS NOT NULL AND p.due_date < CURDATE() THEN DATEDIFF(CURDATE(), p.due_date) ELSE 0 END AS overdue_days
                {$fromJoin}
                ORDER BY {$sortCol} {$sortDir}, p.id {$sortDir}";

        if ($limit !== null) {
            $offset = max(0, (($page ?? 1) - 1) * $limit);
            $sql .= " LIMIT {$limit} OFFSET {$offset}";
        }

        $rows = $db->fetchAll($sql, $params);

        return [
            'summary' => $this->normalizeSummary($summaryRow),
            'rows' => $rows,
            'totalRecords' => $totalRecords,
            'totalPages' => $totalPages,
        ];
    }

    private function normalizeSummary(array $row): array
    {
        return [
            'total_vouchers' => (int)($row['total_vouchers'] ?? 0),
            'total_parties' => (int)($row['total_parties'] ?? 0),
            'total_voucher_amount' => round((float)($row['total_voucher_amount'] ?? 0), 2),
            'total_paid_amount' => round((float)($row['total_paid_amount'] ?? 0), 2),
            'total_outstanding' => round((float)($row['total_outstanding'] ?? 0), 2),
            'unpaid_count' => (int)($row['unpaid_count'] ?? 0),
            'unpaid_amount' => round((float)($row['unpaid_amount'] ?? 0), 2),
            'partial_count' => (int)($row['partial_count'] ?? 0),
            'partial_amount' => round((float)($row['partial_amount'] ?? 0), 2),
            'overdue_count' => (int)($row['overdue_count'] ?? 0),
            'overdue_amount' => round((float)($row['overdue_amount'] ?? 0), 2),
        ];
    }
}
