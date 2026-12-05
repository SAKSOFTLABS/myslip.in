<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Services\AccountingReportService;
use App\Services\ExportEngine;

/**
 * Complete Accounts Reports Controller
 *
 * Handles:
 *  1. Cash Book
 *  2. Bank Book
 *  3. Day Book
 *  4. General Ledger
 *  5. Profit & Loss Account
 *  6. Trial Balance
 *  7. Balance Sheet
 */
class AccountingReportController extends Controller
{
    private AccountingReportService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new AccountingReportService();
    }

    private function buildExportMeta(array $company, string $reportTitle, string $periodText, array $extra = []): array
    {
        $meta = [
            'Company: ' . ($company['company_name'] ?? Session::get('company_name', 'MYSLIP')),
        ];
        if (!empty($company['gst_enabled']) && !empty($company['gstin'])) {
            $meta[] = 'GSTIN: ' . $company['gstin'];
        }
        $meta[] = 'Report: ' . $reportTitle;
        $meta[] = 'Period: ' . $periodText;
        foreach ($extra as $line) {
            if ($line !== '') {
                $meta[] = $line;
            }
        }
        $meta[] = 'Generated: ' . date('d-m-Y h:i A');
        return $meta;
    }

    private function fmtBalanceLabel(float $signedAmount): string
    {
        if (abs($signedAmount) < 0.005) {
            return '0.00';
        }
        return number_format(abs($signedAmount), 2, '.', '') . ($signedAmount >= 0 ? ' Dr' : ' Cr');
    }

    // =========================================================================
    // 1. CASH BOOK
    // =========================================================================

    public function cashBook(): void
    {
        $companyId = Session::getCompanyId();
        $company = $this->service->getCompanyProfile($companyId);
        $export = strtolower(trim((string)$this->request->input('export', '')));

        $filters = [
            'from_date' => $this->request->input('from_date') ?: $this->request->input('start_date'),
            'to_date' => $this->request->input('to_date') ?: $this->request->input('end_date'),
            'account_id' => (int)$this->request->input('account_id', 0),
            'search' => trim((string)$this->request->input('search', '')),
            'direction' => trim((string)$this->request->input('direction', 'asc')),
            'page' => (int)$this->request->input('page', 1),
            'per_page' => (int)$this->request->input('per_page', 50),
            'export_all' => in_array($export, ['csv', 'excel'], true),
        ];

        $data = $this->service->getCashOrBankBook($companyId, 'cash', $filters);

        if ($export === 'csv' || $export === 'excel') {
            $periodText = formatDate($data['from_date']) . ' to ' . formatDate($data['to_date']);
            $meta = $this->buildExportMeta($company, 'Cash Book', $periodText, [
                'Cash Account: ' . $data['selected_account_name'],
            ]);
            $headers = ['Date', 'Voucher #', 'Voucher Type', 'Cash Account', 'Particulars', 'Narration', 'Receipts (Dr)', 'Payments (Cr)', 'Running Balance'];
            $rows = [];
            $rows[] = [
                formatDate($data['from_date']),
                '-',
                'Opening',
                $data['selected_account_name'],
                'Opening Balance B/F',
                '',
                '',
                '',
                $this->fmtBalanceLabel($data['opening_balance']),
            ];
            foreach ($data['rows'] as $r) {
                $rows[] = [
                    formatDate($r['voucher_date']),
                    $r['voucher_number'],
                    $r['voucher_type_label'],
                    $r['account_name'],
                    $r['particulars'],
                    $r['narration'] ?? '',
                    (float)$r['debit'] > 0 ? number_format((float)$r['debit'], 2, '.', '') : '',
                    (float)$r['credit'] > 0 ? number_format((float)$r['credit'], 2, '.', '') : '',
                    $this->fmtBalanceLabel((float)$r['running_balance']),
                ];
            }
            $summaryRow = [
                '', '', '', '', 'Total / Closing Cash Balance', '',
                number_format($data['total_debit'], 2, '.', ''),
                number_format($data['total_credit'], 2, '.', ''),
                $this->fmtBalanceLabel($data['closing_balance']),
            ];

            $filename = 'cash_book_' . date('Ymd');
            if ($export === 'csv') {
                $rows[] = $summaryRow;
                ExportEngine::exportCsv($filename, $headers, $rows, $meta);
            } else {
                ExportEngine::exportExcel($filename, 'Cash Book', $meta, $headers, $rows, $summaryRow, [6, 7, 8]);
            }
        }

        $this->view('reports.accounts.cash_book', [
            'pageTitle' => 'Cash Book — Accounts Report',
            'company' => $company,
            'data' => $data,
        ]);
    }

    // =========================================================================
    // 2. BANK BOOK
    // =========================================================================

    public function bankBook(): void
    {
        $companyId = Session::getCompanyId();
        $company = $this->service->getCompanyProfile($companyId);
        $export = strtolower(trim((string)$this->request->input('export', '')));

        $filters = [
            'from_date' => $this->request->input('from_date') ?: $this->request->input('start_date'),
            'to_date' => $this->request->input('to_date') ?: $this->request->input('end_date'),
            'account_id' => (int)$this->request->input('account_id', 0),
            'search' => trim((string)$this->request->input('search', '')),
            'direction' => trim((string)$this->request->input('direction', 'asc')),
            'page' => (int)$this->request->input('page', 1),
            'per_page' => (int)$this->request->input('per_page', 50),
            'export_all' => in_array($export, ['csv', 'excel'], true),
        ];

        $data = $this->service->getCashOrBankBook($companyId, 'bank', $filters);

        if ($export === 'csv' || $export === 'excel') {
            $periodText = formatDate($data['from_date']) . ' to ' . formatDate($data['to_date']);
            $meta = $this->buildExportMeta($company, 'Bank Book', $periodText, [
                'Bank Account: ' . $data['selected_account_name'],
            ]);
            $headers = ['Date', 'Voucher #', 'Voucher Type', 'Bank Account', 'Particulars', 'Narration', 'Deposits (Dr)', 'Withdrawals (Cr)', 'Running Balance'];
            $rows = [];
            $rows[] = [
                formatDate($data['from_date']),
                '-',
                'Opening',
                $data['selected_account_name'],
                'Opening Balance B/F',
                '',
                '',
                '',
                $this->fmtBalanceLabel($data['opening_balance']),
            ];
            foreach ($data['rows'] as $r) {
                $rows[] = [
                    formatDate($r['voucher_date']),
                    $r['voucher_number'],
                    $r['voucher_type_label'],
                    $r['account_name'],
                    $r['particulars'],
                    $r['narration'] ?? '',
                    (float)$r['debit'] > 0 ? number_format((float)$r['debit'], 2, '.', '') : '',
                    (float)$r['credit'] > 0 ? number_format((float)$r['credit'], 2, '.', '') : '',
                    $this->fmtBalanceLabel((float)$r['running_balance']),
                ];
            }
            $summaryRow = [
                '', '', '', '', 'Total / Closing Bank Balance', '',
                number_format($data['total_debit'], 2, '.', ''),
                number_format($data['total_credit'], 2, '.', ''),
                $this->fmtBalanceLabel($data['closing_balance']),
            ];

            $filename = 'bank_book_' . date('Ymd');
            if ($export === 'csv') {
                $rows[] = $summaryRow;
                ExportEngine::exportCsv($filename, $headers, $rows, $meta);
            } else {
                ExportEngine::exportExcel($filename, 'Bank Book', $meta, $headers, $rows, $summaryRow, [6, 7, 8]);
            }
        }

        $this->view('reports.accounts.bank_book', [
            'pageTitle' => 'Bank Book — Accounts Report',
            'company' => $company,
            'data' => $data,
        ]);
    }

    // =========================================================================
    // 3. DAY BOOK
    // =========================================================================

    public function dayBook(): void
    {
        $companyId = Session::getCompanyId();
        $company = $this->service->getCompanyProfile($companyId);
        $export = strtolower(trim((string)$this->request->input('export', '')));

        $filters = [
            'from_date' => $this->request->input('from_date') ?: $this->request->input('start_date'),
            'to_date' => $this->request->input('to_date') ?: $this->request->input('end_date'),
            'voucher_type' => trim((string)$this->request->input('voucher_type', 'all')),
            'account_id' => (int)$this->request->input('account_id', 0),
            'search' => trim((string)$this->request->input('search', '')),
            'direction' => trim((string)$this->request->input('direction', 'desc')),
            'page' => (int)$this->request->input('page', 1),
            'per_page' => (int)$this->request->input('per_page', 50),
            'export_all' => in_array($export, ['csv', 'excel'], true),
        ];

        $data = $this->service->getDayBook($companyId, $filters);

        if ($export === 'csv' || $export === 'excel') {
            $periodText = formatDate($data['from_date']) . ' to ' . formatDate($data['to_date']);
            $extra = [];
            if ($data['voucher_type'] !== 'all') {
                $extra[] = 'Voucher Type: ' . AccountingReportService::voucherTypeLabel($data['voucher_type']);
            }
            $meta = $this->buildExportMeta($company, 'Day Book', $periodText, $extra);
            $headers = ['Date', 'Voucher #', 'Voucher Type', 'Account / Particulars', 'Account Group', 'Narration', 'Debit', 'Credit'];
            $rows = [];
            foreach ($data['rows'] as $r) {
                $rows[] = [
                    formatDate($r['voucher_date']),
                    $r['voucher_number'],
                    $r['voucher_type_label'],
                    $r['account_name'],
                    $r['group_name'],
                    $r['narration'] ?? '',
                    (float)$r['debit'] > 0 ? number_format((float)$r['debit'], 2, '.', '') : '',
                    (float)$r['credit'] > 0 ? number_format((float)$r['credit'], 2, '.', '') : '',
                ];
            }
            $summaryRow = [
                '', '', '', 'Grand Total (' . $data['total_vouchers'] . ' Vouchers)', '', '',
                number_format($data['total_debit'], 2, '.', ''),
                number_format($data['total_credit'], 2, '.', ''),
            ];

            $filename = 'day_book_' . date('Ymd');
            if ($export === 'csv') {
                $rows[] = $summaryRow;
                ExportEngine::exportCsv($filename, $headers, $rows, $meta);
            } else {
                ExportEngine::exportExcel($filename, 'Day Book', $meta, $headers, $rows, $summaryRow, [6, 7]);
            }
        }

        $this->view('reports.accounts.day_book', [
            'pageTitle' => 'Day Book — Accounts Report',
            'company' => $company,
            'data' => $data,
        ]);
    }

    // =========================================================================
    // 4. GENERAL LEDGER
    // =========================================================================

    public function ledger(): void
    {
        $companyId = Session::getCompanyId();
        $company = $this->service->getCompanyProfile($companyId);
        $export = strtolower(trim((string)$this->request->input('export', '')));

        $filters = [
            'account_id' => (int)$this->request->input('account_id', 0),
            'group_id' => (int)$this->request->input('group_id', 0),
            'party_type' => trim((string)$this->request->input('party_type', 'all')),
            'financial_year_id' => (int)$this->request->input('financial_year_id', 0),
            'from_date' => $this->request->input('from_date') ?: $this->request->input('start_date'),
            'to_date' => $this->request->input('to_date') ?: $this->request->input('end_date'),
            'search' => trim((string)$this->request->input('search', '')),
            'direction' => trim((string)$this->request->input('direction', 'asc')),
            'page' => (int)$this->request->input('page', 1),
            'per_page' => (int)$this->request->input('per_page', 50),
            'export_all' => in_array($export, ['csv', 'excel'], true),
        ];

        $data = $this->service->getLedger($companyId, $filters);

        if (($export === 'csv' || $export === 'excel') && !empty($data['account'])) {
            $acc = $data['account'];
            $periodText = formatDate($data['from_date']) . ' to ' . formatDate($data['to_date']);
            $meta = $this->buildExportMeta($company, 'Account Ledger — ' . $acc['account_name'], $periodText, [
                'Account Group: ' . $acc['group_name'] . ' (' . ucfirst($acc['category']) . ')',
            ]);
            $headers = ['Date', 'Voucher Type', 'Voucher #', 'Particulars', 'Narration', 'Debit', 'Credit', 'Running Balance'];
            $rows = [];
            $rows[] = [
                formatDate($data['from_date']),
                'Opening',
                '-',
                'Opening Balance B/F',
                '',
                '',
                '',
                $this->fmtBalanceLabel($data['opening_balance']),
            ];
            foreach ($data['rows'] as $r) {
                $rows[] = [
                    formatDate($r['voucher_date']),
                    $r['voucher_type_label'],
                    $r['voucher_number'],
                    $r['particulars'],
                    $r['narration'] ?? '',
                    (float)$r['debit'] > 0 ? number_format((float)$r['debit'], 2, '.', '') : '',
                    (float)$r['credit'] > 0 ? number_format((float)$r['credit'], 2, '.', '') : '',
                    $this->fmtBalanceLabel((float)$r['running_balance']),
                ];
            }
            $summaryRow = [
                '', '', '', 'Period Totals / Closing Balance', '',
                number_format($data['total_debit'], 2, '.', ''),
                number_format($data['total_credit'], 2, '.', ''),
                $this->fmtBalanceLabel($data['closing_balance']),
            ];

            $safeAcc = preg_replace('/[^a-zA-Z0-9_-]/', '_', $acc['account_name']);
            $filename = 'ledger_' . substr($safeAcc, 0, 30) . '_' . date('Ymd');
            if ($export === 'csv') {
                $rows[] = $summaryRow;
                ExportEngine::exportCsv($filename, $headers, $rows, $meta);
            } else {
                ExportEngine::exportExcel($filename, 'Ledger Statement — ' . $acc['account_name'], $meta, $headers, $rows, $summaryRow, [5, 6, 7]);
            }
        }

        $this->view('reports.accounts.ledger', [
            'pageTitle' => !empty($data['account']) ? ('Ledger: ' . $data['account']['account_name']) : 'Account Ledger — Accounts Report',
            'company' => $company,
            'data' => $data,
        ]);
    }

    // =========================================================================
    // 5. PROFIT & LOSS ACCOUNT
    // =========================================================================

    public function profitAndLoss(): void
    {
        $companyId = Session::getCompanyId();
        $company = $this->service->getCompanyProfile($companyId);
        $export = strtolower(trim((string)$this->request->input('export', '')));

        $filters = [
            'financial_year_id' => (int)$this->request->input('financial_year_id', 0),
            'from_date' => $this->request->input('from_date') ?: $this->request->input('start_date'),
            'to_date' => $this->request->input('to_date') ?: $this->request->input('end_date'),
            'include_inventory' => $this->request->input('include_inventory', '1'),
            'compare_prev' => $this->request->input('compare_prev', '0') === '1',
        ];

        $data = $this->service->getProfitAndLoss($companyId, $filters);

        if ($export === 'csv' || $export === 'excel') {
            $cur = $data['current'];
            $prev = $data['previous'];
            $periodText = formatDate($data['from_date']) . ' to ' . formatDate($data['to_date']);
            $meta = $this->buildExportMeta($company, 'Profit & Loss Account', $periodText, [
                'Inventory Valuation: ' . ($data['include_inventory'] ? 'Included (Opening & Closing Stock)' : 'Excluded (Ledger Only)'),
            ]);

            $headers = $prev
                ? ['Section', 'Account / Line Item', 'Group', 'Current Period', 'Previous Period']
                : ['Section', 'Account / Line Item', 'Group', 'Amount'];
            $prevLookup = [];
            if ($prev) {
                foreach (array_merge($prev['direct_incomes'], $prev['indirect_incomes'], $prev['direct_expenses'], $prev['indirect_expenses']) as $item) {
                    $prevLookup[$item['account_id']] = $item['amount'];
                }
            }

            $rows = [];
            $addRow = static function (array &$rows, ?array $prev, string $sec, string $name, string $grp, float $curAmt, ?float $prevAmt = null): void {
                $r = [$sec, $name, $grp, number_format($curAmt, 2, '.', '')];
                if ($prev !== null) {
                    $r[] = $prevAmt !== null ? number_format($prevAmt, 2, '.', '') : '0.00';
                }
                $rows[] = $r;
            };

            // Direct Income
            foreach ($cur['direct_incomes'] as $it) {
                $addRow($rows, $prev, 'Direct Income', $it['account_name'], $it['group_name'], $it['amount'], $prevLookup[$it['account_id']] ?? 0.0);
            }
            $addRow($rows, $prev, 'Direct Income', 'Total Direct Income', '', $cur['total_direct_income'], $prev ? $prev['total_direct_income'] : null);

            // Cost of Goods Sold / Direct Expenses
            if ($data['include_inventory']) {
                $addRow($rows, $prev, 'Trading / COGS', 'Opening Stock', 'Stock-in-Hand', $cur['opening_stock'], $prev ? $prev['opening_stock'] : null);
            }
            foreach ($cur['direct_expenses'] as $it) {
                $addRow($rows, $prev, 'Direct Expenses', $it['account_name'], $it['group_name'], $it['amount'], $prevLookup[$it['account_id']] ?? 0.0);
            }
            if ($data['include_inventory']) {
                $addRow($rows, $prev, 'Trading / COGS', 'Less: Closing Stock', 'Stock-in-Hand', -$cur['closing_stock'], $prev ? -$prev['closing_stock'] : null);
            }
            $addRow($rows, $prev, 'Trading / COGS', 'Cost of Goods Sold (Net Direct Cost)', '', $cur['cost_of_goods_sold'], $prev ? $prev['cost_of_goods_sold'] : null);
            $addRow($rows, $prev, 'Trading Result', $cur['gross_profit'] >= 0 ? 'Gross Profit' : 'Gross Loss', '', $cur['gross_profit'], $prev ? $prev['gross_profit'] : null);

            // Indirect Income
            foreach ($cur['indirect_incomes'] as $it) {
                $addRow($rows, $prev, 'Indirect Income', $it['account_name'], $it['group_name'], $it['amount'], $prevLookup[$it['account_id']] ?? 0.0);
            }
            if (!empty($cur['indirect_incomes'])) {
                $addRow($rows, $prev, 'Indirect Income', 'Total Indirect Income', '', $cur['total_indirect_income'], $prev ? $prev['total_indirect_income'] : null);
            }

            // Indirect Expenses
            foreach ($cur['indirect_expenses'] as $it) {
                $addRow($rows, $prev, 'Indirect Expenses', $it['account_name'], $it['group_name'], $it['amount'], $prevLookup[$it['account_id']] ?? 0.0);
            }
            $addRow($rows, $prev, 'Indirect Expenses', 'Total Indirect Expenses', '', $cur['total_indirect_expense'], $prev ? $prev['total_indirect_expense'] : null);

            $summaryRow = $prev
                ? ['Final Result', $cur['net_profit'] >= 0 ? 'NET PROFIT' : 'NET LOSS', '', number_format($cur['net_profit'], 2, '.', ''), number_format($prev['net_profit'], 2, '.', '')]
                : ['Final Result', $cur['net_profit'] >= 0 ? 'NET PROFIT' : 'NET LOSS', '', number_format($cur['net_profit'], 2, '.', '')];

            $filename = 'profit_and_loss_' . date('Ymd');
            if ($export === 'csv') {
                $rows[] = $summaryRow;
                ExportEngine::exportCsv($filename, $headers, $rows, $meta);
            } else {
                ExportEngine::exportExcel($filename, 'Profit & Loss Account', $meta, $headers, $rows, $summaryRow, $prev ? [3, 4] : [3]);
            }
        }

        $this->view('reports.accounts.profit_loss', [
            'pageTitle' => 'Profit & Loss Account — Accounts Report',
            'company' => $company,
            'data' => $data,
        ]);
    }

    // =========================================================================
    // 6. TRIAL BALANCE
    // =========================================================================

    public function trialBalance(): void
    {
        $companyId = Session::getCompanyId();
        $company = $this->service->getCompanyProfile($companyId);
        $export = strtolower(trim((string)$this->request->input('export', '')));

        $filters = [
            'financial_year_id' => (int)$this->request->input('financial_year_id', 0),
            'from_date' => $this->request->input('from_date') ?: $this->request->input('start_date'),
            'as_on_date' => $this->request->input('as_on_date') ?: $this->request->input('to_date'),
            'show_zero' => $this->request->input('show_zero', '0') === '1',
            'group_id' => (int)$this->request->input('group_id', 0),
            'search' => trim((string)$this->request->input('search', '')),
        ];

        $data = $this->service->getTrialBalance($companyId, $filters);

        if ($export === 'csv' || $export === 'excel') {
            $periodText = formatDate($data['from_date']) . ' to ' . formatDate($data['to_date']);
            $meta = $this->buildExportMeta($company, 'Trial Balance', $periodText, [
                'Status: ' . ($data['is_balanced'] ? 'Balanced (Diff: 0.00)' : ('Difference: ' . number_format($data['difference'], 2))),
            ]);
            $headers = ['Account Group', 'Account Name', 'Opening Dr', 'Opening Cr', 'Period Dr', 'Period Cr', 'Closing Dr', 'Closing Cr'];
            $rows = [];
            foreach ($data['flat_rows'] as $r) {
                $rows[] = [
                    $r['group_name'],
                    $r['account_name'],
                    $r['opening_debit'] > 0 ? number_format($r['opening_debit'], 2, '.', '') : '',
                    $r['opening_credit'] > 0 ? number_format($r['opening_credit'], 2, '.', '') : '',
                    $r['period_debit'] > 0 ? number_format($r['period_debit'], 2, '.', '') : '',
                    $r['period_credit'] > 0 ? number_format($r['period_credit'], 2, '.', '') : '',
                    $r['closing_debit'] > 0 ? number_format($r['closing_debit'], 2, '.', '') : '',
                    $r['closing_credit'] > 0 ? number_format($r['closing_credit'], 2, '.', '') : '',
                ];
            }
            $t = $data['totals'];
            $summaryRow = [
                'GRAND TOTAL',
                $data['is_balanced'] ? 'BALANCED' : ('DIFF: ' . number_format($data['difference'], 2)),
                number_format($t['opening_debit'], 2, '.', ''),
                number_format($t['opening_credit'], 2, '.', ''),
                number_format($t['period_debit'], 2, '.', ''),
                number_format($t['period_credit'], 2, '.', ''),
                number_format($t['closing_debit'], 2, '.', ''),
                number_format($t['closing_credit'], 2, '.', ''),
            ];

            $filename = 'trial_balance_' . date('Ymd');
            if ($export === 'csv') {
                $rows[] = $summaryRow;
                ExportEngine::exportCsv($filename, $headers, $rows, $meta);
            } else {
                ExportEngine::exportExcel($filename, 'Trial Balance', $meta, $headers, $rows, $summaryRow, [2, 3, 4, 5, 6, 7]);
            }
        }

        $this->view('reports.accounts.trial_balance', [
            'pageTitle' => 'Trial Balance — Accounts Report',
            'company' => $company,
            'data' => $data,
        ]);
    }

    // =========================================================================
    // 7. BALANCE SHEET
    // =========================================================================

    public function balanceSheet(): void
    {
        $companyId = Session::getCompanyId();
        $company = $this->service->getCompanyProfile($companyId);
        $export = strtolower(trim((string)$this->request->input('export', '')));

        $filters = [
            'financial_year_id' => (int)$this->request->input('financial_year_id', 0),
            'as_on_date' => $this->request->input('as_on_date') ?: $this->request->input('to_date'),
            'include_inventory' => $this->request->input('include_inventory', '1'),
            'compare_prev' => $this->request->input('compare_prev', '0') === '1',
        ];

        $data = $this->service->getBalanceSheet($companyId, $filters);

        if ($export === 'csv' || $export === 'excel') {
            $cur = $data['current'];
            $prev = $data['previous'];
            $periodText = 'As on ' . formatDate($data['as_on_date']);
            $meta = $this->buildExportMeta($company, 'Balance Sheet', $periodText, [
                'Status: ' . ($cur['is_balanced'] ? 'Balanced (Assets = Liabilities & Equity)' : ('Difference: ' . number_format($cur['difference'], 2))),
                'Inventory Valuation: ' . ($data['include_inventory'] ? 'Included' : 'Excluded'),
            ]);

            $prevMap = [];
            if ($prev) {
                foreach (array_merge($prev['liabilities'], $prev['assets']) as $g) {
                    foreach ($g['accounts'] as $a) {
                        $key = $a['account_id'] > 0 ? ('id:' . $a['account_id']) : ('name:' . $a['account_name']);
                        $prevMap[$key] = $a['amount'];
                    }
                }
            }

            $headers = $prev
                ? ['Side', 'Account Group', 'Account / Particular', 'As on ' . formatDate($data['as_on_date']), 'As on ' . formatDate($data['prev_as_on_date'])]
                : ['Side', 'Account Group', 'Account / Particular', 'Amount'];
            $rows = [];

            foreach ($cur['liabilities'] as $g) {
                foreach ($g['accounts'] as $a) {
                    $key = $a['account_id'] > 0 ? ('id:' . $a['account_id']) : ('name:' . $a['account_name']);
                    $r = ['Liabilities & Equity', $g['group_name'], $a['account_name'], number_format($a['amount'], 2, '.', '')];
                    if ($prev) {
                        $r[] = number_format($prevMap[$key] ?? 0.0, 2, '.', '');
                    }
                    $rows[] = $r;
                }
            }
            $rows[] = $prev
                ? ['TOTAL LIABILITIES & EQUITY', '', '', number_format($cur['total_liabilities_equity'], 2, '.', ''), number_format($prev['total_liabilities_equity'], 2, '.', '')]
                : ['TOTAL LIABILITIES & EQUITY', '', '', number_format($cur['total_liabilities_equity'], 2, '.', '')];

            foreach ($cur['assets'] as $g) {
                foreach ($g['accounts'] as $a) {
                    $key = $a['account_id'] > 0 ? ('id:' . $a['account_id']) : ('name:' . $a['account_name']);
                    $r = ['Assets', $g['group_name'], $a['account_name'], number_format($a['amount'], 2, '.', '')];
                    if ($prev) {
                        $r[] = number_format($prevMap[$key] ?? 0.0, 2, '.', '');
                    }
                    $rows[] = $r;
                }
            }
            $summaryRow = $prev
                ? ['TOTAL ASSETS', '', '', number_format($cur['total_assets'], 2, '.', ''), number_format($prev['total_assets'], 2, '.', '')]
                : ['TOTAL ASSETS', '', '', number_format($cur['total_assets'], 2, '.', '')];

            $filename = 'balance_sheet_' . date('Ymd');
            if ($export === 'csv') {
                $rows[] = $summaryRow;
                ExportEngine::exportCsv($filename, $headers, $rows, $meta);
            } else {
                ExportEngine::exportExcel($filename, 'Balance Sheet', $meta, $headers, $rows, $summaryRow, $prev ? [3, 4] : [3]);
            }
        }

        $this->view('reports.accounts.balance_sheet', [
            'pageTitle' => 'Balance Sheet — Accounts Report',
            'company' => $company,
            'data' => $data,
        ]);
    }
}
