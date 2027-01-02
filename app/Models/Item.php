<?php
namespace App\Models;

use App\Core\Model;

class Item extends Model
{
    protected string $table = 'items';
    protected bool $tenantScoped = true;
    protected bool $useSoftDelete = true;

    public function getItemsWithDetails(?string $search = null, ?int $groupId = null): array
    {
        $companyId = $this->getCompanyId();
        $fyId = (int)(\App\Core\Session::getFinancialYearId() ?? 0);
        $snapId = ($fyId > 0) ? \App\Services\StockEngine::getActiveOpeningSnapshotId($companyId, $fyId) : null;

        if ($fyId > 0 && $snapId !== null) {
            $stockExpr = "(COALESCE((SELECT SUM(osb.opening_qty) FROM `fy_opening_stock_batches` osb WHERE osb.item_id = i.id AND osb.company_id = :comp_id_osb AND osb.snapshot_id = :snap_id_osb), 0)
                         + COALESCE((SELECT SUM(sm.qty_in - sm.qty_out) FROM `stock_movements` sm WHERE sm.item_id = i.id AND sm.company_id = :comp_id_sm AND sm.financial_year_id = :fy_id_sm AND sm.is_cancelled = 0), 0))";
            $params = [
                'comp_id_osb' => $companyId,
                'snap_id_osb' => $snapId,
                'comp_id_sm' => $companyId,
                'fy_id_sm' => $fyId,
                'comp_id' => $companyId,
            ];
        } elseif ($fyId > 0) {
            $stockExpr = "COALESCE((SELECT SUM(sm.qty_in - sm.qty_out) FROM `stock_movements` sm WHERE sm.item_id = i.id AND sm.company_id = :comp_id_sm AND sm.financial_year_id = :fy_id_sm AND sm.is_cancelled = 0), 0)";
            $params = [
                'comp_id_sm' => $companyId,
                'fy_id_sm' => $fyId,
                'comp_id' => $companyId,
            ];
        } else {
            $stockExpr = "COALESCE((SELECT SUM(sm.qty_in - sm.qty_out) FROM `stock_movements` sm WHERE sm.item_id = i.id AND sm.company_id = :comp_id_sm AND sm.is_cancelled = 0), 0)";
            $params = [
                'comp_id_sm' => $companyId,
                'comp_id' => $companyId,
            ];
        }

        $sql = "SELECT i.*, ig.name as group_name, u.short_name as unit_name,
                       {$stockExpr} as current_stock
                FROM `items` i
                LEFT JOIN `item_groups` ig ON i.group_id = ig.id
                LEFT JOIN `units` u ON i.unit_id = u.id
                WHERE i.company_id = :comp_id AND i.is_deleted = 0";

        if ($groupId) {
            $sql .= " AND i.group_id = :group_id";
            $params['group_id'] = $groupId;
        }

        $search = $search !== null ? trim($search) : null;
        if ($search !== null && $search !== '') {
            $like = "%{$search}%";
            $sql .= " AND (i.name LIKE :search1 OR i.code LIKE :search2 OR i.barcode LIKE :search3 OR i.hsn_sac LIKE :search4)";
            $params['search1'] = $like;
            $params['search2'] = $like;
            $params['search3'] = $like;
            $params['search4'] = $like;
        }

