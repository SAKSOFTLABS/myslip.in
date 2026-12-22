<?php
namespace App\Services;

use App\Core\Database;

/**
 * Prior-Year Correction & Opening Balance Reconciliation Engine
 *
 * When a previous Financial Year (e.g. FY 2026-27) is modified after the new Financial Year
 * (e.g. FY 2027-28) has already begun with provisional opening balances, this engine:
 *   1. Generates a new versioned Opening Snapshot (v1 -> v2 -> ... -> Final) without touching any FY 27-28 vouchers.
 *   2. Computes & persists granular deltas across Ledger, Receivables, Payables, Stock Batches, GST & P&L.
 *   3. Runs conflict & safety guards (over-allocated invoices, negative batch stock, negative cash balance).
 *   4. Appends an immutable audit trail event in `fy_audit_events`.
 */
class FyReconciliationService
{
    /**
     * Reconcile `$sourceFyId` -> `$targetFyId`, producing a new active opening snapshot version
     * and recording all deltas + conflict/warning checks into `fy_reconciliation_adjustments`.
     */
    public static function reconcile(
        int $companyId,
        int $sourceFyId,
        int $targetFyId,
        string $snapshotType = 'reconciled',
        ?int $userId = null,
        string $reason = 'Reconciled opening balances with latest prior-year closing',
        ?int $profitTransferAccountId = null
    ): array {
        FinancialYearMigrationService::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $runTx = function (Database $db) use ($companyId, $sourceFyId, $targetFyId, $snapshotType, $userId, $reason, $profitTransferAccountId): array {
            $prevSnap = FyOpeningSnapshotService::getActiveSnapshot($companyId, $targetFyId);
            $prevSnapId = $prevSnap ? (int)$prevSnap['id'] : null;

            // Load previous version datasets for precise diffing
            $prevLedgers = [];
            $prevOutstandings = [];
            $prevStocks = [];
            if ($prevSnapId) {
                foreach ($db->fetchAll("SELECT ob.*, a.account_name, a.group_id, a.is_cash FROM `fy_opening_balances` ob JOIN `accounts` a ON ob.account_id = a.id WHERE ob.snapshot_id = :sid", ['sid' => $prevSnapId]) as $r) {
                    $prevLedgers[(int)$r['account_id']] = $r;
                }
                foreach ($db->fetchAll("SELECT * FROM `fy_opening_outstandings` WHERE `snapshot_id` = :sid", ['sid' => $prevSnapId]) as $r) {
                    $k = $r['party_type'] . ':' . $r['party_id'] . ':' . $r['reference_type'] . ':' . $r['reference_id'];
                    $prevOutstandings[$k] = $r;
                }
                foreach ($db->fetchAll("SELECT osb.*, i.name AS item_name FROM `fy_opening_stock_batches` osb JOIN `items` i ON osb.item_id = i.id WHERE osb.snapshot_id = :sid", ['sid' => $prevSnapId]) as $r) {
                    $k = $r['item_id'] . '|' . ((int)($r['item_barcode_id'] ?? 0)) . '|' . ((int)($r['warehouse_id'] ?? 0));
                    $prevStocks[$k] = $r;
                }
            }

            // Generate the new active opening snapshot version
            $gen = FyOpeningSnapshotService::generateSnapshot(
                $companyId,
                $targetFyId,
                $sourceFyId,
                $snapshotType,
                $userId,
                $reason,
                $profitTransferAccountId
            );
            $newSnap = $gen['snapshot'];
            $newSnapId = (int)$newSnap['id'];

            // Load new version datasets
            $newLedgers = [];
            foreach ($db->fetchAll("SELECT ob.*, a.account_name, a.group_id, a.is_cash FROM `fy_opening_balances` ob JOIN `accounts` a ON ob.account_id = a.id WHERE ob.snapshot_id = :sid", ['sid' => $newSnapId]) as $r) {
                $newLedgers[(int)$r['account_id']] = $r;
            }
            $newOutstandings = [];
            foreach ($db->fetchAll("SELECT * FROM `fy_opening_outstandings` WHERE `snapshot_id` = :sid", ['sid' => $newSnapId]) as $r) {
                $k = $r['party_type'] . ':' . $r['party_id'] . ':' . $r['reference_type'] . ':' . $r['reference_id'];
                $newOutstandings[$k] = $r;
            }
            $newStocks = [];
            foreach ($db->fetchAll("SELECT osb.*, i.name AS item_name FROM `fy_opening_stock_batches` osb JOIN `items` i ON osb.item_id = i.id WHERE osb.snapshot_id = :sid", ['sid' => $newSnapId]) as $r) {
                $k = $r['item_id'] . '|' . ((int)($r['item_barcode_id'] ?? 0)) . '|' . ((int)($r['warehouse_id'] ?? 0));
                $newStocks[$k] = $r;
            }

            $stmtAdj = $db->getConnection()->prepare(
                "INSERT INTO `fy_reconciliation_adjustments`
                 (`company_id`, `source_fy_id`, `target_fy_id`, `from_snapshot_id`, `to_snapshot_id`, `domain`, `entity_type`, `entity_id`, `entity_label`, `previous_amount`, `new_amount`, `delta_amount`, `previous_qty`, `new_qty`, `delta_qty`, `impact_severity`, `impact_note`, `resolved_status`, `created_by`, `created_at`)
                 VALUES
                 (:cid, :sfy, :tfy, :fsid, :tsid, :domain, :etype, :eid, :elabel, :pamt, :namt, :damt, :pqty, :nqty, :dqty, :sev, :note, :rstat, :uid, NOW())"
            );

            $counts = ['info' => 0, 'warning' => 0, 'conflict' => 0, 'total' => 0];
            $recordAdj = static function (array $row) use ($stmtAdj, &$counts, $companyId, $sourceFyId, $targetFyId, $prevSnapId, $newSnapId, $userId): void {
                $sev = $row['impact_severity'] ?? 'info';
                $stmtAdj->execute([
                    'cid' => $companyId,
                    'sfy' => $sourceFyId,
                    'tfy' => $targetFyId,
                    'fsid' => $prevSnapId,
                    'tsid' => $newSnapId,
                    'domain' => $row['domain'],
                    'etype' => $row['entity_type'],
                    'eid' => (int)($row['entity_id'] ?? 0),
                    'elabel' => mb_substr((string)($row['entity_label'] ?? ''), 0, 200),
                    'pamt' => round((float)($row['previous_amount'] ?? 0), 2),
                    'namt' => round((float)($row['new_amount'] ?? 0), 2),
                    'damt' => round((float)($row['delta_amount'] ?? 0), 2),
                    'pqty' => round((float)($row['previous_qty'] ?? 0), 3),
                    'nqty' => round((float)($row['new_qty'] ?? 0), 3),
                    'dqty' => round((float)($row['delta_qty'] ?? 0), 3),
                    'sev' => $sev,
                    'note' => $row['impact_note'] ?? null,
                    'rstat' => $sev === 'conflict' ? 'needs_review' : 'auto_applied',
                    'uid' => $userId,
                ]);
                $counts[$sev] = ($counts[$sev] ?? 0) + 1;
                $counts['total']++;
            };

            // -----------------------------------------------------------------
            // 1. LEDGER & GST & CASH BALANCE DELTAS + NEGATIVE CASH GUARD
            // -----------------------------------------------------------------
            $allAccIds = array_unique(array_merge(array_keys($prevLedgers), array_keys($newLedgers)));
            foreach ($allAccIds as $aid) {
                $pRow = $prevLedgers[$aid] ?? null;
                $nRow = $newLedgers[$aid] ?? null;
                $pAmt = $pRow ? round((float)$pRow['net_signed_amount'], 2) : 0.0;
                $nAmt = $nRow ? round((float)$nRow['net_signed_amount'], 2) : 0.0;
                $delta = round($nAmt - $pAmt, 2);
                if (abs($delta) < 0.005) {
                    continue;
                }

                $accName = (string)(($nRow ?: $pRow)['account_name'] ?? "Account #{$aid}");
                $groupId = (int)(($nRow ?: $pRow)['group_id'] ?? 0);
                $isCash = !empty(($nRow ?: $pRow)['is_cash']) || $groupId === 1;
                $isGst = ($groupId === 8 || stripos($accName, 'GST') !== false);
                $isEquityPl = (stripos($accName, 'Retained Earnings') !== false);

                $domain = $isGst ? 'gst' : ($isEquityPl ? 'profit_loss' : 'ledger');
                $sev = 'info';
                $note = "Opening balance updated from ₹" . number_format(abs($pAmt), 2) . ($pAmt >= 0 ? ' Dr' : ' Cr')
                    . " to ₹" . number_format(abs($nAmt), 2) . ($nAmt >= 0 ? ' Dr' : ' Cr') . ".";

                // Negative Cash Guard inside Target FY
                if ($isCash) {
                    $fyCashNet = (float)$db->fetchValue(
                        "SELECT COALESCE(SUM(`debit` - `credit`), 0) FROM `ledger_entries`
                         WHERE `company_id` = :cid AND `financial_year_id` = :tfy AND `account_id` = :aid AND `is_cancelled` = 0",
                        ['cid' => $companyId, 'tfy' => $targetFyId, 'aid' => $aid]
                    );
                    if (round($nAmt + $fyCashNet, 2) < -0.005) {
                        $sev = 'warning';
                        $note .= " WARNING: Combined with current FY cash entries, cash balance becomes negative (₹" . number_format($nAmt + $fyCashNet, 2) . ").";
                    }
                }

                $recordAdj([
                    'domain' => $domain,
                    'entity_type' => 'account',
                    'entity_id' => $aid,
                    'entity_label' => $accName,
                    'previous_amount' => $pAmt,
                    'new_amount' => $nAmt,
                    'delta_amount' => $delta,
                    'impact_severity' => $sev,
                    'impact_note' => $note,
                ]);
            }

            // -----------------------------------------------------------------
            // 2. CUSTOMER & SUPPLIER INVOICE-WISE DELTAS + OVER-ALLOCATION GUARD
            // -----------------------------------------------------------------
            $allOutKeys = array_unique(array_merge(array_keys($prevOutstandings), array_keys($newOutstandings)));
            foreach ($allOutKeys as $k) {
                $pRow = $prevOutstandings[$k] ?? null;
                $nRow = $newOutstandings[$k] ?? null;
                $pAmt = $pRow ? round((float)$pRow['opening_outstanding_amount'], 2) : 0.0;
                $nAmt = $nRow ? round((float)$nRow['opening_outstanding_amount'], 2) : 0.0;
                $delta = round($nAmt - $pAmt, 2);
                if (abs($delta) < 0.005) {
                    continue;
                }

                $meta = $nRow ?: $pRow;
                $partyType = (string)$meta['party_type'];
                $refType = (string)$meta['reference_type'];
                $refId = (int)$meta['reference_id'];
                $vNum = (string)$meta['original_voucher_number'];

                $sev = 'info';
                $note = "Carried-forward invoice {$vNum} opening adjusted by ₹" . number_format($delta, 2) . " (from ₹" . number_format($pAmt, 2) . " to ₹" . number_format($nAmt, 2) . ").";

                // Over-Allocation Guard: check settlements already posted in Target FY against this exact invoice!
                if ($refId > 0 && in_array($refType, ['sale', 'purchase'], true)) {
                    if ($refType === 'sale') {
                        $settledInTargetFy = (float)$db->fetchValue(
                            "SELECT COALESCE(SUM(ra.`allocated_amount`), 0)
                             FROM `receipt_allocations` ra
                             JOIN `receipts` r ON ra.`receipt_id` = r.`id`
                             WHERE ra.`company_id` = :cid AND ra.`sale_id` = :rid
                               AND r.`financial_year_id` = :tfy AND r.`status` = 'active'",
                            ['cid' => $companyId, 'rid' => $refId, 'tfy' => $targetFyId]
                        );
                    } else {
                        $settledInTargetFy = (float)$db->fetchValue(
                            "SELECT COALESCE(SUM(pa.`allocated_amount`), 0)
                             FROM `payment_allocations` pa
                             JOIN `payments` p ON pa.`payment_id` = p.`id`
                             WHERE pa.`company_id` = :cid AND pa.`purchase_id` = :rid
                               AND p.`financial_year_id` = :tfy AND p.`status` = 'active'",
                            ['cid' => $companyId, 'rid' => $refId, 'tfy' => $targetFyId]
                        );
                    }

                    if ($settledInTargetFy > max(0.0, $nAmt) + 0.005) {
                        $excess = round($settledInTargetFy - max(0.0, $nAmt), 2);
                        $sev = 'conflict';
                        $note .= " CONFLICT: ₹" . number_format($settledInTargetFy, 2) . " was already settled in the new FY against {$vNum}, exceeding the revised opening of ₹" . number_format(max(0.0, $nAmt), 2) . " by ₹" . number_format($excess, 2) . ". New-FY vouchers were kept intact; excess ₹" . number_format($excess, 2) . " is treated as unallocated advance for review.";
                    } elseif ($settledInTargetFy > 0.005) {
                        $remaining = round($nAmt - $settledInTargetFy, 2);
                        $note .= " Verified safe against ₹" . number_format($settledInTargetFy, 2) . " already settled in the new FY (revised balance: ₹" . number_format($remaining, 2) . ").";
                    }
                }

                $recordAdj([
                    'domain' => $partyType === 'customer' ? 'receivable' : 'payable',
                    'entity_type' => $refType,
                    'entity_id' => $refId,
                    'entity_label' => ucfirst($partyType) . " #{$meta['party_id']} — {$vNum}",
                    'previous_amount' => $pAmt,
                    'new_amount' => $nAmt,
                    'delta_amount' => $delta,
                    'impact_severity' => $sev,
                    'impact_note' => $note,
                ]);
            }

            // -----------------------------------------------------------------
            // 3. PURCHASE-BATCH & BARCODE STOCK DELTAS + NEGATIVE STOCK GUARD
            // -----------------------------------------------------------------
            $allStockKeys = array_unique(array_merge(array_keys($prevStocks), array_keys($newStocks)));
            foreach ($allStockKeys as $k) {
                $pRow = $prevStocks[$k] ?? null;
                $nRow = $newStocks[$k] ?? null;
                $pQty = $pRow ? round((float)$pRow['opening_qty'], 3) : 0.0;
                $nQty = $nRow ? round((float)$nRow['opening_qty'], 3) : 0.0;
                $pVal = $pRow ? round((float)$pRow['opening_value'], 2) : 0.0;
                $nVal = $nRow ? round((float)$nRow['opening_value'], 2) : 0.0;
                $dQty = round($nQty - $pQty, 3);
                $dVal = round($nVal - $pVal, 2);

                if (abs($dQty) < 0.0005 && abs($dVal) < 0.005) {
                    continue;
                }

                $meta = $nRow ?: $pRow;
                $iid = (int)$meta['item_id'];
                $ibId = !empty($meta['item_barcode_id']) ? (int)$meta['item_barcode_id'] : null;
                $bcLabel = !empty($meta['barcode']) ? " [Barcode: {$meta['barcode']}]" : '';
                $label = (string)($meta['item_name'] ?? "Item #{$iid}") . $bcLabel;

                $sev = 'info';
                $note = "Opening stock qty changed from {$pQty} to {$nQty} (Value: ₹" . number_format($pVal, 2) . " → ₹" . number_format($nVal, 2) . ").";

                // Negative Batch/Item Stock Guard in Target FY
                $sqlNet = "SELECT COALESCE(SUM(`qty_in` - `qty_out`), 0) FROM `stock_movements`
                           WHERE `company_id` = :cid AND `financial_year_id` = :tfy AND `item_id` = :iid AND `is_cancelled` = 0";
                $netParams = ['cid' => $companyId, 'tfy' => $targetFyId, 'iid' => $iid];
                if ($ibId) {
                    $sqlNet .= " AND `item_barcode_id` = :ibid";
                    $netParams['ibid'] = $ibId;
                }
                $targetFyNet = (float)$db->fetchValue($sqlNet, $netParams);
                if (round($nQty + $targetFyNet, 3) < -0.0005) {
                    $sev = 'warning';
                    $note .= " WARNING: Combined with new FY stock movements, batch closing stock becomes negative (" . round($nQty + $targetFyNet, 3) . ").";
                }

                $recordAdj([
                    'domain' => 'stock_batch',
                    'entity_type' => $ibId ? 'item_barcode' : 'item',
                    'entity_id' => $ibId ?: $iid,
                    'entity_label' => $label,
                    'previous_amount' => $pVal,
                    'new_amount' => $nVal,
                    'delta_amount' => $dVal,
                    'previous_qty' => $pQty,
                    'new_qty' => $nQty,
                    'delta_qty' => $dQty,
                    'impact_severity' => $sev,
                    'impact_note' => $note,
                ]);
            }

            // Re-run SettlementEngine safely so cached bill balance_amount stays accurate across FYs
            SettlementEngine::syncCompanyIfNeeded($companyId);

            // Log immutable reconciliation audit event
            FinancialYearService::logAuditEvent(
                $companyId,
                $targetFyId,
                $snapshotType === 'final' ? 'FY_OPENING_FINALIZED' : 'FY_OPENING_RECONCILED',
                $userId,
                $reason,
                $prevSnap ? ['version_no' => (int)$prevSnap['version_no'], 'snapshot_id' => $prevSnapId] : null,
                [
                    'version_no' => (int)$newSnap['version_no'],
                    'snapshot_id' => $newSnapId,
                    'snapshot_type' => $snapshotType,
                    'adjustments' => $counts,
                    'total_opening_dr' => (float)$newSnap['total_opening_dr'],
                    'total_opening_cr' => (float)$newSnap['total_opening_cr'],
                    'total_stock_value' => (float)$newSnap['total_stock_value'],
                ]
            );

            return [
                'snapshot' => $newSnap,
                'previous_snapshot_id' => $prevSnapId,
                'counts' => $counts,
            ];
        };

        return $db->getConnection()->inTransaction() ? $runTx($db) : $db->transaction($runTx);
    }
}
