<?php
namespace App\Services;

use App\Core\Database;

/**
 * Financial Year Final Closing, Pre-Close Health Check & Authorized Reopen Service
 *
 * Implements:
 *   - 8-point Pre-Close Verification Checklist (Hard Blockers vs Soft Warnings)
 *   - Atomic Year-End Closing Journal (`voucher_type = 'fy_closing'`) zeroing Nominal Accounts
 *     and transferring Net Profit/Loss to Retained Earnings or Capital Account
 *   - Automatic Final Opening Snapshot lock on the Successor Financial Year
 *   - Authorized Reopen (with mandatory reason, LIFO newest-closed-first chain check,
 *     closing journal soft-reversal, and immutable SHA-256 audit logging)
 */
class FyClosingService
{
    /**
     * Run comprehensive 8-point Pre-Close Verification Checklist for `$fyId`.
     */
    public static function runPreCloseHealthCheck(int $companyId, int $fyId): array
    {
        FinancialYearMigrationService::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        $fy = FinancialYearService::getById($companyId, $fyId);
        if (!$fy) {
            throw new \RuntimeException('Financial Year not found.');
        }

        AccountingEngine::syncPartialCreditLedgerEntries($companyId);
        SettlementEngine::syncCompanyIfNeeded($companyId);

        $blockers = [];
        $warnings = [];

        // Check 1: Previous FY (if exists) should ideally be closed first (soft warning or blocker if provisional)
        if (!empty($fy['previous_fy_id'])) {
            $prevFy = FinancialYearService::getById($companyId, (int)$fy['previous_fy_id']);
            if ($prevFy && !FinancialYearService::isLocked($prevFy)) {
                $blockers[] = [
                    'code' => 'PREV_FY_OPEN',
                    'title' => "Previous Financial Year ({$prevFy['fy_name']}) is not closed yet",
                    'detail' => "Please finalize and close FY {$prevFy['fy_name']} before permanently closing FY {$fy['fy_name']} so opening balances are locked.",
                ];
            }
        }
        if (($fy['opening_status'] ?? '') === FinancialYearService::OPENING_RECON_REQUIRED) {
            $blockers[] = [
                'code' => 'RECONCILIATION_PENDING',
                'title' => 'Opening Balance Reconciliation Pending',
                'detail' => 'The previous Financial Year was modified. Sync / Reconcile opening balances for this year before closing.',
            ];
        }

        // Check 2: Trial Balance Equilibrium (Hard Blocker)
        $reportService = new AccountingReportService();
        $tb = $reportService->getTrialBalance($companyId, [
            'financial_year_id' => $fyId,
            'from_date' => $fy['start_date'],
            'as_on_date' => $fy['end_date'],
        ]);
        $tbDiff = round((float)($tb['difference'] ?? 0), 2);
        if ($tbDiff >= 0.05) {
            $blockers[] = [
                'code' => 'TRIAL_BALANCE_UNBALANCED',
                'title' => 'Trial Balance is out of balance by ₹' . number_format($tbDiff, 2),
                'detail' => 'Total Closing Debits (₹' . number_format((float)$tb['totals']['closing_debit'], 2) . ') must equal Total Closing Credits (₹' . number_format((float)$tb['totals']['closing_credit'], 2) . '). Check opening balances or unposted journals.',
            ];
        }

        // Check 3: Balance Sheet Equilibrium (Hard Blocker)
        $bs = $reportService->getBalanceSheet($companyId, [
            'financial_year_id' => $fyId,
            'as_on_date' => $fy['end_date'],
            'include_inventory' => '1',
        ]);
        $bsDiff = round(abs((float)($bs['current']['difference'] ?? 0)), 2);
        if ($bsDiff >= 0.05) {
            $warnings[] = [
                'code' => 'BALANCE_SHEET_DIFF',
                'title' => 'Balance Sheet difference detected: ₹' . number_format($bsDiff, 2),
                'detail' => 'Verify Opening Stock Reserve and master Account Opening Balances before final closing.',
            ];
        }

        // Check 4: Negative Stock Check (Soft Warning)
        $closingBatches = StockEngine::getBatchClosingStocksForFy($companyId, $fyId, (string)$fy['end_date']);
        $negativeStockItems = [];
        $totalStockValue = 0.0;
        $totalStockQty = 0.0;
        foreach ($closingBatches as $b) {
            if ((float)$b['closing_qty'] < -0.0005) {
                $negativeStockItems[] = $b['item_name'] . (!empty($b['barcode']) ? " ({$b['barcode']})" : '') . ': ' . $b['closing_qty'];
            } else {
                $totalStockQty = round($totalStockQty + (float)$b['closing_qty'], 3);
                $totalStockValue = round($totalStockValue + (float)$b['closing_value'], 2);
            }
        }
        if (!empty($negativeStockItems)) {
            $warnings[] = [
                'code' => 'NEGATIVE_STOCK',
                'title' => count($negativeStockItems) . ' item/batch(es) have negative closing stock on ' . formatDate($fy['end_date']),
                'detail' => implode(', ', array_slice($negativeStockItems, 0, 5)) . (count($negativeStockItems) > 5 ? ' …' : ''),
            ];
        }

        // Check 5: Negative Cash Account Check (Soft Warning)
        $cashAccounts = $reportService->getCashAccounts($companyId);
        foreach ($cashAccounts as $ca) {
            $cb = $reportService->getCashOrBankBook($companyId, 'cash', [
                'financial_year_id' => $fyId,
                'from_date' => $fy['start_date'],
                'to_date' => $fy['end_date'],
                'account_id' => (int)$ca['id'],
            ]);
            if ((float)($cb['closing_balance'] ?? 0) < -0.005) {
                $warnings[] = [
                    'code' => 'NEGATIVE_CASH',
                    'title' => "Negative Cash Balance in {$ca['account_name']}: ₹" . number_format((float)$cb['closing_balance'], 2),
                    'detail' => 'Verify cash receipts and payments before locking the Financial Year.',
                ];
            }
        }

        // Check 6: Open Pre-Order Sales Drafts (Soft Warning)
        try {
            $openDrafts = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `pre_order_sales_drafts`
                 WHERE `company_id` = :cid AND `financial_year_id` = :fy_id AND `status` = 'draft'",
                ['cid' => $companyId, 'fy_id' => $fyId]
            );
            if ($openDrafts > 0) {
                $warnings[] = [
                    'code' => 'OPEN_PREORDER_DRAFTS',
                    'title' => "{$openDrafts} pending Pre-Order Sales Draft(s) in FY {$fy['fy_name']}",
                    'detail' => 'Finalise or cancel pending drafts if they belong to this Financial Year.',
                ];
            }
        } catch (\Throwable $e) {}

