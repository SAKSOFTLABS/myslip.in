<?php
namespace App\Services;

use App\Core\Database;

/**
 * Versioned Financial Year Opening Snapshot Engine
 *
 * Generates and manages 3-layer immutable opening snapshots for any Financial Year:
 *   Layer A — Permanent Account Opening Balances (`fy_opening_balances`)
 *             Assets, Liabilities, Capital & Retained Earnings ONLY (Nominal Income/Expense open at ₹0.00)
 *   Layer B — Invoice-Wise Customer & Supplier Outstandings (`fy_opening_outstandings`)
 *             Preserves original invoice references (zero duplicate Sales/Purchase vouchers!)
 *   Layer C — Purchase-Batch & Barcode Stock Carry-Forward (`fy_opening_stock_batches`)
 *             Preserves item, batch, barcode, cost rate, valuation, selling rate & MRP (zero new barcodes!)
 */
class FyOpeningSnapshotService
{
    /**
     * Fetch the active snapshot header for an FY (or null if none exists).
     */
    public static function getActiveSnapshot(int $companyId, int $fyId): ?array
    {
        if ($companyId <= 0 || $fyId <= 0) {
            return null;
        }
        try {
            $db = Database::getInstance();
            $row = $db->fetchOne(
                "SELECT * FROM `fy_opening_snapshots`
                 WHERE `company_id` = :cid AND `financial_year_id` = :fy_id AND `status` = 'active'
                 ORDER BY `version_no` DESC, `id` DESC LIMIT 1",
                ['cid' => $companyId, 'fy_id' => $fyId]
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Fast map of `account_id => net_signed_dr_amount` for an FY's active opening snapshot.
     * Returns null when the FY has NO opening snapshot (e.g., initial company FY using master openings).
     */
    public static function getAccountOpeningMap(int $companyId, int $fyId): ?array
    {
        $snap = self::getActiveSnapshot($companyId, $fyId);
        if (!$snap) {
            return null;
        }
        $db = Database::getInstance();
        $rows = $db->fetchAll(
            "SELECT `account_id`, `net_signed_amount`
             FROM `fy_opening_balances`
             WHERE `company_id` = :cid AND `snapshot_id` = :sid",
            ['cid' => $companyId, 'sid' => (int)$snap['id']]
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r['account_id']] = round((float)$r['net_signed_amount'], 2);
        }
        return $map;
    }

    /**
     * Compute closing permanent balances + nominal Net Profit/Loss for `$sourceFyId` as of its end date.
     * Excludes system `fy_closing` entries so pre-close provisional and post-close final calculations agree identically.
     */
    public static function computeSourceFyClosingState(
        int $companyId,
        int $sourceFyId,
        ?int $profitTransferAccountId = null
    ): array {
        $db = Database::getInstance();
        $sourceFy = FinancialYearService::getById($companyId, $sourceFyId);
        if (!$sourceFy) {
            throw new \RuntimeException('Source Financial Year not found.');
        }

        AccountingEngine::syncPartialCreditLedgerEntries($companyId);

        $sourceSnapMap = self::getAccountOpeningMap($companyId, $sourceFyId);
        $hasSourceSnapshot = ($sourceSnapMap !== null);

        // Fetch all active accounts with category
        $accounts = $db->fetchAll(
            "SELECT a.id, a.account_name, a.group_id, a.opening_balance, a.balance_type,
                    ag.name AS group_name, ag.category
             FROM `accounts` a
             JOIN `account_groups` ag ON a.group_id = ag.id
             WHERE a.company_id = :cid AND a.is_deleted = 0
             ORDER BY a.id ASC",
            ['cid' => $companyId]
        );

        // Sum all operational ledger_entries inside source FY (excluding system fy_closing journal)
        $fyMoves = $db->fetchAll(
            "SELECT `account_id`,
                    COALESCE(SUM(`debit`), 0) AS dr,
                    COALESCE(SUM(`credit`), 0) AS cr
             FROM `ledger_entries`
             WHERE `company_id` = :cid
               AND `financial_year_id` = :fy_id
               AND `is_cancelled` = 0
               AND `voucher_type` != 'fy_closing'
             GROUP BY `account_id`",
            ['cid' => $companyId, 'fy_id' => $sourceFyId]
        );
        $moveByAcc = [];
        foreach ($fyMoves as $m) {
            $moveByAcc[(int)$m['account_id']] = [
                'dr' => round((float)$m['dr'], 2),
                'cr' => round((float)$m['cr'], 2),
            ];
        }

        // If source FY has NO snapshot AND has an earlier FY before it (legacy multi-FY gap), fallback to prior ledger_entries
        $preLedgerByAcc = [];
        if (!$hasSourceSnapshot && !empty($sourceFy['previous_fy_id'])) {
            $preRows = $db->fetchAll(
                "SELECT `account_id`, COALESCE(SUM(`debit`), 0) AS dr, COALESCE(SUM(`credit`), 0) AS cr
                 FROM `ledger_entries`
                 WHERE `company_id` = :cid AND `voucher_date` < :st AND `is_cancelled` = 0
                 GROUP BY `account_id`",
                ['cid' => $companyId, 'st' => $sourceFy['start_date']]
            );
            foreach ($preRows as $pr) {
                $preLedgerByAcc[(int)$pr['account_id']] = round((float)$pr['dr'] - (float)$pr['cr'], 2);
            }
        }

        $permanentBalances = []; // account_id => ['account' => ..., 'net_dr' => float]
        $nominalBalances = [];   // account_id => ['account' => ..., 'net_dr' => float]
        $ledgerNetProfitCr = 0.0; // Positive = Profit (Credit), Negative = Loss (Debit)

        foreach ($accounts as $acc) {
            $aid = (int)$acc['id'];
            $cat = (string)$acc['category'];
            $isNominal = ($cat === 'income' || $cat === 'expenses');

            if ($hasSourceSnapshot) {
                $openNetDr = $isNominal ? 0.0 : (float)($sourceSnapMap[$aid] ?? 0.0);
            } else {
                $masterOpen = (($acc['balance_type'] ?? 'DR') === 'DR')
                    ? round((float)$acc['opening_balance'], 2)
                    : -round((float)$acc['opening_balance'], 2);
                $openNetDr = round($masterOpen + (float)($preLedgerByAcc[$aid] ?? 0.0), 2);
            }

            $dr = (float)($moveByAcc[$aid]['dr'] ?? 0.0);
            $cr = (float)($moveByAcc[$aid]['cr'] ?? 0.0);
            $closingNetDr = round($openNetDr + $dr - $cr, 2);

            if ($isNominal) {
                if (abs($closingNetDr) >= 0.005) {
                    $nominalBalances[$aid] = [
                        'account' => $acc,
                        'net_dr' => $closingNetDr, // Negative = Credit income, Positive = Debit expense
                    ];
                    // Net profit in CR terms = -(closingNetDr) = (CR - DR)
                    $ledgerNetProfitCr = round($ledgerNetProfitCr - $closingNetDr, 2);
                }
            } else {
                $permanentBalances[$aid] = [
                    'account' => $acc,
                    'net_dr' => $closingNetDr,
                ];
            }
        }

        // Transfer Net Profit/Loss (CR = positive profit -> negative signed DR on Equity account) into Target Equity Account
        $targetEquityId = ($profitTransferAccountId && $profitTransferAccountId > 0)
            ? $profitTransferAccountId
            : ((int)($sourceFy['profit_transfer_account_id'] ?? 0) ?: FinancialYearService::getOrCreateRetainedEarningsAccountId($companyId));

        if (!isset($permanentBalances[$targetEquityId])) {
            $eqAcc = $db->fetchOne(
                "SELECT a.id, a.account_name, a.group_id, ag.name AS group_name, ag.category
                 FROM `accounts` a JOIN `account_groups` ag ON a.group_id = ag.id
                 WHERE a.id = :id AND a.company_id = :cid LIMIT 1",
                ['id' => $targetEquityId, 'cid' => $companyId]
            );
            if ($eqAcc) {
                $permanentBalances[$targetEquityId] = ['account' => $eqAcc, 'net_dr' => 0.0];
            }
        }

        if (isset($permanentBalances[$targetEquityId]) && abs($ledgerNetProfitCr) >= 0.005) {
            // Profit (positive CR) reduces signed DR (i.e. increases Credit balance)
            $permanentBalances[$targetEquityId]['net_dr'] = round(
                $permanentBalances[$targetEquityId]['net_dr'] - $ledgerNetProfitCr,
                2
            );
        }

        // Compute Trading/Periodic Stock-Adjusted Net Profit for display transparency
        $reportService = new AccountingReportService();
        $plSummary = $reportService->getProfitAndLoss($companyId, [
            'financial_year_id' => $sourceFyId,
            'from_date' => $sourceFy['start_date'],
            'to_date' => $sourceFy['end_date'],
            'include_inventory' => '1',
        ]);
        $tradingNetProfit = round((float)($plSummary['current']['net_profit'] ?? $ledgerNetProfitCr), 2);

        return [
            'source_fy' => $sourceFy,
            'permanent_balances' => $permanentBalances,
            'nominal_balances' => $nominalBalances,
            'ledger_net_profit' => $ledgerNetProfitCr,
            'trading_net_profit' => $tradingNetProfit,
            'profit_transfer_account_id' => $targetEquityId,
        ];
    }

    /**
     * Generate a brand-new versioned opening snapshot for `$targetFyId` from `$sourceFyId`.
     * Never deletes or overwrites previous versions (marks older version `superseded`).
     */
    public static function generateSnapshot(
        int $companyId,
        int $targetFyId,
        int $sourceFyId,
        string $snapshotType = 'provisional',
        ?int $userId = null,
        string $triggerReason = '',
        ?int $profitTransferAccountId = null
    ): array {
        FinancialYearMigrationService::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $runTx = function (Database $db) use ($companyId, $targetFyId, $sourceFyId, $snapshotType, $userId, $triggerReason, $profitTransferAccountId): array {
            $sourceFy = FinancialYearService::getById($companyId, $sourceFyId);
            $targetFy = FinancialYearService::getById($companyId, $targetFyId);
            if (!$sourceFy || !$targetFy) {
                throw new \RuntimeException('Both Source and Target Financial Years are required to generate an opening snapshot.');
            }

            // Lock existing snapshots for target FY
            $prevActive = $db->fetchOne(
                "SELECT * FROM `fy_opening_snapshots`
                 WHERE `company_id` = :cid AND `financial_year_id` = :fy_id AND `status` = 'active'
                 ORDER BY `version_no` DESC LIMIT 1 FOR UPDATE",
                ['cid' => $companyId, 'fy_id' => $targetFyId]
            );
            $maxVer = (int)$db->fetchValue(
                "SELECT COALESCE(MAX(`version_no`), 0) FROM `fy_opening_snapshots`
                 WHERE `company_id` = :cid AND `financial_year_id` = :fy_id",
                ['cid' => $companyId, 'fy_id' => $targetFyId]
            );
            $nextVer = $maxVer + 1;
            $prevSnapId = $prevActive ? (int)$prevActive['id'] : null;

            // Load previous snapshot maps for delta_from_prev_version computation
            $prevAccMap = [];
            $prevOutMap = [];
            $prevStockMap = [];
            if ($prevSnapId) {
                foreach ($db->fetchAll("SELECT `account_id`, `net_signed_amount` FROM `fy_opening_balances` WHERE `snapshot_id` = :sid", ['sid' => $prevSnapId]) as $r) {
                    $prevAccMap[(int)$r['account_id']] = (float)$r['net_signed_amount'];
                }
                foreach ($db->fetchAll("SELECT `party_type`, `party_id`, `reference_type`, `reference_id`, `opening_outstanding_amount` FROM `fy_opening_outstandings` WHERE `snapshot_id` = :sid", ['sid' => $prevSnapId]) as $r) {
                    $k = $r['party_type'] . ':' . $r['party_id'] . ':' . $r['reference_type'] . ':' . $r['reference_id'];
                    $prevOutMap[$k] = (float)$r['opening_outstanding_amount'];
                }
                foreach ($db->fetchAll("SELECT `item_id`, `item_barcode_id`, `warehouse_id`, `opening_qty`, `opening_value` FROM `fy_opening_stock_batches` WHERE `snapshot_id` = :sid", ['sid' => $prevSnapId]) as $r) {
                    $k = $r['item_id'] . '|' . ((int)($r['item_barcode_id'] ?? 0)) . '|' . ((int)($r['warehouse_id'] ?? 0));
                    $prevStockMap[$k] = ['qty' => (float)$r['opening_qty'], 'val' => (float)$r['opening_value']];
                }

                // Mark prior snapshot superseded
                $db->execute(
                    "UPDATE `fy_opening_snapshots` SET `status` = 'superseded' WHERE `company_id` = :cid AND `financial_year_id` = :fy_id AND `status` = 'active'",
                    ['cid' => $companyId, 'fy_id' => $targetFyId]
                );
            }

            // 1. Compute Layer A: Permanent Account Opening Balances
            $closingState = self::computeSourceFyClosingState($companyId, $sourceFyId, $profitTransferAccountId);

            // Insert Snapshot Header first (totals updated once all 3 layers finish)
            $db->execute(
                "INSERT INTO `fy_opening_snapshots`
                 (`company_id`, `financial_year_id`, `source_fy_id`, `version_no`, `snapshot_type`, `status`, `source_profit_loss`, `trigger_reason`, `created_by`, `created_at`)
                 VALUES
                 (:cid, :tfy, :sfy, :ver, :stype, 'active', :pl, :reason, :uid, NOW())",
                [
                    'cid' => $companyId,
                    'tfy' => $targetFyId,
                    'sfy' => $sourceFyId,
                    'ver' => $nextVer,
                    'stype' => $snapshotType,
                    'pl' => $closingState['ledger_net_profit'],
                    'reason' => $triggerReason ?: "Snapshot v{$nextVer} ({$snapshotType})",
                    'uid' => $userId,
                ]
            );
            $newSnapId = (int)$db->lastInsertId();

            // Write Layer A (`fy_opening_balances`)
            $totalOpenDr = 0.0;
            $totalOpenCr = 0.0;
            $stmtOb = $db->getConnection()->prepare(
                "INSERT INTO `fy_opening_balances`
                 (`company_id`, `financial_year_id`, `snapshot_id`, `account_id`, `account_category`, `opening_debit`, `opening_credit`, `net_signed_amount`, `source_closing_balance`, `delta_from_prev_version`, `created_at`)
                 VALUES
                 (:cid, :fy_id, :sid, :acc_id, :cat, :odr, :ocr, :net, :src, :delta, NOW())"
            );

            foreach ($closingState['permanent_balances'] as $aid => $info) {
                $netDr = round((float)$info['net_dr'], 2);
                $prevNet = (float)($prevAccMap[$aid] ?? 0.0);
                $delta = round($netDr - $prevNet, 2);

                if (abs($netDr) < 0.005 && abs($delta) < 0.005) {
                    continue;
                }

                $odr = $netDr > 0 ? $netDr : 0.00;
                $ocr = $netDr < 0 ? abs($netDr) : 0.00;
                $totalOpenDr = round($totalOpenDr + $odr, 2);
                $totalOpenCr = round($totalOpenCr + $ocr, 2);

                $stmtOb->execute([
                    'cid' => $companyId,
                    'fy_id' => $targetFyId,
                    'sid' => $newSnapId,
                    'acc_id' => $aid,
                    'cat' => (string)$info['account']['category'],
                    'odr' => $odr,
                    'ocr' => $ocr,
                    'net' => $netDr,
                    'src' => $netDr,
                    'delta' => $delta,
                ]);
            }

            // 2. Compute & Write Layer B: Invoice-Wise Customer & Supplier Outstandings (`fy_opening_outstandings`)
            $totalRecOpen = 0.0;
            $totalPayOpen = 0.0;
            $stmtOut = $db->getConnection()->prepare(
                "INSERT INTO `fy_opening_outstandings`
                 (`company_id`, `financial_year_id`, `snapshot_id`, `party_type`, `party_id`, `account_id`, `reference_type`, `reference_id`, `origin_fy_id`, `original_voucher_number`, `original_voucher_date`, `due_date`, `original_voucher_amount`, `settled_before_fy_start`, `opening_outstanding_amount`, `delta_from_prev_version`, `created_at`)
                 VALUES
                 (:cid, :fy_id, :sid, :ptype, :pid, :acc_id, :rtype, :rid, :ofy, :vnum, :vdate, :ddate, :vamt, :settled, :open_amt, :delta, NOW())"
            );

            $sourceEnd = (string)$sourceFy['end_date'];

            foreach (['receivable' => 'customer', 'payable' => 'vendor'] as $mode => $partyType) {
                $partyTable = ($partyType === 'customer') ? 'customers' : 'vendors';
                $parties = $db->fetchAll(
                    "SELECT `id`, `name` FROM `{$partyTable}` WHERE `company_id` = :cid AND `is_deleted` = 0",
                    ['cid' => $companyId]
                );

                foreach ($parties as $party) {
                    $pid = (int)$party['id'];
                    $detail = SettlementEngine::getPartyOutstandingDetail($companyId, $mode, $pid, [
                        'to_date' => $sourceEnd,
                        'ignore_rbac' => true,
                    ]);
                    if (!$detail) {
                        continue;
                    }

                    $accName = ($partyType === 'customer' ? 'Customer - ' : 'Vendor - ') . trim((string)$party['name']);
                    $accId = (int)$db->fetchValue(
                        "SELECT `id` FROM `accounts` WHERE `company_id` = :cid AND LOWER(TRIM(`account_name`)) = LOWER(:aname) LIMIT 1",
                        ['cid' => $companyId, 'aname' => $accName]
                    ) ?: null;

                    // Invoice-wise unpaid / partially paid vouchers
                    $refType = ($partyType === 'customer') ? 'sale' : 'purchase';
                    foreach ($detail['vouchers'] ?? [] as $v) {
                        $bal = round((float)($v['outstanding_amount'] ?? $v['balance_amount'] ?? 0), 2);
                        if ($bal <= 0.005) {
                            continue;
                        }
                        $vid = (int)$v['id'];
                        $vOriginFyId = (int)$db->fetchValue(
                            "SELECT `financial_year_id` FROM `" . ($partyType === 'customer' ? 'sales' : 'purchases') . "` WHERE `id` = :id LIMIT 1",
                            ['id' => $vid]
                        ) ?: $sourceFyId;

                        $k = "{$partyType}:{$pid}:{$refType}:{$vid}";
                        $delta = round($bal - (float)($prevOutMap[$k] ?? 0.0), 2);

                        $stmtOut->execute([
                            'cid' => $companyId,
                            'fy_id' => $targetFyId,
                            'sid' => $newSnapId,
                            'ptype' => $partyType,
                            'pid' => $pid,
                            'acc_id' => $accId,
                            'rtype' => $refType,
                            'rid' => $vid,
                            'ofy' => $vOriginFyId,
                            'vnum' => (string)($v['voucher_number'] ?? ''),
                            'vdate' => !empty($v['voucher_date']) ? (string)$v['voucher_date'] : null,
                            'ddate' => !empty($v['due_date']) ? (string)$v['due_date'] : null,
                            'vamt' => round((float)($v['voucher_amount'] ?? $v['grand_total'] ?? 0), 2),
                            'settled' => round((float)($v['paid_amount'] ?? 0), 2),
                            'open_amt' => $bal,
                            'delta' => $delta,
                        ]);

                        if ($partyType === 'customer') {
                            $totalRecOpen = round($totalRecOpen + $bal, 2);
                        } else {
                            $totalPayOpen = round($totalPayOpen + $bal, 2);
                        }
                    }

                    // Remaining master opening balance (if not yet fully settled by March 31)
                    $openRem = round((float)($detail['summary']['opening_remaining'] ?? 0), 2);
                    if ($openRem > 0.005) {
                        $k = "{$partyType}:{$pid}:party_opening:0";
                        $delta = round($openRem - (float)($prevOutMap[$k] ?? 0.0), 2);
                        $stmtOut->execute([
                            'cid' => $companyId,
                            'fy_id' => $targetFyId,
                            'sid' => $newSnapId,
                            'ptype' => $partyType,
                            'pid' => $pid,
                            'acc_id' => $accId,
                            'rtype' => 'party_opening',
                            'rid' => 0,
                            'ofy' => $sourceFyId,
                            'vnum' => 'OPENING-BF',
                            'vdate' => $sourceFy['start_date'],
                            'ddate' => null,
                            'vamt' => round((float)($detail['summary']['master_opening'] ?? $openRem), 2),
                            'settled' => max(0.0, round((float)($detail['summary']['master_opening'] ?? $openRem) - $openRem, 2)),
                            'open_amt' => $openRem,
                            'delta' => $delta,
                        ]);
                        if ($partyType === 'customer') {
                            $totalRecOpen = round($totalRecOpen + $openRem, 2);
                        } else {
                            $totalPayOpen = round($totalPayOpen + $openRem, 2);
                        }
                    }

                    // Unallocated advance / credit pool (stored as negative opening_outstanding_amount)
                    $adv = round((float)($detail['summary']['unallocated_advance'] ?? 0), 2);
                    if ($adv > 0.005) {
                        $signedAdv = -$adv;
                        $k = "{$partyType}:{$pid}:unallocated_advance:0";
                        $delta = round($signedAdv - (float)($prevOutMap[$k] ?? 0.0), 2);
                        $stmtOut->execute([
                            'cid' => $companyId,
                            'fy_id' => $targetFyId,
                            'sid' => $newSnapId,
                            'ptype' => $partyType,
                            'pid' => $pid,
                            'acc_id' => $accId,
                            'rtype' => 'unallocated_advance',
                            'rid' => 0,
                            'ofy' => $sourceFyId,
                            'vnum' => 'ADVANCE-BF',
                            'vdate' => $sourceEnd,
                            'ddate' => null,
                            'vamt' => $adv,
                            'settled' => 0.00,
                            'open_amt' => $signedAdv,
                            'delta' => $delta,
                        ]);
                    }
                }
            }

            // 3. Compute & Write Layer C: Purchase-Batch & Barcode Stock Carry-Forward (`fy_opening_stock_batches`)
            $closingBatches = StockEngine::getBatchClosingStocksForFy($companyId, $sourceFyId, $sourceEnd);
            $totalStockQty = 0.0;
            $totalStockVal = 0.0;
            $stmtSt = $db->getConnection()->prepare(
                "INSERT INTO `fy_opening_stock_batches`
                 (`company_id`, `financial_year_id`, `snapshot_id`, `item_id`, `item_barcode_id`, `barcode`, `origin_fy_id`, `purchase_id`, `purchase_item_id`, `warehouse_id`, `opening_qty`, `cost_rate`, `valuation_method`, `opening_value`, `selling_rate`, `mrp`, `delta_qty_from_prev_version`, `delta_val_from_prev_version`, `created_at`)
                 VALUES
                 (:cid, :fy_id, :sid, :iid, :ib_id, :bc, :ofy, :pid, :piid, :wh_id, :oqty, :crate, :vmethod, :oval, :srate, :mrp, :dqty, :dval, NOW())"
            );

            foreach ($closingBatches as $b) {
                $qty = round((float)$b['closing_qty'], 3);
                $val = round((float)$b['closing_value'], 2);
                $k = $b['item_id'] . '|' . ((int)($b['item_barcode_id'] ?? 0)) . '|' . ((int)($b['warehouse_id'] ?? 0));
                $prevQ = (float)($prevStockMap[$k]['qty'] ?? 0.0);
                $prevV = (float)($prevStockMap[$k]['val'] ?? 0.0);

                $stmtSt->execute([
                    'cid' => $companyId,
                    'fy_id' => $targetFyId,
                    'sid' => $newSnapId,
                    'iid' => (int)$b['item_id'],
                    'ib_id' => $b['item_barcode_id'] ?: null,
                    'bc' => $b['barcode'] ?: null,
                    'ofy' => (int)($b['origin_fy_id'] ?: $sourceFyId),
                    'pid' => $b['purchase_id'] ?: null,
                    'piid' => $b['purchase_item_id'] ?: null,
                    'wh_id' => $b['warehouse_id'] ?: null,
                    'oqty' => $qty,
                    'crate' => round((float)$b['cost_rate'], 2),
                    'vmethod' => $b['valuation_method'] === 'batch_cost' ? 'batch_cost' : 'wac',
                    'oval' => $val,
                    'srate' => $b['selling_rate'] !== null ? round((float)$b['selling_rate'], 2) : null,
                    'mrp' => $b['mrp'] !== null ? round((float)$b['mrp'], 2) : null,
                    'dqty' => round($qty - $prevQ, 3),
                    'dval' => round($val - $prevV, 2),
                ]);

                $totalStockQty = round($totalStockQty + $qty, 3);
                if ($qty > 0) {
                    $totalStockVal = round($totalStockVal + $val, 2);
                }
            }

            // Update Snapshot Header aggregates
            $db->execute(
                "UPDATE `fy_opening_snapshots`
                 SET `total_opening_dr` = :odr,
                     `total_opening_cr` = :ocr,
                     `total_receivable_opening` = :rec,
                     `total_payable_opening` = :pay,
                     `total_stock_qty` = :sqty,
                     `total_stock_value` = :sval
                 WHERE `id` = :id",
                [
                    'odr' => $totalOpenDr,
                    'ocr' => $totalOpenCr,
                    'rec' => $totalRecOpen,
                    'pay' => $totalPayOpen,
                    'sqty' => $totalStockQty,
                    'sval' => $totalStockVal,
                    'id' => $newSnapId,
                ]
            );

            // Update Target Financial Year version pointer
            $newOpStatus = ($snapshotType === 'final')
                ? FinancialYearService::OPENING_FINALIZED
                : FinancialYearService::OPENING_PROVISIONAL;
            $newFyStatus = ($snapshotType === 'final')
                ? FinancialYearService::STATUS_ACTIVE
                : ($targetFy['status'] === FinancialYearService::STATUS_PROVISIONAL_OPEN ? FinancialYearService::STATUS_PROVISIONAL_OPEN : $targetFy['status']);

            $db->execute(
                "UPDATE `financial_years`
                 SET `active_opening_version` = :ver,
                     `opening_status` = :op_st,
                     `status` = :fy_st
                 WHERE `id` = :id AND `company_id` = :cid",
                [
                    'ver' => $nextVer,
                    'op_st' => $newOpStatus,
                    'fy_st' => $newFyStatus,
                    'id' => $targetFyId,
                    'cid' => $companyId,
                ]
            );

            $snapshot = $db->fetchOne("SELECT * FROM `fy_opening_snapshots` WHERE `id` = :id LIMIT 1", ['id' => $newSnapId]);

            return [
                'snapshot' => $snapshot,
                'previous_snapshot_id' => $prevSnapId,
                'closing_state' => $closingState,
            ];
        };

        return $db->getConnection()->inTransaction() ? $runTx($db) : $db->transaction($runTx);
    }

    /**
     * Load complete snapshot detail dataset for inspection UI & exports.
     */
    public static function getSnapshotDetails(int $companyId, int $fyId, ?int $snapshotId = null): array
    {
        FinancialYearMigrationService::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $versions = $db->fetchAll(
            "SELECT s.*, u.full_name AS created_by_name
             FROM `fy_opening_snapshots` s
             LEFT JOIN `users` u ON s.created_by = u.id
             WHERE s.company_id = :cid AND s.financial_year_id = :fy_id
             ORDER BY s.version_no DESC, s.id DESC",
            ['cid' => $companyId, 'fy_id' => $fyId]
        );

        $selected = null;
        if ($snapshotId && $snapshotId > 0) {
            foreach ($versions as $v) {
                if ((int)$v['id'] === $snapshotId) {
                    $selected = $v;
                    break;
                }
            }
        }
        if (!$selected && !empty($versions)) {
            $selected = $versions[0];
        }

        if (!$selected) {
            return [
                'versions' => [],
                'snapshot' => null,
                'balances' => [],
                'receivables' => [],
                'payables' => [],
                'stock_batches' => [],
                'adjustments' => [],
            ];
        }

        $sid = (int)$selected['id'];

        $balances = $db->fetchAll(
            "SELECT ob.*, a.account_name, ag.name AS group_name
             FROM `fy_opening_balances` ob
             JOIN `accounts` a ON ob.account_id = a.id
             JOIN `account_groups` ag ON a.group_id = ag.id
             WHERE ob.company_id = :cid AND ob.snapshot_id = :sid
             ORDER BY FIELD(ob.account_category, 'assets', 'liabilities', 'capital'), ag.id ASC, a.account_name ASC",
            ['cid' => $companyId, 'sid' => $sid]
        );

        $receivables = $db->fetchAll(
            "SELECT oo.*, c.name AS party_name, c.mobile AS party_mobile, ofy.fy_name AS origin_fy_name
             FROM `fy_opening_outstandings` oo
             LEFT JOIN `customers` c ON oo.party_id = c.id
             LEFT JOIN `financial_years` ofy ON oo.origin_fy_id = ofy.id
             WHERE oo.company_id = :cid AND oo.snapshot_id = :sid AND oo.party_type = 'customer'
             ORDER BY c.name ASC, oo.original_voucher_date ASC, oo.id ASC",
            ['cid' => $companyId, 'sid' => $sid]
        );

        $payables = $db->fetchAll(
            "SELECT oo.*, v.name AS party_name, v.mobile AS party_mobile, ofy.fy_name AS origin_fy_name
             FROM `fy_opening_outstandings` oo
             LEFT JOIN `vendors` v ON oo.party_id = v.id
             LEFT JOIN `financial_years` ofy ON oo.origin_fy_id = ofy.id
             WHERE oo.company_id = :cid AND oo.snapshot_id = :sid AND oo.party_type = 'vendor'
             ORDER BY v.name ASC, oo.original_voucher_date ASC, oo.id ASC",
            ['cid' => $companyId, 'sid' => $sid]
        );

        $stockBatches = $db->fetchAll(
            "SELECT osb.*, i.name AS item_name, i.code AS item_code, COALESCE(u.short_name, 'PCS') AS unit_name,
                    p.purchase_number, ofy.fy_name AS origin_fy_name
             FROM `fy_opening_stock_batches` osb
             JOIN `items` i ON osb.item_id = i.id
             LEFT JOIN `units` u ON i.unit_id = u.id
             LEFT JOIN `purchases` p ON osb.purchase_id = p.id
             LEFT JOIN `financial_years` ofy ON osb.origin_fy_id = ofy.id
             WHERE osb.company_id = :cid AND osb.snapshot_id = :sid
             ORDER BY i.name ASC, osb.barcode ASC, osb.id ASC",
            ['cid' => $companyId, 'sid' => $sid]
        );

        $adjustments = $db->fetchAll(
            "SELECT ra.*, u.full_name AS actor_name
             FROM `fy_reconciliation_adjustments` ra
             LEFT JOIN `users` u ON ra.created_by = u.id
             WHERE ra.company_id = :cid AND ra.to_snapshot_id = :sid
             ORDER BY FIELD(ra.impact_severity, 'conflict', 'warning', 'info'), ra.domain ASC, ra.id ASC",
            ['cid' => $companyId, 'sid' => $sid]
        );

        return [
            'versions' => $versions,
            'snapshot' => $selected,
            'balances' => $balances,
            'receivables' => $receivables,
            'payables' => $payables,
            'stock_batches' => $stockBatches,
            'adjustments' => $adjustments,
        ];
    }
}
