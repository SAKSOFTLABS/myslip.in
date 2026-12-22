<?php
namespace App\Services;

use App\Core\Database;

/**
 * Complete Accounting Reports Calculation Engine
 *
 * Uses MYSLIP.IN's actual double-entry General Ledger (`ledger_entries`),
 * Chart of Accounts (`accounts` + `account_groups`), Financial Years (`financial_years`),
 * and Inventory Movements (`stock_movements`) as the single source of truth.
 */
class AccountingReportService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // =========================================================================
    // SHARED HELPERS & METADATA
    // =========================================================================

    public function getCompanyProfile(int $companyId): array
    {
        $row = $this->db->fetchOne("SELECT * FROM `companies` WHERE `id` = :id LIMIT 1", ['id' => $companyId]);
        return $row ?: ['id' => $companyId, 'company_name' => 'MYSLIP', 'gst_enabled' => 0, 'gstin' => ''];
    }

    public function getFinancialYears(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM `financial_years` WHERE `company_id` = :comp_id ORDER BY `start_date` DESC, `id` DESC",
            ['comp_id' => $companyId]
        );
    }

    public function getAccountGroups(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM `account_groups` WHERE `company_id` = :comp_id OR `company_id` IS NULL ORDER BY `id` ASC",
            ['comp_id' => $companyId]
        );
    }

    public function getAllAccounts(int $companyId, ?int $groupId = null, ?string $partyType = null): array
    {
        $sql = "SELECT a.*, ag.name as group_name, ag.category
                FROM `accounts` a
                JOIN `account_groups` ag ON a.group_id = ag.id
                WHERE a.company_id = :comp_id AND a.is_deleted = 0";
        $params = ['comp_id' => $companyId];

        if ($groupId && $groupId > 0) {
            $sql .= " AND a.group_id = :gid";
            $params['gid'] = $groupId;
        }
        if ($partyType === 'customer') {
            $sql .= " AND (a.group_id = 3 OR a.account_name LIKE 'Customer - %')";
        } elseif ($partyType === 'vendor') {
            $sql .= " AND (a.group_id = 7 OR a.account_name LIKE 'Vendor - %')";
        } elseif ($partyType === 'cash_bank') {
            $sql .= " AND (a.is_cash = 1 OR a.is_bank = 1)";
        }

        $sql .= " ORDER BY a.account_name ASC";
        return $this->db->fetchAll($sql, $params);
    }

    public function getCashAccounts(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT a.*, ag.name as group_name
             FROM `accounts` a
             JOIN `account_groups` ag ON a.group_id = ag.id
             WHERE a.company_id = :comp_id AND a.is_deleted = 0 AND (a.is_cash = 1 OR a.group_id = 1)
             ORDER BY a.account_name ASC",
            ['comp_id' => $companyId]
        );
    }

    public function getBankAccounts(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT a.*, ag.name as group_name
             FROM `accounts` a
             JOIN `account_groups` ag ON a.group_id = ag.id
             WHERE a.company_id = :comp_id AND a.is_deleted = 0 AND (a.is_bank = 1 OR a.group_id = 2)
             ORDER BY a.account_name ASC",
            ['comp_id' => $companyId]
        );
    }

    public static function resolveVoucherUrl(string $voucherType, int $voucherId): string
    {
        return match ($voucherType) {
            'sale' => url('/sales/view/' . $voucherId),
            'purchase' => url('/purchases/view/' . $voucherId),
            'receipt' => url('/vouchers/receipts/view/' . $voucherId),
            'payment' => url('/vouchers/payments/view/' . $voucherId),
            'sales_return' => url('/returns/sales'),
            'purchase_return' => url('/returns/purchases'),
            'journal' => url('/vouchers/journals/view/' . $voucherId),
            'opening' => url('/settings/opening-stock'),
            default => url('/accounts')
        };
    }

    public static function voucherTypeLabel(string $voucherType): string
    {
        return match ($voucherType) {
            'sale' => 'Sales',
            'purchase' => 'Purchase',
            'sales_return' => 'Sales Return',
            'purchase_return' => 'Purchase Return',
            'receipt' => 'Receipt',
            'payment' => 'Payment',
            'journal' => 'Journal',
            'opening' => 'Opening',
            default => ucfirst(str_replace('_', ' ', $voucherType))
        };
    }

    /**
     * Resolve financial year dates or default period
     */
    public function resolvePeriod(int $companyId, ?int $fyId, ?string $rawFrom, ?string $rawTo, bool $defaultToFy = true): array
    {
        $fys = $this->getFinancialYears($companyId);
        $selectedFy = null;

        if ((!$fyId || $fyId <= 0) && \App\Core\Session::getFinancialYearId()) {
            $fyId = (int)\App\Core\Session::getFinancialYearId();
        }

        if ($fyId && $fyId > 0) {
            foreach ($fys as $fy) {
                if ((int)$fy['id'] === $fyId) {
                    $selectedFy = $fy;
                    break;
                }
            }
        }
        if (!$selectedFy && !empty($fys)) {
            foreach ($fys as $fy) {
                if (!empty($fy['is_current'])) {
                    $selectedFy = $fy;
                    break;
                }
            }
            $selectedFy = $selectedFy ?: $fys[0];
        }

        $fromDate = parseDateToDb($rawFrom);
        $toDate = parseDateToDb($rawTo);

        if (!$fromDate || !$toDate) {
            if ($defaultToFy && $selectedFy) {
                $fromDate = $fromDate ?: $selectedFy['start_date'];
                $toDate = $toDate ?: $selectedFy['end_date'];
            } else {
                $fromDate = $fromDate ?: date('Y-m-01');
                $toDate = $toDate ?: date('Y-m-t');
            }
        }

        if ($fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'financial_year_id' => $selectedFy ? (int)$selectedFy['id'] : 0,
            'selected_fy' => $selectedFy,
            'financial_years' => $fys,
        ];
    }

    /**
     * Compute Stock Valuation as of a specific date using Weighted Average Cost from `stock_movements`.
     */
    public function getStockValuationAsOf(int $companyId, string $asOfDate): float
    {
        $sql = "SELECT COALESCE(SUM(item_stock.stock_qty * COALESCE(
                    NULLIF(item_wac.wac_rate, 0),
                    NULLIF(latest_pr.latest_rate, 0),
                    NULLIF(i.purchase_rate, 0),
                    0
                )), 0)
                FROM (
                    SELECT sm.item_id, SUM(sm.qty_in - sm.qty_out) as stock_qty
                    FROM `stock_movements` sm
                    WHERE sm.company_id = :comp_id1
                      AND sm.is_cancelled = 0
                      AND sm.transaction_date <= :dt1
                    GROUP BY sm.item_id
                    HAVING stock_qty > 0
                ) item_stock
                JOIN `items` i ON item_stock.item_id = i.id AND i.is_deleted = 0
                LEFT JOIN (
                    SELECT sm_in.item_id,
                           CASE WHEN SUM(sm_in.qty_in) > 0 THEN ROUND(SUM(sm_in.total_value) / SUM(sm_in.qty_in), 2) ELSE 0 END as wac_rate
                    FROM `stock_movements` sm_in
                    WHERE sm_in.company_id = :comp_id2
                      AND sm_in.qty_in > 0
                      AND sm_in.is_cancelled = 0
                      AND sm_in.transaction_date <= :dt2
                    GROUP BY sm_in.item_id
                ) item_wac ON item_stock.item_id = item_wac.item_id
                LEFT JOIN (
                    SELECT pi.item_id, pi.rate as latest_rate
                    FROM `purchase_items` pi
                    JOIN `purchases` p ON pi.purchase_id = p.id AND p.status = 'active' AND p.purchase_date <= :dt3
                    JOIN (
                        SELECT pi2.item_id, MAX(pi2.id) as max_pi_id
                        FROM `purchase_items` pi2
                        JOIN `purchases` p2 ON pi2.purchase_id = p2.id AND p2.status = 'active' AND p2.purchase_date <= :dt4
                        WHERE pi2.company_id = :comp_id3
                        GROUP BY pi2.item_id
                    ) latest_pi ON pi.id = latest_pi.max_pi_id
                ) latest_pr ON item_stock.item_id = latest_pr.item_id";

        return round((float)$this->db->fetchValue($sql, [
            'comp_id1' => $companyId,
            'dt1' => $asOfDate,
            'comp_id2' => $companyId,
            'dt2' => $asOfDate,
            'dt3' => $asOfDate,
            'dt4' => $asOfDate,
            'comp_id3' => $companyId,
        ]), 2);
    }

    /**
     * Compute total opening stock recorded in `stock_movements` (transaction_type = 'opening') up to date.
     * In MYSLIP.IN, Opening Stock entries record to `stock_movements` without posting to `ledger_entries`.
     */
    public function getUnpostedOpeningStockValue(int $companyId, string $asOfDate): float
    {
        // Check if Stock-in-Hand (group 4) already carries a ledger opening balance
        $ledgerStockOpening = (float)$this->db->fetchValue(
            "SELECT COALESCE(SUM(CASE WHEN balance_type = 'DR' THEN opening_balance ELSE -opening_balance END), 0)
             FROM `accounts`
             WHERE `company_id` = :comp_id AND `group_id` = 4 AND `is_deleted` = 0",
            ['comp_id' => $companyId]
        );
        if (abs($ledgerStockOpening) > 0.005) {
            return 0.00;
        }

        $sql = "SELECT COALESCE(SUM(
                    CASE
                        WHEN sm.total_value > 0 THEN sm.total_value
                        ELSE ROUND(sm.qty_in * COALESCE(NULLIF(sm.rate, 0), NULLIF(i.purchase_rate, 0), 0), 2)
                    END
                ), 0)
                FROM `stock_movements` sm
                JOIN `items` i ON sm.item_id = i.id AND i.is_deleted = 0
                WHERE sm.company_id = :comp_id
                  AND sm.transaction_type = 'opening'
                  AND sm.is_cancelled = 0
                  AND sm.transaction_date <= :dt";

        return round((float)$this->db->fetchValue($sql, [
            'comp_id' => $companyId,
            'dt' => $asOfDate,
        ]), 2);
    }

    /**
     * Fetch contra (counterparty) account names for a batch of ledger entries
     * so Cash Book, Bank Book, and Ledger display true double-entry "Particulars".
     */
    private function attachContraParticulars(int $companyId, array $rows, array $selfAccountIds = []): array
    {
        if (empty($rows)) {
            return $rows;
        }

        $voucherKeys = [];
        foreach ($rows as $r) {
            $k = $r['voucher_type'] . ':' . (int)$r['voucher_id'];
            $voucherKeys[$k] = [$r['voucher_type'], (int)$r['voucher_id']];
        }

        // Batch fetch all ledger legs for these vouchers
        $orParts = [];
        $params = ['comp_id' => $companyId];
        $idx = 0;
        foreach ($voucherKeys as [$vType, $vId]) {
            $idx++;
            $orParts[] = "(le.voucher_type = :vt{$idx} AND le.voucher_id = :vi{$idx})";
            $params["vt{$idx}"] = $vType;
            $params["vi{$idx}"] = $vId;
        }

        $contraMap = [];
        if (!empty($orParts)) {
            $sql = "SELECT le.voucher_type, le.voucher_id, le.account_id, a.account_name
                    FROM `ledger_entries` le
                    JOIN `accounts` a ON le.account_id = a.id
                    WHERE le.company_id = :comp_id AND le.is_cancelled = 0
                      AND (" . implode(' OR ', $orParts) . ")
                    ORDER BY le.id ASC";
            $legs = $this->db->fetchAll($sql, $params);
            foreach ($legs as $leg) {
                $k = $leg['voucher_type'] . ':' . (int)$leg['voucher_id'];
                $contraMap[$k][] = [
                    'account_id' => (int)$leg['account_id'],
                    'account_name' => (string)$leg['account_name'],
                ];
            }
        }

        foreach ($rows as &$r) {
            $k = $r['voucher_type'] . ':' . (int)$r['voucher_id'];
            $myAccId = (int)$r['account_id'];
            $others = [];
            foreach ($contraMap[$k] ?? [] as $leg) {
                if ($leg['account_id'] !== $myAccId) {
                    $others[$leg['account_name']] = $leg['account_name'];
                }
            }
            $r['particulars'] = !empty($others)
                ? implode(', ', array_values($others))
                : ($r['account_name'] ?? 'General Ledger');
            $r['voucher_url'] = self::resolveVoucherUrl((string)$r['voucher_type'], (int)$r['voucher_id']);
            $r['voucher_type_label'] = self::voucherTypeLabel((string)$r['voucher_type']);
        }
        unset($r);

        return $rows;
    }

    // =========================================================================
    // 1. CASH BOOK & 2. BANK BOOK (Unified Book Engine)
    // =========================================================================

    public function getCashOrBankBook(int $companyId, string $bookType, array $filters): array
    {
        AccountingEngine::syncPartialCreditLedgerEntries($companyId);

        $accounts = ($bookType === 'bank')
            ? $this->getBankAccounts($companyId)
            : $this->getCashAccounts($companyId);

        $period = $this->resolvePeriod(
            $companyId,
            isset($filters['financial_year_id']) ? (int)$filters['financial_year_id'] : null,
            $filters['from_date'] ?? null,
            $filters['to_date'] ?? null,
            true
        );
        $activeFyId = (int)$period['financial_year_id'];
        $fromDate = $period['from_date'];
        $toDate = $period['to_date'];

        $selectedAccountId = (int)($filters['account_id'] ?? 0);
        $search = trim((string)($filters['search'] ?? ''));
        $sortDir = strtolower((string)($filters['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $page = max(1, (int)($filters['page'] ?? 1));
        $perPage = (int)($filters['per_page'] ?? 50);
        if (!in_array($perPage, [25, 50, 100, 250], true)) {
            $perPage = 50;
        }
        $exportAll = !empty($filters['export_all']);

        // Determine target account IDs
        $targetAccounts = [];
        if ($selectedAccountId > 0) {
            foreach ($accounts as $acc) {
                if ((int)$acc['id'] === $selectedAccountId) {
                    $targetAccounts[] = $acc;
                    break;
                }
            }
        }
        if (empty($targetAccounts)) {
            if (count($accounts) === 1) {
                $targetAccounts = $accounts;
                $selectedAccountId = (int)$accounts[0]['id'];
            } else {
                $targetAccounts = $accounts; // All cash/bank accounts combined
                $selectedAccountId = 0;
            }
        }

        if (empty($targetAccounts)) {
            return [
                'accounts' => $accounts,
                'selected_account_id' => 0,
                'selected_account_name' => $bookType === 'bank' ? 'No Bank Account Found' : 'No Cash Account Found',
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'opening_balance' => 0.00,
                'total_debit' => 0.00,
                'total_credit' => 0.00,
                'closing_balance' => 0.00,
                'rows' => [],
                'total_rows' => 0,
                'page' => 1,
                'per_page' => $perPage,
                'total_pages' => 1,
                'sort_dir' => $sortDir,
                'search' => $search,
            ];
        }

        $accIds = array_map(static fn(array $a): int => (int)$a['id'], $targetAccounts);
        $inPlaceholders = [];
        $inParams = [];
        foreach ($accIds as $i => $aid) {
            $inPlaceholders[] = ":aid{$i}";
            $inParams["aid{$i}"] = $aid;
        }
        $inSql = implode(', ', $inPlaceholders);

        // 1. Base Opening Balance: use Active FY Opening Snapshot if present, else master accounts.opening_balance
        $snapOpenMap = $activeFyId > 0 ? FyOpeningSnapshotService::getAccountOpeningMap($companyId, $activeFyId) : null;
        $hasSnap = ($snapOpenMap !== null);
        $baseOpening = 0.00;
        foreach ($targetAccounts as $acc) {
            $aid = (int)$acc['id'];
            if ($hasSnap) {
                $baseOpening += (float)($snapOpenMap[$aid] ?? 0.0);
            } else {
                $ob = (float)$acc['opening_balance'];
                $baseOpening += (($acc['balance_type'] ?? 'DR') === 'DR') ? $ob : -$ob;
            }
        }

        // 2. Movements strictly BEFORE fromDate (isolated to active FY when snapshot/FY is active)
        $preParams = array_merge(['comp_id' => $companyId, 'st' => $fromDate], $inParams);
        $preFySql = '';
        if ($activeFyId > 0) {
            $preFySql = " AND `financial_year_id` = :fy_id AND `voucher_type` != 'fy_closing'";
            $preParams['fy_id'] = $activeFyId;
        }
        $preRow = $this->db->fetchOne(
            "SELECT COALESCE(SUM(debit), 0) as pre_dr, COALESCE(SUM(credit), 0) as pre_cr
             FROM `ledger_entries`
             WHERE `company_id` = :comp_id{$preFySql}
               AND `account_id` IN ({$inSql})
               AND `voucher_date` < :st
               AND `is_cancelled` = 0",
            $preParams
        );
        $openingBalance = round($baseOpening + ((float)($preRow['pre_dr'] ?? 0) - (float)($preRow['pre_cr'] ?? 0)), 2);

        // 3. Period transactions chronologically (strictly isolated to active Financial Year)
        $periodParams = array_merge(['comp_id' => $companyId, 'st' => $fromDate, 'en' => $toDate], $inParams);
        $perFySql = '';
        if ($activeFyId > 0) {
            $perFySql = " AND le.financial_year_id = :fy_id AND le.voucher_type != 'fy_closing'";
            $periodParams['fy_id'] = $activeFyId;
        }
        $allEntries = $this->db->fetchAll(
            "SELECT le.*, a.account_name
             FROM `ledger_entries` le
             JOIN `accounts` a ON le.account_id = a.id
             WHERE le.company_id = :comp_id{$perFySql}
               AND le.account_id IN ({$inSql})
               AND le.voucher_date BETWEEN :st AND :en
               AND le.is_cancelled = 0
             ORDER BY le.voucher_date ASC, le.id ASC",
            $periodParams
        );

        $allEntries = $this->attachContraParticulars($companyId, $allEntries, $accIds);

        // Compute running balance in strict chronological order BEFORE optional search/desc display
        $running = $openingBalance;
        $totalDebit = 0.00;
        $totalCredit = 0.00;
        foreach ($allEntries as &$entry) {
            $dr = round((float)$entry['debit'], 2);
            $cr = round((float)$entry['credit'], 2);
            $running = round($running + $dr - $cr, 2);
            $entry['running_balance'] = $running;
            $totalDebit += $dr;
            $totalCredit += $cr;
        }
        unset($entry);
        $closingBalance = $running;

        // Optional search filter (filters displayed rows while keeping true opening/closing accurate)
        $filtered = $allEntries;
        if ($search !== '') {
            $q = mb_strtolower($search);
            $filtered = array_values(array_filter($allEntries, static function (array $r) use ($q): bool {
                return str_contains(mb_strtolower((string)$r['voucher_number']), $q)
                    || str_contains(mb_strtolower((string)$r['particulars']), $q)
                    || str_contains(mb_strtolower((string)($r['narration'] ?? '')), $q)
                    || str_contains(mb_strtolower((string)$r['account_name']), $q)
                    || str_contains(mb_strtolower((string)$r['voucher_type_label']), $q);
            }));
        }

        if ($sortDir === 'desc') {
            $filtered = array_reverse($filtered);
        }

        $totalRows = count($filtered);
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $pagedRows = $exportAll ? $filtered : array_slice($filtered, ($page - 1) * $perPage, $perPage);

        $selectedName = ($selectedAccountId > 0 && count($targetAccounts) === 1)
            ? $targetAccounts[0]['account_name']
            : ($bookType === 'bank' ? 'All Bank Accounts' : 'All Cash Accounts');

        return [
            'accounts' => $accounts,
            'selected_account_id' => $selectedAccountId,
            'selected_account_name' => $selectedName,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'opening_balance' => round($openingBalance, 2),
            'total_debit' => round($totalDebit, 2),
            'total_credit' => round($totalCredit, 2),
            'closing_balance' => round($closingBalance, 2),
            'rows' => $pagedRows,
            'total_rows' => $totalRows,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'sort_dir' => $sortDir,
            'search' => $search,
        ];
    }

    // =========================================================================
    // 3. DAY BOOK (Chronological All-Vouchers Register Grouped by Date)
    // =========================================================================

    public function getDayBook(int $companyId, array $filters): array
    {
        AccountingEngine::syncPartialCreditLedgerEntries($companyId);

        $period = $this->resolvePeriod(
            $companyId,
            isset($filters['financial_year_id']) ? (int)$filters['financial_year_id'] : null,
            $filters['from_date'] ?? null,
            $filters['to_date'] ?? null,
            true
        );
        $activeFyId = (int)$period['financial_year_id'];
        $fromDate = $period['from_date'];
        $toDate = $period['to_date'];

        $voucherType = trim((string)($filters['voucher_type'] ?? 'all'));
        $accountId = (int)($filters['account_id'] ?? 0);
        $search = trim((string)($filters['search'] ?? ''));
        $sortDir = strtolower((string)($filters['direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $page = max(1, (int)($filters['page'] ?? 1));
        $perPage = (int)($filters['per_page'] ?? 50);
        if (!in_array($perPage, [25, 50, 100, 250], true)) {
            $perPage = 50;
        }
        $exportAll = !empty($filters['export_all']);

        $allowedTypes = ['sale', 'purchase', 'sales_return', 'purchase_return', 'receipt', 'payment', 'journal', 'opening', 'fy_closing'];
        $where = "le.company_id = :comp_id AND le.is_cancelled = 0 AND le.voucher_date BETWEEN :st AND :en";
        $params = ['comp_id' => $companyId, 'st' => $fromDate, 'en' => $toDate];
        if ($activeFyId > 0) {
            $where .= " AND le.financial_year_id = :fy_id";
            $params['fy_id'] = $activeFyId;
        }
        if ($voucherType === 'all' || $voucherType === '') {
            $where .= " AND le.voucher_type != 'fy_closing'";
        }

        if ($voucherType !== '' && $voucherType !== 'all' && in_array($voucherType, $allowedTypes, true)) {
            $where .= " AND le.voucher_type = :vtype";
            $params['vtype'] = $voucherType;
        }
        if ($accountId > 0) {
            $where .= " AND le.account_id = :acc_id";
            $params['acc_id'] = $accountId;
        }
        if ($search !== '') {
            $where .= " AND (le.voucher_number LIKE :s1 OR le.narration LIKE :s2 OR a.account_name LIKE :s3)";
            $like = "%{$search}%";
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
        }

        // Overall Totals & Total Row Count across full filtered dataset (server-side)
        $summary = $this->db->fetchOne(
            "SELECT COUNT(*) as total_rows,
                    COUNT(DISTINCT CONCAT(le.voucher_type, ':', le.voucher_id)) as total_vouchers,
                    COALESCE(SUM(le.debit), 0) as total_debit,
                    COALESCE(SUM(le.credit), 0) as total_credit
             FROM `ledger_entries` le
             JOIN `accounts` a ON le.account_id = a.id
             WHERE {$where}",
            $params
        );

        $totalRows = (int)($summary['total_rows'] ?? 0);
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $orderSql = ($sortDir === 'asc')
            ? "ORDER BY le.voucher_date ASC, le.id ASC"
            : "ORDER BY le.voucher_date DESC, le.id DESC";

        $limitSql = $exportAll ? "" : " LIMIT {$perPage} OFFSET {$offset}";

        $rows = $this->db->fetchAll(
            "SELECT le.*, a.account_name, ag.name as group_name
             FROM `ledger_entries` le
             JOIN `accounts` a ON le.account_id = a.id
             JOIN `account_groups` ag ON a.group_id = ag.id
             WHERE {$where}
             {$orderSql}{$limitSql}",
            $params
        );

        // Group entries by date with daily debit/credit subtotals
        $groupedByDate = [];
        foreach ($rows as &$r) {
            $r['voucher_url'] = self::resolveVoucherUrl((string)$r['voucher_type'], (int)$r['voucher_id']);
            $r['voucher_type_label'] = self::voucherTypeLabel((string)$r['voucher_type']);
            $dt = (string)$r['voucher_date'];
            if (!isset($groupedByDate[$dt])) {
                $groupedByDate[$dt] = [
                    'date' => $dt,
                    'entries' => [],
                    'daily_debit' => 0.00,
                    'daily_credit' => 0.00,
                ];
            }
            $groupedByDate[$dt]['entries'][] = $r;
            $groupedByDate[$dt]['daily_debit'] = round($groupedByDate[$dt]['daily_debit'] + (float)$r['debit'], 2);
            $groupedByDate[$dt]['daily_credit'] = round($groupedByDate[$dt]['daily_credit'] + (float)$r['credit'], 2);
        }
        unset($r);

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'voucher_type' => $voucherType,
            'account_id' => $accountId,
            'search' => $search,
            'sort_dir' => $sortDir,
            'rows' => $rows,
            'grouped_by_date' => $groupedByDate,
            'total_rows' => $totalRows,
            'total_vouchers' => (int)($summary['total_vouchers'] ?? 0),
            'total_debit' => round((float)($summary['total_debit'] ?? 0), 2),
            'total_credit' => round((float)($summary['total_credit'] ?? 0), 2),
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'accounts' => $this->getAllAccounts($companyId),
        ];
    }

    // =========================================================================
    // 4. GENERAL LEDGER (Account-Wise Complete Statement)
    // =========================================================================

    public function getLedger(int $companyId, array $filters): array
    {
        AccountingEngine::syncPartialCreditLedgerEntries($companyId);

        $period = $this->resolvePeriod(
            $companyId,
            isset($filters['financial_year_id']) ? (int)$filters['financial_year_id'] : null,
            $filters['from_date'] ?? null,
            $filters['to_date'] ?? null,
            true
        );
        $fromDate = $period['from_date'];
        $toDate = $period['to_date'];

        $accountId = (int)($filters['account_id'] ?? 0);
        $groupId = (int)($filters['group_id'] ?? 0);
        $partyType = trim((string)($filters['party_type'] ?? 'all'));
        $search = trim((string)($filters['search'] ?? ''));
        $sortDir = strtolower((string)($filters['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $page = max(1, (int)($filters['page'] ?? 1));
        $perPage = (int)($filters['per_page'] ?? 50);
        if (!in_array($perPage, [25, 50, 100, 250], true)) {
            $perPage = 50;
        }
        $exportAll = !empty($filters['export_all']);

        $accounts = $this->getAllAccounts($companyId, $groupId > 0 ? $groupId : null, $partyType !== 'all' ? $partyType : null);
        $groups = $this->getAccountGroups($companyId);

        $selectedAccount = null;
        if ($accountId > 0) {
            $selectedAccount = $this->db->fetchOne(
                "SELECT a.*, ag.name as group_name, ag.category
                 FROM `accounts` a
                 JOIN `account_groups` ag ON a.group_id = ag.id
                 WHERE a.id = :id AND a.company_id = :comp_id AND a.is_deleted = 0
                 LIMIT 1",
                ['id' => $accountId, 'comp_id' => $companyId]
            );
        }

        if (!$selectedAccount) {
            return [
                'account' => null,
                'accounts' => $accounts,
                'groups' => $groups,
                'group_id' => $groupId,
                'party_type' => $partyType,
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'financial_year_id' => $period['financial_year_id'],
                'financial_years' => $period['financial_years'],
                'opening_balance' => 0.00,
                'total_debit' => 0.00,
                'total_credit' => 0.00,
                'closing_balance' => 0.00,
                'rows' => [],
                'total_rows' => 0,
                'page' => 1,
                'per_page' => $perPage,
                'total_pages' => 1,
                'sort_dir' => $sortDir,
                'search' => $search,
            ];
        }

        // Opening balance before fromDate (signed: positive = DR, negative = CR)
        // Anchored on active FY Opening Snapshot when present; nominal accounts always open at 0.00 in a new FY.
        $activeFyId = (int)$period['financial_year_id'];
        $snapOpenMap = $activeFyId > 0 ? FyOpeningSnapshotService::getAccountOpeningMap($companyId, $activeFyId) : null;
        $isNominalAcc = in_array((string)($selectedAccount['category'] ?? ''), ['income', 'expenses'], true);

        if ($snapOpenMap !== null) {
            $baseOpening = $isNominalAcc ? 0.00 : (float)($snapOpenMap[$accountId] ?? 0.00);
        } else {
            $baseOpening = (($selectedAccount['balance_type'] ?? 'DR') === 'DR')
                ? (float)$selectedAccount['opening_balance']
                : -(float)$selectedAccount['opening_balance'];
        }

        $preParams = ['comp_id' => $companyId, 'acc_id' => $accountId, 'st' => $fromDate];
        $fyFilterLe = '';
        if ($activeFyId > 0) {
            $fyFilterLe = " AND `financial_year_id` = :fy_id AND `voucher_type` != 'fy_closing'";
            $preParams['fy_id'] = $activeFyId;
        }
        $preRow = $this->db->fetchOne(
            "SELECT COALESCE(SUM(debit), 0) as pre_dr, COALESCE(SUM(credit), 0) as pre_cr
             FROM `ledger_entries`
             WHERE `company_id` = :comp_id{$fyFilterLe} AND `account_id` = :acc_id AND `voucher_date` < :st AND `is_cancelled` = 0",
            $preParams
        );
        $openingBalance = round($baseOpening + ((float)($preRow['pre_dr'] ?? 0) - (float)($preRow['pre_cr'] ?? 0)), 2);

        $perParams = ['comp_id' => $companyId, 'acc_id' => $accountId, 'st' => $fromDate, 'en' => $toDate];
        $leFySql = '';
        if ($activeFyId > 0) {
            $leFySql = " AND le.financial_year_id = :fy_id AND le.voucher_type != 'fy_closing'";
            $perParams['fy_id'] = $activeFyId;
        }
        $allEntries = $this->db->fetchAll(
            "SELECT le.*, a.account_name
             FROM `ledger_entries` le
             JOIN `accounts` a ON le.account_id = a.id
             WHERE le.company_id = :comp_id{$leFySql}
               AND le.account_id = :acc_id
               AND le.voucher_date BETWEEN :st AND :en
               AND le.is_cancelled = 0
             ORDER BY le.voucher_date ASC, le.id ASC",
            $perParams
        );

        $allEntries = $this->attachContraParticulars($companyId, $allEntries, [$accountId]);

        $running = $openingBalance;
        $totalDebit = 0.00;
        $totalCredit = 0.00;
        foreach ($allEntries as &$entry) {
            $dr = round((float)$entry['debit'], 2);
            $cr = round((float)$entry['credit'], 2);
            $running = round($running + $dr - $cr, 2);
            $entry['running_balance'] = $running;
            $totalDebit += $dr;
            $totalCredit += $cr;
        }
        unset($entry);
        $closingBalance = $running;

        $filtered = $allEntries;
        if ($search !== '') {
            $q = mb_strtolower($search);
            $filtered = array_values(array_filter($allEntries, static function (array $r) use ($q): bool {
                return str_contains(mb_strtolower((string)$r['voucher_number']), $q)
                    || str_contains(mb_strtolower((string)$r['particulars']), $q)
                    || str_contains(mb_strtolower((string)($r['narration'] ?? '')), $q)
                    || str_contains(mb_strtolower((string)$r['voucher_type_label']), $q);
            }));
        }

        if ($sortDir === 'desc') {
            $filtered = array_reverse($filtered);
        }

        $totalRows = count($filtered);
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $pagedRows = $exportAll ? $filtered : array_slice($filtered, ($page - 1) * $perPage, $perPage);

        return [
            'account' => $selectedAccount,
            'accounts' => $accounts,
            'groups' => $groups,
            'group_id' => $groupId,
            'party_type' => $partyType,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'financial_year_id' => $period['financial_year_id'],
            'financial_years' => $period['financial_years'],
            'opening_balance' => round($openingBalance, 2),
            'total_debit' => round($totalDebit, 2),
            'total_credit' => round($totalCredit, 2),
            'closing_balance' => round($closingBalance, 2),
            'rows' => $pagedRows,
            'total_rows' => $totalRows,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'sort_dir' => $sortDir,
            'search' => $search,
        ];
    }

    // =========================================================================
    // 5. PROFIT & LOSS ACCOUNT (Trading & P&L Statement with Prior Period Compare)
    // =========================================================================

    private function computeProfitAndLossCore(int $companyId, string $fromDate, string $toDate, bool $includeInventory = true, ?int $fyId = null): array
    {
        // Query all Income & Expense accounts with their actual ledger movements in [fromDate, toDate] (excluding fy_closing)
        $plParams = ['comp_id1' => $companyId, 'comp_id2' => $companyId, 'st' => $fromDate, 'en' => $toDate];
        $fyCond = " AND le.voucher_type != 'fy_closing'";
        if ($fyId && $fyId > 0) {
            $fyCond .= " AND le.financial_year_id = :fy_id";
            $plParams['fy_id'] = $fyId;
        }
        $rows = $this->db->fetchAll(
            "SELECT a.id, a.account_name, a.group_id, ag.name as group_name, ag.category,
                    COALESCE(SUM(le.debit), 0) as total_debit,
                    COALESCE(SUM(le.credit), 0) as total_credit
             FROM `accounts` a
             JOIN `account_groups` ag ON a.group_id = ag.id
             LEFT JOIN `ledger_entries` le
                ON le.account_id = a.id
               AND le.company_id = :comp_id1
               AND le.voucher_date BETWEEN :st AND :en
               AND le.is_cancelled = 0{$fyCond}
             WHERE a.company_id = :comp_id2
               AND a.is_deleted = 0
               AND ag.category IN ('income', 'expenses')
             GROUP BY a.id, a.account_name, a.group_id, ag.name, ag.category
             ORDER BY a.group_id ASC, a.account_name ASC",
            $plParams
        );

        $directIncomes = [];      // Group 13 (Sales Accounts), Group 14 (Direct Income)
        $indirectIncomes = [];    // Group 15 (Indirect Income) or other income groups
        $directExpenses = [];     // Group 16 (Purchase Accounts), Group 17 (Direct Expenses)
        $indirectExpenses = [];   // Group 18 (Indirect Expenses) or other expense groups

        $totalDirectIncome = 0.00;
        $totalIndirectIncome = 0.00;
        $totalDirectExpense = 0.00;
        $totalIndirectExpense = 0.00;

        foreach ($rows as $r) {
            $gid = (int)$r['group_id'];
            $cat = (string)$r['category'];
            $dr = round((float)$r['total_debit'], 2);
            $cr = round((float)$r['total_credit'], 2);

            if ($cat === 'income') {
                // Income natural side is Credit (CR - DR). Sales Return has DR so it naturally reduces net sales.
                $net = round($cr - $dr, 2);
                if (abs($net) < 0.005) {
                    continue;
                }
                $item = [
                    'account_id' => (int)$r['id'],
                    'account_name' => (string)$r['account_name'],
                    'group_id' => $gid,
                    'group_name' => (string)$r['group_name'],
                    'amount' => $net,
                ];
                if ($gid === 13 || $gid === 14 || stripos($r['group_name'], 'sales') !== false || stripos($r['group_name'], 'direct') !== false) {
                    $directIncomes[] = $item;
                    $totalDirectIncome = round($totalDirectIncome + $net, 2);
                } else {
                    $indirectIncomes[] = $item;
                    $totalIndirectIncome = round($totalIndirectIncome + $net, 2);
                }
            } else {
                // Expense natural side is Debit (DR - CR). Purchase Return has CR so it naturally reduces net purchases.
                $net = round($dr - $cr, 2);
                if (abs($net) < 0.005) {
                    continue;
                }
                $item = [
                    'account_id' => (int)$r['id'],
                    'account_name' => (string)$r['account_name'],
                    'group_id' => $gid,
                    'group_name' => (string)$r['group_name'],
                    'amount' => $net,
                ];
                if ($gid === 16 || $gid === 17 || stripos($r['group_name'], 'purchase') !== false || stripos($r['group_name'], 'direct') !== false) {
                    $directExpenses[] = $item;
                    $totalDirectExpense = round($totalDirectExpense + $net, 2);
                } else {
                    $indirectExpenses[] = $item;
                    $totalIndirectExpense = round($totalIndirectExpense + $net, 2);
                }
            }
        }

        // Periodic Inventory Stock Valuation (Snapshot-anchored for carried-forward FYs!)
        $openingStock = 0.00;
        $closingStock = 0.00;
        if ($includeInventory) {
            $snapId = ($fyId && $fyId > 0) ? StockEngine::getActiveOpeningSnapshotId($companyId, $fyId) : null;
            if ($fyId && $fyId > 0 && $snapId !== null) {
                $openingStock = round((float)$this->db->fetchValue(
                    "SELECT COALESCE(SUM(`opening_value`), 0) FROM `fy_opening_stock_batches`
                     WHERE `company_id` = :cid AND `snapshot_id` = :sid AND `opening_qty` > 0",
                    ['cid' => $companyId, 'sid' => $snapId]
                ), 2);
                $closingStock = StockEngine::getTotalStockAssetValue($companyId, $fyId, $toDate);
            } else {
                $dayBefore = date('Y-m-d', strtotime($fromDate . ' -1 day'));
                $stockBeforePeriod = $this->getStockValuationAsOf($companyId, $dayBefore);
                $openingEntriesInPeriod = round((float)$this->db->fetchValue(
                    "SELECT COALESCE(SUM(
                        CASE WHEN sm.total_value > 0 THEN sm.total_value
                             ELSE ROUND(sm.qty_in * COALESCE(NULLIF(sm.rate, 0), NULLIF(i.purchase_rate, 0), 0), 2)
                        END
                     ), 0)
                     FROM `stock_movements` sm
                     JOIN `items` i ON sm.item_id = i.id AND i.is_deleted = 0
                     WHERE sm.company_id = :comp_id
                       AND sm.transaction_type = 'opening'
                       AND sm.is_cancelled = 0
                       AND sm.transaction_date BETWEEN :st AND :en",
                    ['comp_id' => $companyId, 'st' => $fromDate, 'en' => $toDate]
                ), 2);
                $openingStock = round($stockBeforePeriod + $openingEntriesInPeriod, 2);
                $closingStock = ($fyId && $fyId > 0)
                    ? StockEngine::getTotalStockAssetValue($companyId, $fyId, $toDate)
                    : $this->getStockValuationAsOf($companyId, $toDate);
            }
        }

        // Trading Account: Gross Profit = (Direct Income + Closing Stock) - (Opening Stock + Direct Expenses)
        $costOfGoodsSold = round($openingStock + $totalDirectExpense - $closingStock, 2);
        $grossProfit = round($totalDirectIncome - $costOfGoodsSold, 2);

        // Net Profit = Gross Profit + Indirect Income - Indirect Expenses
        $netProfit = round($grossProfit + $totalIndirectIncome - $totalIndirectExpense, 2);

        // Pure ledger profit (without periodic inventory valuation) for transparency
        $ledgerNetProfit = round(($totalDirectIncome + $totalIndirectIncome) - ($totalDirectExpense + $totalIndirectExpense), 2);

        return [
            'direct_incomes' => $directIncomes,
            'indirect_incomes' => $indirectIncomes,
            'direct_expenses' => $directExpenses,
            'indirect_expenses' => $indirectExpenses,
            'total_direct_income' => $totalDirectIncome,
            'total_indirect_income' => $totalIndirectIncome,
            'total_income' => round($totalDirectIncome + $totalIndirectIncome, 2),
            'total_direct_expense' => $totalDirectExpense,
            'total_indirect_expense' => $totalIndirectExpense,
            'total_expense' => round($totalDirectExpense + $totalIndirectExpense, 2),
            'opening_stock' => $openingStock,
            'closing_stock' => $closingStock,
            'cost_of_goods_sold' => $costOfGoodsSold,
            'gross_profit' => $grossProfit,
            'net_profit' => $netProfit,
            'ledger_net_profit' => $ledgerNetProfit,
        ];
    }

    public function getProfitAndLoss(int $companyId, array $filters): array
    {
        $period = $this->resolvePeriod(
            $companyId,
            isset($filters['financial_year_id']) ? (int)$filters['financial_year_id'] : null,
            $filters['from_date'] ?? null,
            $filters['to_date'] ?? null,
            true
        );
        $fromDate = $period['from_date'];
        $toDate = $period['to_date'];
        $includeInventory = !isset($filters['include_inventory']) || (string)$filters['include_inventory'] !== '0';
        $comparePrev = !empty($filters['compare_prev']);

        $activeFyId = (int)$period['financial_year_id'];
        $current = $this->computeProfitAndLossCore($companyId, $fromDate, $toDate, $includeInventory, $activeFyId > 0 ? $activeFyId : null);

        $prev = null;
        $prevFrom = date('Y-m-d', strtotime($fromDate . ' -1 year'));
        $prevTo = date('Y-m-d', strtotime($toDate . ' -1 year'));
        if ($comparePrev) {
            $prevFyId = !empty($period['selected_fy']['previous_fy_id']) ? (int)$period['selected_fy']['previous_fy_id'] : null;
            $prev = $this->computeProfitAndLossCore($companyId, $prevFrom, $prevTo, $includeInventory, $prevFyId);
        }

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'financial_year_id' => $period['financial_year_id'],
            'financial_years' => $period['financial_years'],
            'include_inventory' => $includeInventory,
            'compare_prev' => $comparePrev,
            'prev_from_date' => $prevFrom,
            'prev_to_date' => $prevTo,
            'current' => $current,
            'previous' => $prev,
        ];
    }

    // =========================================================================
    // 6. TRIAL BALANCE (Group-Wise Opening, Period & Closing Dr/Cr)
    // =========================================================================

    public function getTrialBalance(int $companyId, array $filters): array
    {
        AccountingEngine::syncPartialCreditLedgerEntries($companyId);

        $period = $this->resolvePeriod(
            $companyId,
            isset($filters['financial_year_id']) ? (int)$filters['financial_year_id'] : null,
            $filters['from_date'] ?? null,
            $filters['as_on_date'] ?? ($filters['to_date'] ?? null),
            true
        );

        $activeFyId = (int)$period['financial_year_id'];
        $snapOpenMap = $activeFyId > 0 ? FyOpeningSnapshotService::getAccountOpeningMap($companyId, $activeFyId) : null;
        $hasSnap = ($snapOpenMap !== null);

        $fromDate = $period['from_date'];
        $toDate = $period['to_date'];
        $showZero = !empty($filters['show_zero']);
        $groupFilter = (int)($filters['group_id'] ?? 0);
        $search = trim((string)($filters['search'] ?? ''));

        $where = "a.company_id = :comp_id_a AND a.is_deleted = 0";
        $params = [
            'comp_id_pre' => $companyId,
            'pre_dt' => $fromDate,
            'comp_id_per' => $companyId,
            'per_st' => $fromDate,
            'per_en' => $toDate,
            'comp_id_a' => $companyId,
        ];
        $preFyFilter = " AND voucher_type != 'fy_closing'";
        $perFyFilter = " AND voucher_type != 'fy_closing'";
        if ($activeFyId > 0) {
            $preFyFilter .= " AND financial_year_id = :fy_id_pre";
            $perFyFilter .= " AND financial_year_id = :fy_id_per";
            $params['fy_id_pre'] = $activeFyId;
            $params['fy_id_per'] = $activeFyId;
        }
        if ($groupFilter > 0) {
            $where .= " AND a.group_id = :gid";
            $params['gid'] = $groupFilter;
        }
        if ($search !== '') {
            $where .= " AND (a.account_name LIKE :s1 OR ag.name LIKE :s2)";
            $like = "%{$search}%";
            $params['s1'] = $like;
            $params['s2'] = $like;
        }

        $sql = "SELECT a.id, a.account_name, a.group_id, ag.name as group_name, ag.category,
                       a.opening_balance, a.balance_type,
                       COALESCE(pre.pre_debit, 0) as pre_debit,
                       COALESCE(pre.pre_credit, 0) as pre_credit,
                       COALESCE(per.period_debit, 0) as period_debit,
                       COALESCE(per.period_credit, 0) as period_credit
                FROM `accounts` a
                JOIN `account_groups` ag ON a.group_id = ag.id
                LEFT JOIN (
                    SELECT account_id, SUM(debit) as pre_debit, SUM(credit) as pre_credit
                    FROM `ledger_entries`
                    WHERE company_id = :comp_id_pre AND is_cancelled = 0 AND voucher_date < :pre_dt{$preFyFilter}
                    GROUP BY account_id
                ) pre ON pre.account_id = a.id
                LEFT JOIN (
                    SELECT account_id, SUM(debit) as period_debit, SUM(credit) as period_credit
                    FROM `ledger_entries`
                    WHERE company_id = :comp_id_per AND is_cancelled = 0 AND voucher_date BETWEEN :per_st AND :per_en{$perFyFilter}
                    GROUP BY account_id
                ) per ON per.account_id = a.id
                WHERE {$where}
                ORDER BY FIELD(ag.category, 'assets', 'liabilities', 'capital', 'income', 'expenses'), ag.id ASC, a.account_name ASC";

        $rawAccounts = $this->db->fetchAll($sql, $params);

        $grouped = [];
        $flatRows = [];
        $totals = [
            'opening_debit' => 0.00,
            'opening_credit' => 0.00,
            'period_debit' => 0.00,
            'period_credit' => 0.00,
            'closing_debit' => 0.00,
            'closing_credit' => 0.00,
        ];

        foreach ($rawAccounts as $a) {
            $aid = (int)$a['id'];
            $isNom = in_array((string)$a['category'], ['income', 'expenses'], true);
            if ($hasSnap) {
                $baseOpen = $isNom ? 0.00 : (float)($snapOpenMap[$aid] ?? 0.00);
            } else {
                $baseOpen = (($a['balance_type'] ?? 'DR') === 'DR')
                    ? (float)$a['opening_balance']
                    : -(float)$a['opening_balance'];
            }
            $openingNet = round($baseOpen + ((float)$a['pre_debit'] - (float)$a['pre_credit']), 2);
            $openingDr = $openingNet > 0 ? $openingNet : 0.00;
            $openingCr = $openingNet < 0 ? abs($openingNet) : 0.00;

            $periodDr = round((float)$a['period_debit'], 2);
            $periodCr = round((float)$a['period_credit'], 2);

            $closingNet = round($openingNet + $periodDr - $periodCr, 2);
            $closingDr = $closingNet > 0 ? $closingNet : 0.00;
            $closingCr = $closingNet < 0 ? abs($closingNet) : 0.00;

            $isAllZero = ($openingDr == 0.0 && $openingCr == 0.0 && $periodDr == 0.0 && $periodCr == 0.0 && $closingDr == 0.0 && $closingCr == 0.0);
            if (!$showZero && $isAllZero) {
                continue;
            }

            $row = [
                'account_id' => (int)$a['id'],
                'account_name' => (string)$a['account_name'],
                'group_id' => (int)$a['group_id'],
                'group_name' => (string)$a['group_name'],
                'category' => (string)$a['category'],
                'opening_debit' => $openingDr,
                'opening_credit' => $openingCr,
                'period_debit' => $periodDr,
                'period_credit' => $periodCr,
                'closing_debit' => $closingDr,
                'closing_credit' => $closingCr,
            ];

            $gid = (int)$a['group_id'];
            if (!isset($grouped[$gid])) {
                $grouped[$gid] = [
                    'group_id' => $gid,
                    'group_name' => (string)$a['group_name'],
                    'category' => (string)$a['category'],
                    'accounts' => [],
                    'opening_debit' => 0.00,
                    'opening_credit' => 0.00,
                    'period_debit' => 0.00,
                    'period_credit' => 0.00,
                    'closing_debit' => 0.00,
                    'closing_credit' => 0.00,
                ];
            }

            $grouped[$gid]['accounts'][] = $row;
            $grouped[$gid]['opening_debit'] = round($grouped[$gid]['opening_debit'] + $openingDr, 2);
            $grouped[$gid]['opening_credit'] = round($grouped[$gid]['opening_credit'] + $openingCr, 2);
            $grouped[$gid]['period_debit'] = round($grouped[$gid]['period_debit'] + $periodDr, 2);
            $grouped[$gid]['period_credit'] = round($grouped[$gid]['period_credit'] + $periodCr, 2);
            $grouped[$gid]['closing_debit'] = round($grouped[$gid]['closing_debit'] + $closingDr, 2);
            $grouped[$gid]['closing_credit'] = round($grouped[$gid]['closing_credit'] + $closingCr, 2);

            $totals['opening_debit'] = round($totals['opening_debit'] + $openingDr, 2);
            $totals['opening_credit'] = round($totals['opening_credit'] + $openingCr, 2);
            $totals['period_debit'] = round($totals['period_debit'] + $periodDr, 2);
            $totals['period_credit'] = round($totals['period_credit'] + $periodCr, 2);
            $totals['closing_debit'] = round($totals['closing_debit'] + $closingDr, 2);
            $totals['closing_credit'] = round($totals['closing_credit'] + $closingCr, 2);

            $flatRows[] = $row;
        }

        $closingDiff = round(abs($totals['closing_debit'] - $totals['closing_credit']), 2);

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'financial_year_id' => $period['financial_year_id'],
            'financial_years' => $period['financial_years'],
            'show_zero' => $showZero,
            'group_id' => $groupFilter,
            'search' => $search,
            'groups_list' => $this->getAccountGroups($companyId),
            'grouped' => array_values($grouped),
            'flat_rows' => $flatRows,
            'totals' => $totals,
            'difference' => $closingDiff,
            'is_balanced' => $closingDiff < 0.01,
        ];
    }

    // =========================================================================
    // 7. BALANCE SHEET (Statement of Financial Position As-On Date)
    // =========================================================================

    private function computeBalanceSheetCore(int $companyId, string $fyStart, string $asOnDate, bool $includeInventory = true, ?int $fyId = null): array
    {
        $snapOpenMap = ($fyId && $fyId > 0) ? FyOpeningSnapshotService::getAccountOpeningMap($companyId, $fyId) : null;
        $hasSnap = ($snapOpenMap !== null);

        $bsParams = ['comp_id1' => $companyId, 'comp_id2' => $companyId, 'as_on' => $asOnDate];
        $leScope = " AND le.voucher_type != 'fy_closing'";
        if ($hasSnap && $fyId) {
            // Snapshot-anchored mode: only sum movements inside this FY up to asOnDate (zero cross-year double counting!)
            $leScope .= " AND le.financial_year_id = :fy_id";
            $bsParams['fy_id'] = $fyId;
        }

        // All accounts with balance up to asOnDate
        $rows = $this->db->fetchAll(
            "SELECT a.id, a.account_name, a.group_id, ag.name as group_name, ag.category,
                    a.opening_balance, a.balance_type,
                    COALESCE(SUM(le.debit), 0) as total_debit,
                    COALESCE(SUM(le.credit), 0) as total_credit
             FROM `accounts` a
             JOIN `account_groups` ag ON a.group_id = ag.id
             LEFT JOIN `ledger_entries` le
                ON le.account_id = a.id
               AND le.company_id = :comp_id1
               AND le.voucher_date <= :as_on
               AND le.is_cancelled = 0{$leScope}
             WHERE a.company_id = :comp_id2
               AND a.is_deleted = 0
             GROUP BY a.id, a.account_name, a.group_id, ag.name, ag.category, a.opening_balance, a.balance_type
             ORDER BY ag.id ASC, a.account_name ASC",
            $bsParams
        );

        $assetGroups = [];
        $liabilityGroups = [];
        $totalAssets = 0.00;
        $totalLiabilitiesEquity = 0.00;

        // Track prior periods retained profit ONLY in legacy (non-snapshot) mode;
        // in snapshot-anchored mode, prior profits are already cleanly carried inside Retained Earnings / Capital opening balance!
        $priorPeriodsRetained = 0.00;
        if (!$hasSnap) {
            $priorPlRow = $this->db->fetchOne(
                "SELECT COALESCE(SUM(CASE WHEN ag.category = 'income' THEN (le.credit - le.debit) ELSE 0 END), 0)
                      - COALESCE(SUM(CASE WHEN ag.category = 'expenses' THEN (le.debit - le.credit) ELSE 0 END), 0) as net_prior
                 FROM `ledger_entries` le
                 JOIN `accounts` a ON le.account_id = a.id AND a.is_deleted = 0
                 JOIN `account_groups` ag ON a.group_id = ag.id
                 WHERE le.company_id = :comp_id
                   AND le.is_cancelled = 0
                   AND le.voucher_type != 'fy_closing'
                   AND le.voucher_date < :fy_start
                   AND ag.category IN ('income', 'expenses')",
                ['comp_id' => $companyId, 'fy_start' => $fyStart]
            );
            $priorPeriodsRetained = round((float)($priorPlRow['net_prior'] ?? 0), 2);

            foreach ($rows as $r) {
                if ($r['category'] === 'income' || $r['category'] === 'expenses') {
                    $ob = (float)$r['opening_balance'];
                    if ($ob != 0.0) {
                        $signedCr = (($r['balance_type'] ?? 'DR') === 'CR') ? $ob : -$ob;
                        $priorPeriodsRetained = round($priorPeriodsRetained + $signedCr, 2);
                    }
                }
            }
        }

        // Current period P&L (aligned identically with Profit & Loss Account!)
        $plCurrent = $this->computeProfitAndLossCore($companyId, $fyStart, $asOnDate, $includeInventory, $fyId);
        $currentPeriodNetProfit = $plCurrent['net_profit'];
        $closingStockValue = $includeInventory ? $plCurrent['closing_stock'] : 0.00;
        // In snapshot-anchored FYs, opening stock is part of the carried-forward Inventory Opening Reserve equal to snapshot opening stock
        $openingStockReserve = 0.00;
        if ($includeInventory) {
            $openingStockReserve = $hasSnap
                ? $plCurrent['opening_stock']
                : $this->getUnpostedOpeningStockValue($companyId, $asOnDate);
        }

        foreach ($rows as $r) {
            $cat = (string)$r['category'];
            if ($cat === 'income' || $cat === 'expenses') {
                continue; // Handled via Retained Earnings & Current Period Profit/Loss
            }

            $aid = (int)$r['id'];
            if ($hasSnap) {
                $baseOpen = (float)($snapOpenMap[$aid] ?? 0.00);
            } else {
                $baseOpen = (($r['balance_type'] ?? 'DR') === 'DR')
                    ? (float)$r['opening_balance']
                    : -(float)$r['opening_balance'];
            }
            // Signed DR balance: positive = DR, negative = CR
            $netDr = round($baseOpen + ((float)$r['total_debit'] - (float)$r['total_credit']), 2);
            if (abs($netDr) < 0.005) {
                continue;
            }

            $gid = (int)$r['group_id'];
            $gName = (string)$r['group_name'];

            if ($cat === 'assets') {
                // Standard Asset (positive DR -> Asset side; if CR e.g. customer advance -> still shown clearly under its group or contra-asset; keeping natural sign under group ensures exact equation!)
                if (!isset($assetGroups[$gid])) {
                    $assetGroups[$gid] = [
                        'group_id' => $gid,
                        'group_name' => $gName,
                        'category' => 'assets',
                        'accounts' => [],
                        'total' => 0.00,
                    ];
                }
                $assetGroups[$gid]['accounts'][] = [
                    'account_id' => (int)$r['id'],
                    'account_name' => (string)$r['account_name'],
                    'amount' => $netDr,
                ];
                $assetGroups[$gid]['total'] = round($assetGroups[$gid]['total'] + $netDr, 2);
                $totalAssets = round($totalAssets + $netDr, 2);
            } else {
                // Liabilities & Capital: natural side is Credit (-netDr)
                $netCr = round(-$netDr, 2);
                if (!isset($liabilityGroups[$gid])) {
                    $liabilityGroups[$gid] = [
                        'group_id' => $gid,
                        'group_name' => $gName,
                        'category' => $cat,
                        'accounts' => [],
                        'total' => 0.00,
                    ];
                }
                $liabilityGroups[$gid]['accounts'][] = [
                    'account_id' => (int)$r['id'],
                    'account_name' => (string)$r['account_name'],
                    'amount' => $netCr,
                ];
                $liabilityGroups[$gid]['total'] = round($liabilityGroups[$gid]['total'] + $netCr, 2);
                $totalLiabilitiesEquity = round($totalLiabilitiesEquity + $netCr, 2);
            }
        }

        // Add Closing Stock / Inventory to Assets (under Group 4: Stock-in-Hand) when inventory valuation is active
        if ($includeInventory && abs($closingStockValue) >= 0.005) {
            if (!isset($assetGroups[4])) {
                $assetGroups[4] = [
                    'group_id' => 4,
                    'group_name' => 'Stock-in-Hand (Closing Inventory)',
                    'category' => 'assets',
                    'accounts' => [],
                    'total' => 0.00,
                ];
            }
            $assetGroups[4]['accounts'][] = [
                'account_id' => 0,
                'account_name' => 'Closing Stock Valuation (as of ' . formatDate($asOnDate) . ')',
                'amount' => $closingStockValue,
                'custom_url' => url('/reports/stock'),
            ];
            $assetGroups[4]['total'] = round($assetGroups[4]['total'] + $closingStockValue, 2);
            $totalAssets = round($totalAssets + $closingStockValue, 2);
        }

        // Add Reserves, Retained Earnings & Current Period Profit/Loss to Liabilities & Equity
        $equityAdditions = [];
        if ($includeInventory && abs($openingStockReserve) >= 0.005) {
            $equityAdditions[] = [
                'account_id' => 0,
                'account_name' => 'Opening Stock Inventory Reserve',
                'amount' => $openingStockReserve,
                'custom_url' => url('/settings/opening-stock'),
            ];
            $totalLiabilitiesEquity = round($totalLiabilitiesEquity + $openingStockReserve, 2);
        }
        if (abs($priorPeriodsRetained) >= 0.005) {
            $equityAdditions[] = [
                'account_id' => 0,
                'account_name' => 'Retained Earnings (Prior Periods)',
                'amount' => $priorPeriodsRetained,
                'custom_url' => url('/reports/accounts/profit-loss'),
            ];
            $totalLiabilitiesEquity = round($totalLiabilitiesEquity + $priorPeriodsRetained, 2);
        }
        // Always show Current Period Profit & Loss line
        $equityAdditions[] = [
            'account_id' => 0,
            'account_name' => $currentPeriodNetProfit >= 0 ? 'Current Period Net Profit' : 'Current Period Net Loss',
            'amount' => $currentPeriodNetProfit,
            'custom_url' => url('/reports/accounts/profit-loss?from_date=' . urlencode($fyStart) . '&to_date=' . urlencode($asOnDate)),
        ];
        $totalLiabilitiesEquity = round($totalLiabilitiesEquity + $currentPeriodNetProfit, 2);

        $reservesGroup = [
            'group_id' => 9999,
            'group_name' => 'Reserves, Surplus & Profit/Loss',
            'category' => 'capital',
            'accounts' => $equityAdditions,
            'total' => round(array_sum(array_column($equityAdditions, 'amount')), 2),
        ];

        // Order Liabilities: Capital groups first, then Reserves & P&L, then Liabilities
        $orderedLiabilities = [];
        foreach ($liabilityGroups as $g) {
            if ($g['category'] === 'capital') {
                $orderedLiabilities[] = $g;
            }
        }
        $orderedLiabilities[] = $reservesGroup;
        foreach ($liabilityGroups as $g) {
            if ($g['category'] !== 'capital') {
                $orderedLiabilities[] = $g;
            }
        }

        // Order Assets: Fixed Assets first, then Current Assets & Stock
        ksort($assetGroups);
        $orderedAssets = array_values($assetGroups);

        $difference = round($totalAssets - $totalLiabilitiesEquity, 2);

        return [
            'liabilities' => $orderedLiabilities,
            'assets' => $orderedAssets,
            'total_liabilities_equity' => $totalLiabilitiesEquity,
            'total_assets' => $totalAssets,
            'difference' => $difference,
            'is_balanced' => abs($difference) < 0.01,
            'closing_stock' => $closingStockValue,
            'current_net_profit' => $currentPeriodNetProfit,
        ];
    }

    public function getBalanceSheet(int $companyId, array $filters): array
    {
        AccountingEngine::syncPartialCreditLedgerEntries($companyId);

        $period = $this->resolvePeriod(
            $companyId,
            isset($filters['financial_year_id']) ? (int)$filters['financial_year_id'] : null,
            null,
            $filters['as_on_date'] ?? null,
            true
        );

        $fyStart = $period['from_date'];
        $asOnDate = parseDateToDb($filters['as_on_date'] ?? null) ?: $period['to_date'];
        $includeInventory = !isset($filters['include_inventory']) || (string)$filters['include_inventory'] !== '0';
        $comparePrev = !empty($filters['compare_prev']);

        $activeFyId = (int)$period['financial_year_id'];
        $current = $this->computeBalanceSheetCore($companyId, $fyStart, $asOnDate, $includeInventory, $activeFyId > 0 ? $activeFyId : null);

        $prev = null;
        $prevFyStart = date('Y-m-d', strtotime($fyStart . ' -1 year'));
        $prevAsOn = date('Y-m-d', strtotime($asOnDate . ' -1 year'));
        if ($comparePrev) {
            $prevFyId = !empty($period['selected_fy']['previous_fy_id']) ? (int)$period['selected_fy']['previous_fy_id'] : null;
            $prev = $this->computeBalanceSheetCore($companyId, $prevFyStart, $prevAsOn, $includeInventory, $prevFyId);
        }

        return [
            'fy_start' => $fyStart,
            'as_on_date' => $asOnDate,
            'financial_year_id' => $period['financial_year_id'],
            'financial_years' => $period['financial_years'],
            'include_inventory' => $includeInventory,
            'compare_prev' => $comparePrev,
            'prev_as_on_date' => $prevAsOn,
            'current' => $current,
            'previous' => $prev,
        ];
    }
}
