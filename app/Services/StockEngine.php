<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Session;

/**
 * Inventory Movement, Purchase-Batch Barcode & Costing Engine (FY-Aware)
 * Shared across Cloud SaaS, Offline Standalone, and Offline LAN Editions.
 */
class StockEngine
{
    /**
     * Record a stock movement ledger entry (supports optional purchase-batch barcode & warehouse tracking).
     */
    public static function recordMovement(
        int $companyId,
        int $financialYearId,
        int $itemId,
        string $transactionType,
        int $transactionId,
        ?int $transactionItemId,
        string $transactionDate,
        float $qtyIn,
        float $qtyOut,
        float $rate,
        float $value,
        string $remarks = '',
        ?int $itemBarcodeId = null,
        ?string $barcode = null,
        ?int $warehouseId = null
    ): int {
        $db = Database::getInstance();
        $cleanBarcode = ($barcode !== null && trim($barcode) !== '') ? trim($barcode) : null;

        try {
            $sql = "INSERT INTO `stock_movements`
                    (`company_id`, `financial_year_id`, `item_id`, `item_barcode_id`, `barcode`, `warehouse_id`, `transaction_type`, `transaction_id`, `transaction_item_id`, `transaction_date`, `qty_in`, `qty_out`, `rate`, `total_value`, `remarks`, `is_cancelled`)
                    VALUES
                    (:company_id, :fy_id, :item_id, :ib_id, :barcode, :wh_id, :tx_type, :tx_id, :tx_item_id, :tx_date, :qty_in, :qty_out, :rate, :value, :remarks, 0)";

            $db->execute($sql, [
                'company_id' => $companyId,
                'fy_id' => $financialYearId,
                'item_id' => $itemId,
                'ib_id' => ($itemBarcodeId && $itemBarcodeId > 0) ? $itemBarcodeId : null,
                'barcode' => $cleanBarcode,
                'wh_id' => ($warehouseId && $warehouseId > 0) ? $warehouseId : null,
                'tx_type' => $transactionType,
                'tx_id' => $transactionId,
                'tx_item_id' => $transactionItemId,
                'tx_date' => $transactionDate,
                'qty_in' => $qtyIn,
                'qty_out' => $qtyOut,
                'rate' => $rate,
                'value' => $value,
                'remarks' => $remarks,
            ]);
        } catch (\Throwable $e) {
            // Graceful fallback if batch columns have not been migrated yet
            $sql = "INSERT INTO `stock_movements`
                    (`company_id`, `financial_year_id`, `item_id`, `transaction_type`, `transaction_id`, `transaction_item_id`, `transaction_date`, `qty_in`, `qty_out`, `rate`, `total_value`, `remarks`, `is_cancelled`)
                    VALUES
                    (:company_id, :fy_id, :item_id, :tx_type, :tx_id, :tx_item_id, :tx_date, :qty_in, :qty_out, :rate, :value, :remarks, 0)";
            $db->execute($sql, [
                'company_id' => $companyId,
                'fy_id' => $financialYearId,
                'item_id' => $itemId,
                'tx_type' => $transactionType,
                'tx_id' => $transactionId,
                'tx_item_id' => $transactionItemId,
                'tx_date' => $transactionDate,
                'qty_in' => $qtyIn,
                'qty_out' => $qtyOut,
                'rate' => $rate,
                'value' => $value,
                'remarks' => $remarks,
            ]);
        }

        return (int)$db->lastInsertId();
    }

