<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Services\ExportEngine;
use App\Services\PermissionService;
use App\Services\SettlementEngine;

/**
 * OutstandingReportController
 *
 * Party-wise Outstanding Summary + Party Transaction Drill-Down for:
 *  1. Amount Receivable (Customers with net outstanding > 0)
 *  2. Amount Payable (Suppliers with net outstanding > 0)
 *
 * Reconciles 100% with Supplier/Customer Ledgers, Party Detail Drill-Down,
 * and Dashboard Payable/Receivable KPIs via SettlementEngine.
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
                    $sessStart = Session::getFinancialYearStart();
                    $sessEnd = Session::getFinancialYearEnd();
                    if ($sessStart && $sessEnd) {
                        $fromDate = $sessStart;
                        $toDate = $sessEnd;
                    } else {
                        $fyStart = ($m >= 4) ? $y : ($y - 1);
                        $fromDate = "{$fyStart}-04-01";
                        $toDate = ($fyStart + 1) . "-03-31";
                    }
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
            $fromDate = parseDateToDb($rawFrom) ?: (Session::getFinancialYearStart() ?: '');
            $toDate = parseDateToDb($rawTo) ?: (Session::getFinancialYearEnd() ?: '');
        }

        // Guard inverted range
        if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        return [$fromDate, $toDate];
    }

    private function captureFilters(string $mode): array
    {
        $datePreset = trim((string)$this->request->input('date_preset', ''));
        [$fromDate, $toDate] = $this->resolveDatePreset(
            $datePreset,
            $this->request->input('from_date'),
            $this->request->input('to_date')
        );

        $sort = trim((string)$this->request->input('sort', 'total_outstanding'));
        if (!in_array($sort, ['party_name', 'total_outstanding'], true)) {
            $sort = 'total_outstanding';
        }
        $direction = strtolower(trim((string)$this->request->input('direction', 'desc'))) === 'asc' ? 'asc' : 'desc';

        $filters = [
            'date_preset' => $datePreset,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'search' => trim((string)$this->request->input('search', '')),
            'sort' => $sort,
            'direction' => $direction,
        ];

        // Apply RBAC scoping consistently
        $restrictions = PermissionService::getRestrictions();
        if (($restrictions['record_scope'] ?? 'all') === 'own') {
            $filters['own_user_id'] = (int)Session::getUserId();
        }
        if ($mode === 'receivable' && !empty($restrictions['allowed_customer_ids']) && is_array($restrictions['allowed_customer_ids'])) {
            $filters['allowed_party_ids'] = array_map('intval', $restrictions['allowed_customer_ids']);
        }

        return $filters;
    }

    private function resolvePerPage(): int
    {
        $perPage = (int)$this->request->input('per_page', 25);
        return in_array($perPage, [25, 50, 100], true) ? $perPage : 25;
    }

    // =========================================================================
    // 1. AMOUNT RECEIVABLE — PARTY-WISE SUMMARY + DRILL-DOWN + EXPORTS
    // =========================================================================

    public function receivable(): void
    {
        $companyId = (int)Session::getCompanyId();
        $filters = $this->captureFilters('receivable');
        $perPage = $this->resolvePerPage();
        $page = max(1, (int)$this->request->input('page', 1));

        $dataset = SettlementEngine::getPartyOutstandingSummary($companyId, 'receivable', $filters);
        $allRows = $dataset['rows'];
        $totalRecords = count($allRows);
        $totalPages = max(1, (int)ceil($totalRecords / $perPage));
        $page = min($page, $totalPages);
        $rows = array_slice($allRows, ($page - 1) * $perPage, $perPage);

        $this->view('reports.outstanding.index', [
            'pageTitle' => 'Amount Receivable — Outstanding Report',
            'mode' => 'receivable',
            'summary' => $dataset['summary'],
            'rows' => $rows,
            'totalRecords' => $totalRecords,
            'totalPages' => $totalPages,
            'currentPage' => $page,
            'perPage' => $perPage,
            'filters' => $filters,
            'canExport' => can_any(['reports.export_sales', 'sales.export', 'reports.export']),
        ]);
    }

    public function exportReceivable(): void
    {
        $companyId = (int)Session::getCompanyId();
        $filters = $this->captureFilters('receivable');
        $dataset = SettlementEngine::getPartyOutstandingSummary($companyId, 'receivable', $filters);

        $headers = [
            'Sl. No.',
            'Customer Name',
            'Total Outstanding Amount (₹)',
        ];

        $csvRows = [];
        foreach ($dataset['rows'] as $idx => $r) {
            $csvRows[] = [
                $idx + 1,
                $r['party_name'],
                number_format((float)$r['total_outstanding'], 2, '.', ''),
            ];
        }

        $summaryRow = [
            '',
            'TOTAL OUTSTANDING RECEIVABLE (' . (int)$dataset['summary']['total_parties'] . ' Customer(s))',
            number_format((float)$dataset['summary']['total_outstanding'], 2, '.', ''),
        ];

        ExportEngine::exportCsv('amount_receivable_party_summary_' . date('Ymd_His'), $headers, $csvRows, $summaryRow);
    }

    public function receivableParty(int $id): void
    {
        $companyId = (int)Session::getCompanyId();
        if (!PermissionService::canAccessCustomer($id)) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You are not assigned to access this customer.');
            return;
        }

        $filters = $this->captureFilters('receivable');
        $detail = SettlementEngine::getPartyOutstandingDetail($companyId, 'receivable', $id, $filters);

        if (!$detail) {
            $this->flash('danger', 'Customer not found.');
            $this->redirect('/reports/outstanding/receivable');
            return;
        }

        $this->view('reports.outstanding.detail', [
            'pageTitle' => $detail['party']['name'] . ' — Receivable Details',
            'mode' => 'receivable',
            'detail' => $detail,
            'filters' => $filters,
            'canExport' => can_any(['reports.export_sales', 'sales.export', 'reports.export']),
            'canViewLedger' => can('customers.view_ledger'),
        ]);
    }

    public function exportReceivableParty(int $id): void
    {
        $companyId = (int)Session::getCompanyId();
        if (!PermissionService::canAccessCustomer($id)) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You are not assigned to access this customer.');
            return;
        }

        $filters = $this->captureFilters('receivable');
        $detail = SettlementEngine::getPartyOutstandingDetail($companyId, 'receivable', $id, $filters);
        if (!$detail) {
            $this->redirect('/reports/outstanding/receivable');
            return;
        }

        $this->exportPartyDetailCsv('receivable', $detail);
    }

    // =========================================================================
    // 2. AMOUNT PAYABLE — PARTY-WISE SUMMARY + DRILL-DOWN + EXPORTS
    // =========================================================================

    public function payable(): void
    {
        $companyId = (int)Session::getCompanyId();
        $filters = $this->captureFilters('payable');
        $perPage = $this->resolvePerPage();
        $page = max(1, (int)$this->request->input('page', 1));

        $dataset = SettlementEngine::getPartyOutstandingSummary($companyId, 'payable', $filters);
        $allRows = $dataset['rows'];
        $totalRecords = count($allRows);
        $totalPages = max(1, (int)ceil($totalRecords / $perPage));
        $page = min($page, $totalPages);
        $rows = array_slice($allRows, ($page - 1) * $perPage, $perPage);

        $this->view('reports.outstanding.index', [
            'pageTitle' => 'Amount Payable — Outstanding Report',
            'mode' => 'payable',
            'summary' => $dataset['summary'],
            'rows' => $rows,
            'totalRecords' => $totalRecords,
            'totalPages' => $totalPages,
            'currentPage' => $page,
            'perPage' => $perPage,
            'filters' => $filters,
            'canExport' => can_any(['reports.export_purchases', 'purchases.export', 'reports.export']),
        ]);
    }

    public function exportPayable(): void
    {
        $companyId = (int)Session::getCompanyId();
        $filters = $this->captureFilters('payable');
        $dataset = SettlementEngine::getPartyOutstandingSummary($companyId, 'payable', $filters);

        $headers = [
            'Sl. No.',
            'Supplier Name',
            'Total Outstanding Amount (₹)',
        ];

        $csvRows = [];
        foreach ($dataset['rows'] as $idx => $r) {
            $csvRows[] = [
                $idx + 1,
                $r['party_name'],
                number_format((float)$r['total_outstanding'], 2, '.', ''),
            ];
        }

        $summaryRow = [
            '',
            'TOTAL OUTSTANDING PAYABLE (' . (int)$dataset['summary']['total_parties'] . ' Supplier(s))',
            number_format((float)$dataset['summary']['total_outstanding'], 2, '.', ''),
        ];

        ExportEngine::exportCsv('amount_payable_party_summary_' . date('Ymd_His'), $headers, $csvRows, $summaryRow);
    }

    public function payableParty(int $id): void
    {
        $companyId = (int)Session::getCompanyId();
        $filters = $this->captureFilters('payable');
        $detail = SettlementEngine::getPartyOutstandingDetail($companyId, 'payable', $id, $filters);

        if (!$detail) {
            $this->flash('danger', 'Supplier not found.');
            $this->redirect('/reports/outstanding/payable');
            return;
        }

        $this->view('reports.outstanding.detail', [
            'pageTitle' => $detail['party']['name'] . ' — Payable Details',
            'mode' => 'payable',
            'detail' => $detail,
            'filters' => $filters,
            'canExport' => can_any(['reports.export_purchases', 'purchases.export', 'reports.export']),
            'canViewLedger' => can('vendors.view_ledger'),
        ]);
    }

    public function exportPayableParty(int $id): void
    {
        $companyId = (int)Session::getCompanyId();
        $filters = $this->captureFilters('payable');
        $detail = SettlementEngine::getPartyOutstandingDetail($companyId, 'payable', $id, $filters);
        if (!$detail) {
            $this->redirect('/reports/outstanding/payable');
            return;
        }

        $this->exportPartyDetailCsv('payable', $detail);
    }

    private function exportPartyDetailCsv(string $mode, array $detail): void
    {
        $isReceivable = ($mode === 'receivable');
        $party = $detail['party'];
        $s = $detail['summary'];

        $headers = [
            'Section',
            'Date',
            'Voucher Type',
            'Voucher Number',
            'Reference / Mode',
            'Voucher Amount (₹)',
            'Paid / Adjusted (₹)',
            'Outstanding / Running Balance (₹)',
            'Payment Status',
        ];

        $csvRows = [];

        // Opening Balance Row
        $csvRows[] = [
            'Opening',
            '-',
            'Opening Outstanding',
            '-',
            $party['name'],
            number_format(max(0.0, (float)$s['opening_outstanding']), 2, '.', ''),
            number_format(max(0.0, -(float)$s['opening_outstanding']), 2, '.', ''),
            number_format((float)$s['opening_outstanding'], 2, '.', ''),
            (float)$s['opening_outstanding'] > 0.005 ? 'Opening Due' : ((float)$s['opening_outstanding'] < -0.005 ? 'Advance' : 'Zero'),
        ];

        // Voucher Breakdown Rows
        foreach ($detail['vouchers'] as $v) {
            $csvRows[] = [
                $isReceivable ? 'Sales Voucher' : 'Purchase Voucher',
                formatDate($v['voucher_date']),
                $isReceivable ? 'Sales Invoice' : 'Purchase Bill',
                $v['voucher_number'],
                $v['reference_no'] ?: strtoupper((string)$v['payment_mode']),
                number_format((float)$v['voucher_amount'], 2, '.', ''),
                number_format((float)$v['paid_amount'], 2, '.', ''),
                number_format((float)$v['outstanding_amount'], 2, '.', ''),
                ucfirst((string)$v['payment_status']),
            ];
        }

        // Payment / Receipt Entries
        foreach ($detail['payments'] as $p) {
            $csvRows[] = [
                $isReceivable ? 'Receipt Entry' : 'Payment Entry',
                formatDate($p['voucher_date']),
                $isReceivable ? 'Receipt Voucher' : 'Payment Voucher',
                $p['voucher_number'],
                trim(strtoupper((string)$p['payment_mode']) . ($p['reference_number'] !== '' ? ' / ' . $p['reference_number'] : '')),
                '0.00',
                number_format((float)$p['amount'], 2, '.', ''),
                '-',
                'Settled',
            ];
        }

        // Return Entries (if any)
        foreach ($detail['returns'] as $r) {
            $csvRows[] = [
                $isReceivable ? 'Sales Return' : 'Purchase Return',
                formatDate($r['voucher_date']),
                $isReceivable ? 'Credit Note' : 'Debit Note',
                $r['voucher_number'],
                $r['reason'] ?: '-',
                '0.00',
                number_format((float)$r['amount'], 2, '.', ''),
                '-',
                'Adjusted',
            ];
        }

        $summaryRow = [
            'CLOSING',
            '',
            'NET OUTSTANDING BALANCE',
            '',
            $party['name'],
            number_format((float)$s['period_billed'], 2, '.', ''),
            number_format((float)$s['period_paid'] + (float)$s['period_returns'], 2, '.', ''),
            number_format((float)$s['closing_outstanding'], 2, '.', ''),
            (float)$s['closing_outstanding'] > 0.005 ? ($isReceivable ? 'Receivable' : 'Payable') : 'Settled',
        ];

        $slug = preg_replace('/[^a-zA-Z0-9]+/', '_', strtolower((string)$party['name']));
        $prefix = $isReceivable ? 'receivable_detail_' : 'payable_detail_';
        ExportEngine::exportCsv($prefix . trim($slug, '_') . '_' . date('Ymd_His'), $headers, $csvRows, $summaryRow);
    }
}