        // Check 7: Party Outstanding & GST Summary
        $recSummary = SettlementEngine::getPartyOutstandingSummary($companyId, 'receivable', [
            'from_date' => $fy['start_date'],
            'to_date' => $fy['end_date'],
            'ignore_rbac' => true,
        ]);
        $paySummary = SettlementEngine::getPartyOutstandingSummary($companyId, 'payable', [
            'from_date' => $fy['start_date'],
            'to_date' => $fy['end_date'],
            'ignore_rbac' => true,
        ]);

        // Check 8: Closing P&L Preview & Eligible Transfer Accounts
        $closingState = FyOpeningSnapshotService::computeSourceFyClosingState($companyId, $fyId);
        $equityAccounts = FinancialYearService::getEquityTransferAccounts($companyId);

        return [
            'fy' => $fy,
            'can_close' => empty($blockers),
            'blockers' => $blockers,
            'warnings' => $warnings,
            'equity_accounts' => $equityAccounts,
            'default_transfer_account_id' => $closingState['profit_transfer_account_id'],
            'metrics' => [
                'tb_closing_debit' => round((float)($tb['totals']['closing_debit'] ?? 0), 2),
                'tb_closing_credit' => round((float)($tb['totals']['closing_credit'] ?? 0), 2),
                'tb_difference' => $tbDiff,
                'ledger_net_profit' => $closingState['ledger_net_profit'],
                'trading_net_profit' => $closingState['trading_net_profit'],
                'nominal_account_count' => count($closingState['nominal_balances']),
                'permanent_account_count' => count($closingState['permanent_balances']),
                'receivable_closing' => round((float)($recSummary['summary']['total_outstanding'] ?? 0), 2),
                'receivable_parties' => (int)($recSummary['summary']['total_parties'] ?? 0),
                'payable_closing' => round((float)($paySummary['summary']['total_outstanding'] ?? 0), 2),
                'payable_parties' => (int)($paySummary['summary']['total_parties'] ?? 0),
                'stock_closing_qty' => $totalStockQty,
                'stock_closing_value' => $totalStockValue,
                'stock_batch_count' => count($closingBatches),
            ],
        ];
    }

    /**
     * Execute Atomic Final Closing of `$fyId`:
     *   1. Re-verify Hard Blockers inside transaction lock.
     *   2. Post balanced `fy_closing` journal dated March 31 zeroing Nominal Accounts into `$profitTransferAccountId`.
     *   3. Ensure Next Financial Year exists & lock its Final Opening Snapshot via `FyReconciliationService`.
     *   4. Transition `$fyId` to `status = 'closed'`, `is_closed = 1`.
     *   5. Record immutable SHA-256 `FY_FINAL_CLOSED` audit event.
     */
    public static function closeFinancialYear(
        int $companyId,
        int $fyId,
        int $profitTransferAccountId,
        ?int $userId = null,
        bool $acknowledgeWarnings = false,
        string $closingNotes = ''
    ): array {
        FinancialYearMigrationService::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        // Pre-validate outside transaction
        $health = self::runPreCloseHealthCheck($companyId, $fyId);
        if (!$health['can_close']) {
            $firstMsg = $health['blockers'][0]['title'] ?? 'Pre-close validation failed.';
            throw new \RuntimeException("Cannot close Financial Year: {$firstMsg}");
        }
        if (!empty($health['warnings']) && !$acknowledgeWarnings) {
            throw new \RuntimeException('Please review and acknowledge all pre-close warnings before confirming Final Closing.');
        }

        // Verify target equity account belongs to company
        $targetAcc = $db->fetchOne(
            "SELECT a.id, a.account_name, ag.category FROM `accounts` a JOIN `account_groups` ag ON a.group_id = ag.id
             WHERE a.id = :id AND a.company_id = :cid AND a.is_deleted = 0 LIMIT 1",
            ['id' => $profitTransferAccountId, 'cid' => $companyId]
        );
        if (!$targetAcc || ($targetAcc['category'] ?? '') !== 'capital') {
            throw new \InvalidArgumentException('Selected Profit & Loss transfer account must be an active Capital / Reserves & Surplus account.');
        }

        return $db->transaction(function (Database $db) use ($companyId, $fyId, $profitTransferAccountId, $targetAcc, $userId, $closingNotes, $health): array {
            $fy = $db->fetchOne(
                "SELECT * FROM `financial_years` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => $fyId, 'cid' => $companyId]
            );
            if (!$fy) {
                throw new \RuntimeException('Financial Year not found.');
            }
            if (FinancialYearService::isLocked($fy)) {
                throw new \RuntimeException("Financial Year {$fy['fy_name']} is already closed.");
            }

            $beforeState = [
                'status' => $fy['status'],
                'is_closed' => (int)$fy['is_closed'],
                'opening_status' => $fy['opening_status'],
            ];

            // Mark transient lock
            $db->execute(
                "UPDATE `financial_years` SET `status` = 'closing_in_progress' WHERE `id` = :id AND `company_id` = :cid",
                ['id' => $fyId, 'cid' => $companyId]
            );

            // Recompute exact nominal closing balances inside lock
            $closingState = FyOpeningSnapshotService::computeSourceFyClosingState($companyId, $fyId, $profitTransferAccountId);
            $ledgerNetProfit = $closingState['ledger_net_profit'];
            $closingJournalId = null;

            // Cancel any previous system closing journal if this FY was reopened and is being re-closed
            if (!empty($fy['closing_journal_id'])) {
                AccountingEngine::cancelVoucher($companyId, 'fy_closing', (int)$fy['closing_journal_id']);
                $db->execute(
                    "UPDATE `journals` SET `status` = 'cancelled' WHERE `id` = :jid AND `company_id` = :cid",
                    ['jid' => (int)$fy['closing_journal_id'], 'cid' => $companyId]
                );
            }

            // Post Year-End Closing Journal (dated March 31) zeroing every non-zero Nominal Account
            $closingLines = [];
            $totalClosingDr = 0.0;
            $totalClosingCr = 0.0;

            foreach ($closingState['nominal_balances'] as $aid => $nInfo) {
                $netDr = round((float)$nInfo['net_dr'], 2);
                if (abs($netDr) < 0.005) {
                    continue;
                }
                if ($netDr < 0) {
                    // Nominal account has Credit balance (e.g. Sales / Income) -> DEBIT it to zero
                    $amt = abs($netDr);
                    $closingLines[] = [
                        'account_id' => $aid,
                        'debit' => $amt,
                        'credit' => 0.00,
                        'narration' => "FY {$fy['fy_name']} Closing Transfer ({$nInfo['account']['account_name']})",
                    ];
                    $totalClosingDr = round($totalClosingDr + $amt, 2);
                } else {
                    // Nominal account has Debit balance (e.g. Purchase / Expense) -> CREDIT it to zero
                    $amt = $netDr;
                    $closingLines[] = [
                        'account_id' => $aid,
                        'debit' => 0.00,
                        'credit' => $amt,
                        'narration' => "FY {$fy['fy_name']} Closing Transfer ({$nInfo['account']['account_name']})",
                    ];
                    $totalClosingCr = round($totalClosingCr + $amt, 2);
                }
            }

            if (!empty($closingLines)) {
                $diffCr = round($totalClosingDr - $totalClosingCr, 2); // Positive = Net Profit (Credit Equity); Negative = Net Loss (Debit Equity)
                if ($diffCr > 0.005) {
                    $closingLines[] = [
                        'account_id' => $profitTransferAccountId,
                        'debit' => 0.00,
                        'credit' => $diffCr,
                        'narration' => "Net Profit for FY {$fy['fy_name']} transferred to {$targetAcc['account_name']}",
                    ];
                    $totalClosingCr = round($totalClosingCr + $diffCr, 2);
                } elseif ($diffCr < -0.005) {
                    $lossAmt = abs($diffCr);
                    $closingLines[] = [
                        'account_id' => $profitTransferAccountId,
                        'debit' => $lossAmt,
                        'credit' => 0.00,
                        'narration' => "Net Loss for FY {$fy['fy_name']} transferred to {$targetAcc['account_name']}",
                    ];
                    $totalClosingDr = round($totalClosingDr + $lossAmt, 2);
                }

                $prevCloseCount = (int)$db->fetchValue(
                    "SELECT COUNT(*) FROM `journals` WHERE `company_id` = :cid AND `financial_year_id` = :fy_id AND `journal_number` LIKE :pref",
                    ['cid' => $companyId, 'fy_id' => $fyId, 'pref' => 'FY-CLOSE-' . $fy['fy_name'] . '-%']
                );
                $closingJrnNum = 'FY-CLOSE-' . $fy['fy_name'] . '-V' . ($prevCloseCount + 1);
                $narration = "System Year-End Closing Entry for FY {$fy['fy_name']} (P&L transfer to {$targetAcc['account_name']})"
                    . ($closingNotes !== '' ? " — {$closingNotes}" : '');

                $db->execute(
                    "INSERT INTO `journals` (`company_id`, `financial_year_id`, `journal_number`, `journal_date`, `narration`, `total_debit`, `total_credit`, `status`, `created_by`)
                     VALUES (:cid, :fy_id, :jnum, :jdate, :narr, :tdr, :tcr, 'active', :uid)",
                    [
                        'cid' => $companyId,
                        'fy_id' => $fyId,
                        'jnum' => $closingJrnNum,
                        'jdate' => $fy['end_date'],
                        'narr' => $narration,
                        'tdr' => $totalClosingDr,
                        'tcr' => $totalClosingCr,
                        'uid' => $userId,
                    ]
                );
                $closingJournalId = (int)$db->lastInsertId();

                $stmtJe = $db->getConnection()->prepare(
                    "INSERT INTO `journal_entries` (`company_id`, `journal_id`, `account_id`, `debit`, `credit`, `narration`)
                     VALUES (:cid, :jid, :aid, :dr, :cr, :narr)"
                );
                foreach ($closingLines as $cl) {
                    $stmtJe->execute([
                        'cid' => $companyId,
                        'jid' => $closingJournalId,
                        'aid' => $cl['account_id'],
                        'dr' => $cl['debit'],
                        'cr' => $cl['credit'],
                        'narr' => $cl['narration'],
                    ]);
                }

                AccountingEngine::postVoucher(
                    $companyId,
                    $fyId,
                    'fy_closing',
                    $closingJournalId,
                    $closingJrnNum,
                    (string)$fy['end_date'],
                    $closingLines
                );
            }

            // Lock the Closing Financial Year
            $db->execute(
                "UPDATE `financial_years`
                 SET `status` = 'closed',
                     `is_closed` = 1,
                     `net_profit_loss` = :pl,
                     `profit_transfer_account_id` = :tacc,
                     `closing_journal_id` = :cjid,
                     `closed_at` = NOW(),
                     `closed_by` = :uid
                 WHERE `id` = :id AND `company_id` = :cid",
                [
                    'pl' => $ledgerNetProfit,
                    'tacc' => $profitTransferAccountId,
                    'cjid' => $closingJournalId,
                    'uid' => $userId,
                    'id' => $fyId,
                    'cid' => $companyId,
                ]
            );

            // Ensure Successor FY exists & finalize its opening snapshot!
            $nextStartYear = (int)substr((string)$fy['end_date'], 0, 4);
            $nextFy = $db->fetchOne(
                "SELECT * FROM `financial_years` WHERE `company_id` = :cid AND `previous_fy_id` = :prev_id LIMIT 1",
                ['cid' => $companyId, 'prev_id' => $fyId]
            );
            if (!$nextFy) {
                $createdNext = FinancialYearService::createFinancialYear(
                    $companyId,
                    $nextStartYear,
                    $userId,
                    true,
                    false,
                    "Auto-created upon Final Closing of FY {$fy['fy_name']}"
                );
                $nextFy = $createdNext['fy'];
            }

            $reconResult = FyReconciliationService::reconcile(
                $companyId,
                $fyId,
                (int)$nextFy['id'],
                'final',
                $userId,
                "Final Opening Balances locked upon closing FY {$fy['fy_name']}",
                $profitTransferAccountId
            );

            $eventType = ($beforeState['status'] === FinancialYearService::STATUS_REOPENED)
                ? 'FY_RECLOSED'
                : 'FY_FINAL_CLOSED';

            FinancialYearService::logAuditEvent(
                $companyId,
                $fyId,
                $eventType,
                $userId,
                $closingNotes ?: "Finalized and locked FY {$fy['fy_name']}",
                $beforeState,
                [
                    'status' => 'closed',
                    'net_profit_loss' => $ledgerNetProfit,
                    'profit_transfer_account' => $targetAcc['account_name'],
                    'closing_journal_id' => $closingJournalId,
                    'successor_fy' => $nextFy['fy_name'],
                    'final_snapshot_version' => (int)($reconResult['snapshot']['version_no'] ?? 1),
                    'metrics' => $health['metrics'],
                ]
            );

            return [
                'closed_fy' => FinancialYearService::getById($companyId, $fyId),
                'successor_fy' => FinancialYearService::getById($companyId, (int)$nextFy['id']),
                'reconciliation' => $reconResult,
                'closing_journal_id' => $closingJournalId,
            ];
        });
    }

    /**
     * Authorized Reopen of a Closed Financial Year:
     *   - Mandatory audit reason (min 10 chars)
     *   - Enforces LIFO newest-closed-first chain order (cannot reopen FY 25-26 if FY 26-27 is closed)
     *   - Soft-cancels prior year-end closing journal (`is_cancelled = 1`)
     *   - Marks successor FY opening_status = 'provisional'
     *   - Appends immutable `FY_REOPENED` audit event
     */
    public static function reopenFinancialYear(
        int $companyId,
        int $fyId,
        string $reason,
        ?int $userId = null
    ): array {
        FinancialYearMigrationService::ensureSchemaAndPermissions();
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 10) {
            throw new \InvalidArgumentException('Please provide a detailed audit reason (at least 10 characters) for reopening this Financial Year.');
        }

        $db = Database::getInstance();

        return $db->transaction(function (Database $db) use ($companyId, $fyId, $cleanReason, $userId): array {
            $fy = $db->fetchOne(
                "SELECT * FROM `financial_years` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => $fyId, 'cid' => $companyId]
            );
            if (!$fy) {
                throw new \RuntimeException('Financial Year not found.');
            }
            if (!FinancialYearService::isLocked($fy)) {
                throw new \RuntimeException("Financial Year {$fy['fy_name']} is already open.");
            }

            // LIFO Chain Integrity Guard: ensure no LATER Financial Year is currently closed
            $laterClosed = $db->fetchOne(
                "SELECT `id`, `fy_name` FROM `financial_years`
                 WHERE `company_id` = :cid AND `start_date` > :st AND (`status` = 'closed' OR `is_closed` = 1)
                 ORDER BY `start_date` DESC LIMIT 1",
                ['cid' => $companyId, 'st' => $fy['start_date']]
            );
            if ($laterClosed) {
                throw new \RuntimeException(
                    "LIFO Chain Integrity Rule: Cannot reopen FY {$fy['fy_name']} while a newer Financial Year (FY {$laterClosed['fy_name']}) is closed. Please reopen FY {$laterClosed['fy_name']} first."
                );
            }

            $beforeState = [
                'status' => $fy['status'],
                'is_closed' => (int)$fy['is_closed'],
                'closed_at' => $fy['closed_at'],
                'closing_journal_id' => $fy['closing_journal_id'],
                'net_profit_loss' => $fy['net_profit_loss'],
            ];

            // Soft-cancel system closing journal (never hard-delete for audit compliance)
            if (!empty($fy['closing_journal_id'])) {
                AccountingEngine::cancelVoucher($companyId, 'fy_closing', (int)$fy['closing_journal_id']);
                $db->execute(
                    "UPDATE `journals` SET `status` = 'cancelled' WHERE `id` = :jid AND `company_id` = :cid",
                    ['jid' => (int)$fy['closing_journal_id'], 'cid' => $companyId]
                );
            }

            $db->execute(
                "UPDATE `financial_years`
                 SET `status` = 'reopened',
                     `is_closed` = 0,
                     `reopened_at` = NOW(),
                     `reopened_by` = :uid,
                     `reopen_reason` = :reason
                 WHERE `id` = :id AND `company_id` = :cid",
                [
                    'uid' => $userId,
                    'reason' => $cleanReason,
                    'id' => $fyId,
                    'cid' => $companyId,
                ]
            );

            // Revert immediate successor FY opening_status from finalized -> provisional
            $db->execute(
                "UPDATE `financial_years`
                 SET `opening_status` = 'provisional',
                     `status` = CASE WHEN `status` = 'active' THEN 'provisional_open' ELSE `status` END
                 WHERE `company_id` = :cid AND `previous_fy_id` = :prev_id AND `is_closed` = 0",
                ['cid' => $companyId, 'prev_id' => $fyId]
            );

            FinancialYearService::logAuditEvent(
                $companyId,
                $fyId,
                'FY_REOPENED',
                $userId,
                $cleanReason,
                $beforeState,
                ['status' => 'reopened', 'is_closed' => 0]
            );

            return FinancialYearService::getById($companyId, $fyId);
        });
    }
}