    /**
     * Resolve active opening snapshot ID for an FY (returns null if FY has no carried-forward opening snapshot).
     */
    public static function getActiveOpeningSnapshotId(int $companyId, int $fyId): ?int
    {
        if ($companyId <= 0 || $fyId <= 0) {
            return null;
        }
        try {
            $db = Database::getInstance();
            $snapId = $db->fetchValue(
                "SELECT `id` FROM `fy_opening_snapshots`
                 WHERE `company_id` = :cid AND `financial_year_id` = :fy_id AND `status` = 'active'
                 ORDER BY `version_no` DESC, `id` DESC LIMIT 1",
                ['cid' => $companyId, 'fy_id' => $fyId]
            );
            return $snapId ? (int)$snapId : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Get real-time stock quantity for an item (FY-scoped & snapshot-anchored when FY is active).
     */
    public static function getItemStock(int $companyId, int $itemId, ?int $fyId = null): float
    {
        $db = Database::getInstance();
        $fyId = $fyId ?? Session::getFinancialYearId();

        if ($fyId && $fyId > 0) {
            $snapId = self::getActiveOpeningSnapshotId($companyId, $fyId);
            if ($snapId !== null) {
                $openQty = (float)$db->fetchValue(
                    "SELECT COALESCE(SUM(`opening_qty`), 0) FROM `fy_opening_stock_batches`
                     WHERE `company_id` = :cid AND `snapshot_id` = :sid AND `item_id` = :iid",
                    ['cid' => $companyId, 'sid' => $snapId, 'iid' => $itemId]
                );
                $fyNet = (float)$db->fetchValue(
                    "SELECT COALESCE(SUM(`qty_in` - `qty_out`), 0) FROM `stock_movements`
                     WHERE `company_id` = :cid AND `financial_year_id` = :fy_id AND `item_id` = :iid AND `is_cancelled` = 0",
                    ['cid' => $companyId, 'fy_id' => $fyId, 'iid' => $itemId]
                );
                return round($openQty + $fyNet, 3);
            }

            // Initial FY (no snapshot): sum strictly within this FY
            $fy = FinancialYearService::getById($companyId, $fyId);
            if ($fy && empty($fy['previous_fy_id'])) {
                return round((float)$db->fetchValue(
                    "SELECT COALESCE(SUM(`qty_in` - `qty_out`), 0) FROM `stock_movements`
                     WHERE `company_id` = :cid AND `financial_year_id` = :fy_id AND `item_id` = :iid AND `is_cancelled` = 0",
                    ['cid' => $companyId, 'fy_id' => $fyId, 'iid' => $itemId]
                ), 3);
            }
        }

        // Legacy fallback when no FY context exists
        return round((float)$db->fetchValue(
            "SELECT COALESCE(SUM(`qty_in` - `qty_out`), 0) FROM `stock_movements`
             WHERE `company_id` = :cid AND `item_id` = :iid AND `is_cancelled` = 0",
            ['cid' => $companyId, 'iid' => $itemId]
        ), 3);
    }

    /**
     * Cancel all movements associated with a transaction
     */
    public static function cancelTransactionMovements(int $companyId, string $transactionType, int $transactionId): void
    {
        $db = Database::getInstance();
        $db->execute(
            "UPDATE `stock_movements`
             SET `is_cancelled` = 1
             WHERE `company_id` = :company_id
               AND `transaction_type` = :tx_type
               AND `transaction_id` = :tx_id",
            [
                'company_id' => $companyId,
                'tx_type' => $transactionType,
                'tx_id' => $transactionId,
            ]
        );
    }

    /**
     * Calculate Weighted Average Cost (WAC) for an item (FY-scoped & snapshot-anchored).
     */
    public static function getItemCostRate(int $companyId, int $itemId, ?int $fyId = null): float
    {
        $db = Database::getInstance();
        $fyId = $fyId ?? Session::getFinancialYearId();

        $totalQty = 0.0;
        $totalVal = 0.0;

        if ($fyId && $fyId > 0) {
            $snapId = self::getActiveOpeningSnapshotId($companyId, $fyId);
            if ($snapId !== null) {
                $op = $db->fetchOne(
                    "SELECT COALESCE(SUM(`opening_qty`), 0) AS q, COALESCE(SUM(`opening_value`), 0) AS v
                     FROM `fy_opening_stock_batches`
                     WHERE `company_id` = :cid AND `snapshot_id` = :sid AND `item_id` = :iid AND `opening_qty` > 0",
                    ['cid' => $companyId, 'sid' => $snapId, 'iid' => $itemId]
                );
                $totalQty += (float)($op['q'] ?? 0);
                $totalVal += (float)($op['v'] ?? 0);
            }

            $in = $db->fetchOne(
                "SELECT COALESCE(SUM(`qty_in`), 0) AS q, COALESCE(SUM(`total_value`), 0) AS v
                 FROM `stock_movements`
                 WHERE `company_id` = :cid AND `financial_year_id` = :fy_id AND `item_id` = :iid AND `qty_in` > 0 AND `is_cancelled` = 0",
                ['cid' => $companyId, 'fy_id' => $fyId, 'iid' => $itemId]
            );
            $totalQty += (float)($in['q'] ?? 0);
            $totalVal += (float)($in['v'] ?? 0);

            if ($totalQty > 0) {
                return round($totalVal / $totalQty, 2);
            }
        }

        // Fallback to all-time inward movements then item master purchase_rate
        $row = $db->fetchOne(
            "SELECT SUM(`qty_in`) AS total_qty, SUM(`total_value`) AS total_val
             FROM `stock_movements`
             WHERE `company_id` = :company_id AND `item_id` = :item_id AND `qty_in` > 0 AND `is_cancelled` = 0",
            ['company_id' => $companyId, 'item_id' => $itemId]
        );
        if ($row && (float)$row['total_qty'] > 0) {
            return round((float)$row['total_val'] / (float)$row['total_qty'], 2);
        }

        $item = $db->fetchOne(
            "SELECT `purchase_rate` FROM `items` WHERE `id` = :id AND `company_id` = :comp_id",
            ['id' => $itemId, 'comp_id' => $companyId]
        );
        return $item ? round((float)$item['purchase_rate'], 2) : 0.00;
    }

    /**
     * Compute exact closing stock per (item_id, item_barcode_id, barcode, warehouse_id) for a given Financial Year.
     * Used by FyOpeningSnapshotService (provisional/reconciled/final carry-forward), Balance Sheet, and Stock Reports.
     *
     * Preserves purchase-batch barcodes without creating duplicate barcodes or stock movements.
     */
    public static function getBatchClosingStocksForFy(int $companyId, int $fyId, ?string $asOfDate = null): array
    {
        $db = Database::getInstance();
        $fy = FinancialYearService::getById($companyId, $fyId);
        if (!$fy) {
            return [];
        }

        $cutoffDate = $asOfDate ?: (string)$fy['end_date'];
        $snapId = self::getActiveOpeningSnapshotId($companyId, $fyId);

        // Fetch item metadata (active & non-deleted)
        $itemRows = $db->fetchAll(
            "SELECT `id`, `name`, `code`, `barcode`, `purchase_rate`, `selling_rate`, `mrp`
             FROM `items`
             WHERE `company_id` = :cid AND `is_deleted` = 0",
            ['cid' => $companyId]
        );
        $itemsById = [];
        foreach ($itemRows as $ir) {
            $itemsById[(int)$ir['id']] = $ir;
        }

        // Fetch item_barcodes lookup
        $ibById = [];
        try {
            $ibRows = $db->fetchAll(
                "SELECT * FROM `item_barcodes` WHERE `company_id` = :cid",
                ['cid' => $companyId]
            );
            foreach ($ibRows as $ib) {
                $ibById[(int)$ib['id']] = $ib;
            }
        } catch (\Throwable $e) {}

        // Buckets keyed by "item_id|item_barcode_id|warehouse_id"
        $buckets = [];
        $makeKey = static function (int $itemId, ?int $ibId, ?int $whId): string {
            return $itemId . '|' . ($ibId ?: 0) . '|' . ($whId ?: 0);
        };

        // 1. Seed from this FY's active opening stock batch snapshot (if any)
        if ($snapId !== null) {
            $openRows = $db->fetchAll(
                "SELECT * FROM `fy_opening_stock_batches`
                 WHERE `company_id` = :cid AND `snapshot_id` = :sid",
                ['cid' => $companyId, 'sid' => $snapId]
            );
            foreach ($openRows as $or) {
                $iid = (int)$or['item_id'];
                if (!isset($itemsById[$iid])) {
                    continue;
                }
                $ibId = !empty($or['item_barcode_id']) ? (int)$or['item_barcode_id'] : null;
                $whId = !empty($or['warehouse_id']) ? (int)$or['warehouse_id'] : null;
                $k = $makeKey($iid, $ibId, $whId);

                $buckets[$k] = [
                    'item_id' => $iid,
                    'item_name' => $itemsById[$iid]['name'],
                    'item_barcode_id' => $ibId,
                    'barcode' => $or['barcode'] ?: ($itemsById[$iid]['barcode'] ?? null),
                    'origin_fy_id' => !empty($or['origin_fy_id']) ? (int)$or['origin_fy_id'] : $fyId,
                    'purchase_id' => !empty($or['purchase_id']) ? (int)$or['purchase_id'] : null,
                    'purchase_item_id' => !empty($or['purchase_item_id']) ? (int)$or['purchase_item_id'] : null,
                    'warehouse_id' => $whId,
                    'opening_qty' => (float)$or['opening_qty'],
                    'opening_value' => (float)$or['opening_value'],
                    'in_qty' => 0.0,
                    'in_value' => 0.0,
                    'out_qty' => 0.0,
                    'cost_rate' => (float)$or['cost_rate'],
                    'valuation_method' => (string)$or['valuation_method'],
                    'selling_rate' => $or['selling_rate'] !== null ? (float)$or['selling_rate'] : (float)$itemsById[$iid]['selling_rate'],
                    'mrp' => $or['mrp'] !== null ? (float)$or['mrp'] : (float)$itemsById[$iid]['mrp'],
                ];
            }
        }

        // 2. Apply all non-cancelled movements inside this FY up to `$cutoffDate`
        $movRows = $db->fetchAll(
            "SELECT `item_id`, `item_barcode_id`, `barcode`, `warehouse_id`,
                    `transaction_type`, `transaction_id`, `transaction_item_id`,
                    `qty_in`, `qty_out`, `rate`, `total_value`
             FROM `stock_movements`
             WHERE `company_id` = :cid
               AND `financial_year_id` = :fy_id
               AND `is_cancelled` = 0
               AND `transaction_date` <= :cutoff
             ORDER BY `transaction_date` ASC, `id` ASC",
            ['cid' => $companyId, 'fy_id' => $fyId, 'cutoff' => $cutoffDate]
        );

        foreach ($movRows as $m) {
            $iid = (int)$m['item_id'];
            if (!isset($itemsById[$iid])) {
                continue;
            }
            $ibId = !empty($m['item_barcode_id']) ? (int)$m['item_barcode_id'] : null;
            $whId = !empty($m['warehouse_id']) ? (int)$m['warehouse_id'] : null;
            $k = $makeKey($iid, $ibId, $whId);

            if (!isset($buckets[$k])) {
                $ibMeta = ($ibId && isset($ibById[$ibId])) ? $ibById[$ibId] : null;
                $bc = $m['barcode'] ?: ($ibMeta['barcode'] ?? ($itemsById[$iid]['barcode'] ?? null));
                $batchCost = ($ibMeta && $ibMeta['purchase_rate'] !== null && (float)$ibMeta['purchase_rate'] > 0)
                    ? (float)$ibMeta['purchase_rate']
                    : 0.0;
                $buckets[$k] = [
                    'item_id' => $iid,
                    'item_name' => $itemsById[$iid]['name'],
                    'item_barcode_id' => $ibId,
                    'barcode' => $bc,
                    'origin_fy_id' => ($ibMeta && !empty($ibMeta['financial_year_id'])) ? (int)$ibMeta['financial_year_id'] : $fyId,
                    'purchase_id' => $ibMeta && !empty($ibMeta['purchase_id']) ? (int)$ibMeta['purchase_id'] : ($m['transaction_type'] === 'purchase' ? (int)$m['transaction_id'] : null),
                    'purchase_item_id' => $ibMeta && !empty($ibMeta['purchase_item_id']) ? (int)$ibMeta['purchase_item_id'] : ($m['transaction_type'] === 'purchase' ? (int)$m['transaction_item_id'] : null),
                    'warehouse_id' => $whId,
                    'opening_qty' => 0.0,
                    'opening_value' => 0.0,
                    'in_qty' => 0.0,
                    'in_value' => 0.0,
                    'out_qty' => 0.0,
                    'cost_rate' => $batchCost,
                    'valuation_method' => $ibId ? 'batch_cost' : 'wac',
                    'selling_rate' => ($ibMeta && $ibMeta['selling_rate'] !== null && (float)$ibMeta['selling_rate'] > 0)
                        ? (float)$ibMeta['selling_rate']
                        : (float)$itemsById[$iid]['selling_rate'],
                    'mrp' => ($ibMeta && $ibMeta['mrp'] !== null && (float)$ibMeta['mrp'] > 0)
                        ? (float)$ibMeta['mrp']
                        : (float)$itemsById[$iid]['mrp'],
                ];
            }

            $qIn = (float)$m['qty_in'];
            $qOut = (float)$m['qty_out'];
            $val = (float)$m['total_value'];
            if ($qIn > 0) {
                $buckets[$k]['in_qty'] += $qIn;
                $buckets[$k]['in_value'] += ($val > 0 ? $val : round($qIn * (float)$m['rate'], 2));
            }
            if ($qOut > 0) {
                $buckets[$k]['out_qty'] += $qOut;
            }
        }

        // 3. Finalize closing qty, cost rate, and valuation per bucket
        $results = [];
        foreach ($buckets as $b) {
            $closingQty = round($b['opening_qty'] + $b['in_qty'] - $b['out_qty'], 3);
            if (abs($closingQty) < 0.0005) {
                continue; // Fully depleted batch/item — do not carry forward zero qty
            }

            $costRate = $b['cost_rate'];
            $valMethod = $b['valuation_method'];

            if ($valMethod === 'batch_cost' && $costRate > 0) {
                $finalRate = round($costRate, 2);
            } else {
                $totalPoolQty = $b['opening_qty'] + $b['in_qty'];
                $totalPoolVal = $b['opening_value'] + $b['in_value'];
                if ($totalPoolQty > 0 && $totalPoolVal > 0) {
                    $finalRate = round($totalPoolVal / $totalPoolQty, 2);
                } elseif ($costRate > 0) {
                    $finalRate = round($costRate, 2);
                } else {
                    $finalRate = round((float)($itemsById[$b['item_id']]['purchase_rate'] ?? 0), 2);
                }
            }

            $closingVal = round($closingQty * $finalRate, 2);
            $b['closing_qty'] = $closingQty;
            $b['cost_rate'] = $finalRate;
            $b['closing_value'] = $closingVal;
            $results[] = $b;
        }

        return $results;
    }

    /**
     * Synchronize missing item purchase rates from actual purchase bills
     */
    public static function syncItemPurchaseRatesFromBills(int $companyId): void
    {
        $db = Database::getInstance();
        $sql = "UPDATE `items` i
                JOIN (
                    SELECT pi.item_id, pi.rate
                    FROM `purchase_items` pi
                    JOIN (
                        SELECT item_id, MAX(id) as max_id
                        FROM `purchase_items`
                        WHERE company_id = :comp_id1
                        GROUP BY item_id
                    ) latest ON pi.id = latest.max_id
                    WHERE pi.company_id = :comp_id2
                ) latest_p ON i.id = latest_p.item_id
                SET i.purchase_rate = latest_p.rate
                WHERE i.company_id = :comp_id3
                  AND (i.purchase_rate IS NULL OR i.purchase_rate <= 0)";

        $db->execute($sql, [
            'comp_id1' => $companyId,
            'comp_id2' => $companyId,
            'comp_id3' => $companyId,
        ]);

        $sqlOpening = "UPDATE `stock_movements` sm
                       JOIN `items` i ON sm.item_id = i.id
                       SET sm.rate = i.purchase_rate, sm.total_value = ROUND(sm.qty_in * i.purchase_rate, 2)
                       WHERE sm.company_id = :comp_id
                         AND sm.transaction_type = 'opening'
                         AND (sm.rate IS NULL OR sm.rate <= 0)
                         AND i.purchase_rate > 0";
        $db->execute($sqlOpening, ['comp_id' => $companyId]);
    }

    /**
     * Calculate Total Stock Asset Value across all inventory items (FY-scoped & snapshot-anchored).
     */
    public static function getTotalStockAssetValue(int $companyId, ?int $fyId = null, ?string $asOfDate = null): float
    {
        self::syncItemPurchaseRatesFromBills($companyId);
        $fyId = $fyId ?? Session::getFinancialYearId();

        if ($fyId && $fyId > 0) {
            $batches = self::getBatchClosingStocksForFy($companyId, $fyId, $asOfDate);
            $sum = 0.0;
            foreach ($batches as $b) {
                if ((float)$b['closing_qty'] > 0) {
                    $sum += (float)$b['closing_value'];
                }
            }
            return round($sum, 2);
        }

        // Legacy fallback when no FY context
        $db = Database::getInstance();
        $sql = "SELECT COALESCE(SUM(item_stock.current_stock * COALESCE(
                    NULLIF(item_wac.cost_rate, 0),
                    NULLIF(latest_pr.latest_rate, 0),
                    NULLIF(i.purchase_rate, 0),
                    0
                )), 0)
                FROM (
                    SELECT sm.item_id, SUM(sm.qty_in - sm.qty_out) as current_stock
                    FROM `stock_movements` sm
                    WHERE sm.company_id = :comp_id AND sm.is_cancelled = 0
                    GROUP BY sm.item_id
                    HAVING current_stock > 0
                ) item_stock
                JOIN `items` i ON item_stock.item_id = i.id AND i.is_deleted = 0
                LEFT JOIN (
                    SELECT sm_in.item_id,
                           CASE WHEN SUM(sm_in.qty_in) > 0 THEN ROUND(SUM(sm_in.total_value) / SUM(sm_in.qty_in), 2) ELSE 0 END as cost_rate
                    FROM `stock_movements` sm_in
                    WHERE sm_in.company_id = :comp_id2 AND sm_in.qty_in > 0 AND sm_in.is_cancelled = 0
                    GROUP BY sm_in.item_id
                ) item_wac ON item_stock.item_id = item_wac.item_id
                LEFT JOIN (
                    SELECT pi.item_id, pi.rate as latest_rate
                    FROM `purchase_items` pi
                    JOIN (
                        SELECT item_id, MAX(id) as max_pi_id
                        FROM `purchase_items`
                        WHERE company_id = :comp_id3
                        GROUP BY item_id
                    ) latest_pi ON pi.id = latest_pi.max_pi_id
                ) latest_pr ON item_stock.item_id = latest_pr.item_id";

        return round((float)$db->fetchValue($sql, [
            'comp_id' => $companyId,
            'comp_id2' => $companyId,
            'comp_id3' => $companyId,
        ]), 2);
    }
}