        $sql .= " ORDER BY i.name ASC";
        return $this->db->fetchAll($sql, $params);
    }

    public function findByBarcode(string $barcode): ?array
    {
        $companyId = $this->getCompanyId();
        $barcode = trim($barcode);
        if ($barcode === '') {
            return null;
        }

        // 1. Check per-row / multi-barcode mappings first (most recent batch takes precedence for pricing)
        try {
            $batchRow = $this->db->fetchOne(
                "SELECT i.*, u.short_name as unit_name,
                        ib.barcode AS matched_barcode,
                        ib.purchase_rate AS batch_purchase_rate,
                        ib.selling_rate AS batch_selling_rate,
                        ib.mrp AS batch_mrp,
                        COALESCE((SELECT SUM(qty_in - qty_out) FROM `stock_movements` sm WHERE sm.item_id = i.id AND sm.company_id = :comp_id_sm AND sm.is_cancelled = 0), 0) as current_stock
                 FROM `item_barcodes` ib
                 JOIN `items` i ON i.id = ib.item_id
                 LEFT JOIN `units` u ON i.unit_id = u.id
                 WHERE ib.company_id = :comp_id AND i.company_id = :comp_id_i AND i.is_deleted = 0
                   AND LOWER(TRIM(ib.barcode)) = LOWER(:barcode)
                 ORDER BY ib.id DESC
                 LIMIT 1",
                [
                    'comp_id_sm' => $companyId,
                    'comp_id' => $companyId,
                    'comp_id_i' => $companyId,
                    'barcode' => $barcode,
                ]
            );
            if ($batchRow) {
                $batchRow['barcode'] = $batchRow['matched_barcode'];
                if ($batchRow['batch_purchase_rate'] !== null && (float)$batchRow['batch_purchase_rate'] > 0) {
                    $batchRow['purchase_rate'] = $batchRow['batch_purchase_rate'];
                }
                if ($batchRow['batch_selling_rate'] !== null && (float)$batchRow['batch_selling_rate'] > 0) {
                    $batchRow['selling_rate'] = $batchRow['batch_selling_rate'];
                }
                if ($batchRow['batch_mrp'] !== null && (float)$batchRow['batch_mrp'] > 0) {
                    $batchRow['mrp'] = $batchRow['batch_mrp'];
                }
                $batchRow['current_stock'] = \App\Services\StockEngine::getItemStock($companyId, (int)$batchRow['id']);
                unset($batchRow['matched_barcode'], $batchRow['batch_purchase_rate'], $batchRow['batch_selling_rate'], $batchRow['batch_mrp']);
                return $batchRow;
            }
        } catch (\Throwable $e) {
            // Fall through to primary items.barcode lookup if item_barcodes table does not exist yet
        }

        // 2. Fallback to primary item master barcode
        $sql = "SELECT i.*, u.short_name as unit_name,
                       COALESCE((SELECT SUM(qty_in - qty_out) FROM `stock_movements` sm WHERE sm.item_id = i.id AND sm.company_id = :comp_id_sm AND sm.is_cancelled = 0), 0) as current_stock
                FROM `items` i
                LEFT JOIN `units` u ON i.unit_id = u.id
                WHERE i.company_id = :comp_id AND LOWER(TRIM(i.barcode)) = LOWER(:barcode) AND i.is_deleted = 0
                LIMIT 1";
        $itemRow = $this->db->fetchOne($sql, ['comp_id_sm' => $companyId, 'comp_id' => $companyId, 'barcode' => $barcode]);
        if ($itemRow) {
            $itemRow['current_stock'] = \App\Services\StockEngine::getItemStock($companyId, (int)$itemRow['id']);
        }
        return $itemRow ?: null;
    }

    /**
     * Shared Item Master Sale Price updater used by both Purchase Entry Grid and Opening Stock Entry Grid.
     * Enforces tenant isolation, authoritative server-side Cost Basis calculation, and audit logging.
     */
    public static function applyGridSalePriceUpdates(
        \App\Core\Database $db,
        int $companyId,
        int $userId,
        string $sourceVoucherNumber,
        array $updates,
        string $sourceLabel = 'Purchase Grid'
    ): void {
        foreach ($updates as $entry) {
            $itemId = (int)($entry['item_id'] ?? 0);
            if ($itemId <= 0) {
                continue;
            }

            $item = $db->fetchOne(
                "SELECT `id`, `name`, `selling_rate` FROM `items` WHERE `id` = :id AND `company_id` = :comp_id AND `is_deleted` = 0 LIMIT 1",
                ['id' => $itemId, 'comp_id' => $companyId]
            );
            if (!$item) {
                continue;
            }

            $qty = max(0.0, (float)($entry['quantity'] ?? 0));
            $rate = max(0.0, (float)($entry['rate'] ?? 0));
            $taxable = max(0.0, (float)($entry['taxable_amount'] ?? ($qty * $rate)));
            $costBasis = $qty > 0.0 ? round($taxable / $qty, 2) : round($rate, 2);
            $mode = (($entry['mode'] ?? '') === 'percentage') ? 'percentage' : 'manual';

            if ($mode === 'percentage') {
                $rawPct = $entry['markup_percent'] ?? null;
                if ($rawPct === null || $rawPct === '' || !is_numeric($rawPct)) {
                    continue;
                }
                $markupPercent = round((float)$rawPct, 2);
                if ($markupPercent < -100.0) {
                    continue;
                }
                $newSalePrice = max(0.0, round($costBasis * (1.0 + ($markupPercent / 100.0)), 2));
            } else {
                $rawPrice = $entry['sale_price'] ?? null;
                if ($rawPrice === null || $rawPrice === '' || !is_numeric($rawPrice)) {
                    continue;
                }
                $newSalePrice = round((float)$rawPrice, 2);
                if ($newSalePrice < 0.0) {
                    continue;
                }
                $markupPercent = $costBasis > 0.0
                    ? round((($newSalePrice - $costBasis) / $costBasis) * 100.0, 2)
                    : 0.00;
            }

            $oldSalePrice = round((float)($item['selling_rate'] ?? 0), 2);
            if (abs($newSalePrice - $oldSalePrice) < 0.005) {
                continue;
            }

            $db->execute(
                "UPDATE `items` SET `selling_rate` = :sale_price, `updated_at` = NOW() WHERE `id` = :id AND `company_id` = :comp_id",
                ['sale_price' => $newSalePrice, 'id' => $itemId, 'comp_id' => $companyId]
            );

            AuditLog::log('Item Sale Price Updated via ' . $sourceLabel, 'Items', $itemId, [
                'item_name' => $item['name'] ?? '',
                'voucher_number' => $sourceVoucherNumber,
                'old_selling_rate' => $oldSalePrice,
                'new_selling_rate' => $newSalePrice,
                'cost_basis' => $costBasis,
                'markup_percent' => $markupPercent,
                'calculation_method' => $mode,
                'updated_by' => $userId,
            ]);
        }
    }
}
