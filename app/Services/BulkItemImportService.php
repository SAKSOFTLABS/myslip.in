<?php
namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\Item;
use RuntimeException;

/**
 * MYSLIP.IN — Bulk Item Master Excel Import Service (Cloud & Offline Shared)
 *
 * Strictly company-isolated, reuses existing Item model, StockEngine, BarcodeService,
 * and Item Master validation rules without altering existing Item Master flows.
 */
class BulkItemImportService
{
    public const MAX_IMPORT_ROWS = 5000;

    /**
     * Authoritative Item Master target fields available for column mapping.
     */
    public static function getTargetFields(): array
    {
        return [
            'name' => [
                'label' => 'Item Name',
                'required' => true,
                'aliases' => ['item name', 'name', 'product name', 'product', 'item', 'item description', 'title'],
            ],
            'code' => [
                'label' => 'Item Code / SKU',
                'required' => false,
                'aliases' => ['item code', 'code', 'sku', 'item code / sku', 'product code', 'part no', 'part number'],
            ],
            'barcode' => [
                'label' => 'Barcode',
                'required' => false,
                'aliases' => ['barcode', 'bar code', 'ean', 'upc', 'barcode number'],
            ],
            'group_name' => [
                'label' => 'Item Group / Category',
                'required' => false,
                'aliases' => ['item group', 'group', 'category', 'item group / category', 'item category', 'group name'],
            ],
            'unit_name' => [
                'label' => 'Unit (e.g. PCS, KG)',
                'required' => false,
                'aliases' => ['unit', 'uom', 'unit name', 'units', 'unit (e.g. pcs, kg)', 'measure'],
            ],
            'hsn_sac' => [
                'label' => 'HSN / SAC Code',
                'required' => false,
                'aliases' => ['hsn', 'sac', 'hsn/sac', 'hsn / sac', 'hsn code', 'hsn / sac code', 'hsn_sac'],
            ],
            'gst_rate' => [
                'label' => 'GST Rate (%)',
                'required' => false,
                'aliases' => ['gst', 'gst %', 'gst rate', 'gst rate (%)', 'tax', 'tax %', 'tax rate', 'gst_rate'],
            ],
            'purchase_rate' => [
                'label' => 'Purchase Rate',
                'required' => false,
                'aliases' => ['purchase rate', 'purchase price', 'cost', 'cost rate', 'cost price', 'buying price', 'purchase_rate'],
            ],
            'selling_rate' => [
                'label' => 'Selling Rate / Sale Price',
                'required' => false,
                'aliases' => ['selling rate', 'sale price', 'sales price', 'selling price', 'selling rate / sale price', 'rate', 'price', 'selling_rate'],
            ],
            'mrp' => [
                'label' => 'MRP',
                'required' => false,
                'aliases' => ['mrp', 'max retail price', 'retail price'],
            ],
            'opening_stock' => [
                'label' => 'Opening Stock',
                'required' => false,
                'aliases' => ['opening stock', 'opening qty', 'opening quantity', 'stock', 'qty', 'opening_stock'],
            ],
            'min_stock' => [
                'label' => 'Minimum Stock',
                'required' => false,
                'aliases' => ['min stock', 'minimum stock', 'min_stock'],
            ],
            'max_stock' => [
                'label' => 'Maximum Stock',
                'required' => false,
                'aliases' => ['max stock', 'maximum stock', 'max_stock'],
            ],
            'reorder_level' => [
                'label' => 'Reorder Level',
                'required' => false,
                'aliases' => ['reorder level', 'reorder', 'reorder qty', 'reorder_level'],
            ],
            'description' => [
                'label' => 'Description',
                'required' => false,
                'aliases' => ['description', 'remarks', 'notes', 'details'],
            ],
        ];
    }

    /**
     * Standard Excel Template headers and sample rows for download.
     */
    public static function getTemplateDefinition(): array
    {
        $headers = [
            'Item Name',
            'Item Code / SKU',
            'Barcode',
            'Item Group',
            'Unit',
            'HSN / SAC',
            'GST Rate (%)',
            'Purchase Rate',
            'Selling Rate',
            'MRP',
            'Opening Stock',
            'Min Stock',
            'Max Stock',
            'Reorder Level',
            'Description',
        ];
        $sampleRows = [
            ['Wireless Mouse', 'WM-101', '', 'Electronics', 'PCS', '84716060', '18', '350', '550', '599', '25', '5', '100', '10', '2.4GHz optical wireless mouse'],
            ['A4 Copier Paper (500 Sheets)', 'PAP-A4', '', 'Stationery', 'BOX', '48025690', '12', '210', '280', '300', '50', '10', '200', '20', '75 GSM bright white paper'],
        ];
        return ['headers' => $headers, 'rows' => $sampleRows];
    }

    /**
     * Smart auto-matching of uploaded Excel column headers to Item Master target fields.
     *
     * @return array<string, int|null> fieldKey => excelColumnIndex
     */
    public static function autoMapColumns(array $excelHeaders): array
    {
        $fields = self::getTargetFields();
        $normalizedHeaders = [];
        foreach ($excelHeaders as $idx => $h) {
            $normalizedHeaders[(int)$idx] = self::normalizeHeaderName((string)$h);
        }

        $mapping = [];
        $usedCols = [];

        foreach ($fields as $fieldKey => $meta) {
            $matchedCol = null;
            // Exact alias match first
            foreach ($meta['aliases'] as $alias) {
                $normAlias = self::normalizeHeaderName($alias);
                foreach ($normalizedHeaders as $idx => $nh) {
                    if (isset($usedCols[$idx])) continue;
                    if ($nh === $normAlias) {
                        $matchedCol = $idx;
                        break 2;
                    }
                }
            }
            // Partial match fallback
            if ($matchedCol === null) {
                foreach ($meta['aliases'] as $alias) {
                    $normAlias = self::normalizeHeaderName($alias);
                    if (strlen($normAlias) < 3) continue;
                    foreach ($normalizedHeaders as $idx => $nh) {
                        if (isset($usedCols[$idx])) continue;
                        if (str_contains($nh, $normAlias) || str_contains($normAlias, $nh)) {
                            $matchedCol = $idx;
                            break 2;
                        }
                    }
                }
            }

            if ($matchedCol !== null) {
                $usedCols[$matchedCol] = true;
            }
            $mapping[$fieldKey] = $matchedCol;
        }

        return $mapping;
    }

    private static function normalizeHeaderName(string $name): string
    {
        $s = strtolower(trim($name));
        $s = str_replace(['*', '(required)', 'required', '₹', 'rs.', 'rs'], '', $s);
        $s = preg_replace('/[^a-z0-9%]+/', ' ', $s);
        return trim((string)$s);
    }

    private static function parseNumeric(string $raw, string $fieldLabel, array &$errors, bool $allowPercentSign = false, ?float $maxVal = null): float
    {
        $clean = trim($raw);
        if ($clean === '') {
            return 0.0;
        }
        $clean = str_replace([',', '₹', 'Rs.', 'Rs', 'INR', ' '], '', $clean);
        if ($allowPercentSign) {
            $clean = rtrim($clean, '%');
        }
        if (!is_numeric($clean)) {
            $errors[] = "{$fieldLabel} must be a valid number (got \"{$raw}\").";
            return 0.0;
        }
        $val = (float)$clean;
        if ($val < 0) {
            $errors[] = "{$fieldLabel} cannot be negative.";
            return 0.0;
        }
        if ($maxVal !== null && $val > $maxVal) {
            $errors[] = "{$fieldLabel} cannot exceed {$maxVal}.";
            return 0.0;
        }
        return $val;
    }

    /**
     * Load company-scoped lookup maps (existing items, units, item groups) for fast validation & import.
     */
    private static function loadCompanyContext(int $companyId): array
    {
        $db = Database::getInstance();

        $existingItems = $db->fetchAll(
            "SELECT `id`, `name`, `code`, `barcode` FROM `items` WHERE `company_id` = :cid AND `is_deleted` = 0",
            ['cid' => $companyId]
        );
        $existingNames = [];
        $existingCodes = [];
        $existingBarcodes = [];
        foreach ($existingItems as $it) {
            $n = mb_strtolower(trim((string)$it['name']));
            if ($n !== '') $existingNames[$n] = (int)$it['id'];
            $c = mb_strtolower(trim((string)($it['code'] ?? '')));
            if ($c !== '') $existingCodes[$c] = (int)$it['id'];
            $b = mb_strtolower(trim((string)($it['barcode'] ?? '')));
            if ($b !== '') $existingBarcodes[$b] = (int)$it['id'];
        }

        // Units (system-wide + company-specific)
        $units = $db->fetchAll(
            "SELECT `id`, `name`, `short_name` FROM `units` WHERE (`company_id` IS NULL OR `company_id` = :cid) AND `status` = 'active' ORDER BY `id` ASC",
            ['cid' => $companyId]
        );
        $unitMap = [];
        $defaultUnitId = null;
        foreach ($units as $u) {
            $uid = (int)$u['id'];
            if ($defaultUnitId === null) $defaultUnitId = $uid;
            $sn = mb_strtolower(trim((string)$u['short_name']));
            $fn = mb_strtolower(trim((string)$u['name']));
            if ($sn === 'pcs') $defaultUnitId = $uid;
            if ($sn !== '') $unitMap[$sn] = ['id' => $uid, 'label' => (string)$u['short_name']];
            if ($fn !== '') $unitMap[$fn] = ['id' => $uid, 'label' => (string)$u['short_name']];
        }

        // Item groups (company-specific)
        $groups = $db->fetchAll(
            "SELECT `id`, `name` FROM `item_groups` WHERE `company_id` = :cid AND `status` = 'active'",
            ['cid' => $companyId]
        );
        $groupMap = [];
        foreach ($groups as $g) {
            $gn = mb_strtolower(trim((string)$g['name']));
            if ($gn !== '') $groupMap[$gn] = ['id' => (int)$g['id'], 'name' => (string)$g['name']];
        }

        $barcodeEnabled = GlobalSettingsService::isBarcodeEnabled($companyId);
        $allowDupBarcode = false;
        if ($barcodeEnabled) {
            $bcCfg = BarcodeService::getConfig($companyId);
            $allowDupBarcode = !empty($bcCfg['allow_duplicate']);
        }

        return [
            'existing_names' => $existingNames,
            'existing_codes' => $existingCodes,
            'existing_barcodes' => $existingBarcodes,
            'unit_map' => $unitMap,
            'default_unit_id' => $defaultUnitId,
            'group_map' => $groupMap,
            'barcode_enabled' => $barcodeEnabled,
            'allow_dup_barcode' => $allowDupBarcode,
        ];
    }

    /**
     * Validate and preview every mapped Excel row against existing Item Master rules (dry-run).
     */
    public static function validateMappedRows(int $companyId, array $rawRows, array $columnMap, array $options = []): array
    {
        if ($companyId <= 0) {
            throw new RuntimeException('Active company is required.');
        }
        if (!isset($columnMap['name']) || $columnMap['name'] === '' || $columnMap['name'] === null) {
            throw new RuntimeException('Please map the required "Item Name" column before previewing.');
        }

        $autoCreateGroups = !empty($options['auto_create_groups']);
        $ctx = self::loadCompanyContext($companyId);

        $seenNames = [];
        $seenCodes = [];
        $seenBarcodes = [];

        $validCount = 0;
        $duplicateCount = 0;
        $errorCount = 0;
        $validatedRows = [];

        $getVal = static function (array $row, array $map, string $field): string {
            if (!isset($map[$field]) || $map[$field] === '' || $map[$field] === null) {
                return '';
            }
            $idx = (int)$map[$field];
            return trim((string)($row[$idx] ?? ''));
        };

        foreach ($rawRows as $i => $rawRow) {
            if ($i >= self::MAX_IMPORT_ROWS) {
                break;
            }
            $excelRowNum = $i + 2; // Row 1 is headers
            $errors = [];
            $warnings = [];
            $isDuplicate = false;

            $name = $getVal($rawRow, $columnMap, 'name');
            $code = $getVal($rawRow, $columnMap, 'code');
            $barcode = $getVal($rawRow, $columnMap, 'barcode');
            $groupName = $getVal($rawRow, $columnMap, 'group_name');
            $unitName = $getVal($rawRow, $columnMap, 'unit_name');
            $hsnSac = $getVal($rawRow, $columnMap, 'hsn_sac');
            $description = $getVal($rawRow, $columnMap, 'description');

            if ($name === '') {
                $errors[] = 'Item Name is required.';
            } elseif (mb_strlen($name) > 200) {
                $errors[] = 'Item Name exceeds 200 characters.';
            }
            if ($code !== '' && mb_strlen($code) > 50) {
                $errors[] = 'Item Code exceeds 50 characters.';
            }
            if ($barcode !== '' && mb_strlen($barcode) > 100) {
                $errors[] = 'Barcode exceeds 100 characters.';
            }
            if ($hsnSac !== '' && mb_strlen($hsnSac) > 20) {
                $errors[] = 'HSN/SAC exceeds 20 characters.';
            }

            $gstRate = self::parseNumeric($getVal($rawRow, $columnMap, 'gst_rate'), 'GST Rate', $errors, true, 100.0);
            $purchaseRate = self::parseNumeric($getVal($rawRow, $columnMap, 'purchase_rate'), 'Purchase Rate', $errors);
            $sellingRate = self::parseNumeric($getVal($rawRow, $columnMap, 'selling_rate'), 'Selling Rate', $errors);
            $mrp = self::parseNumeric($getVal($rawRow, $columnMap, 'mrp'), 'MRP', $errors);
            $openingStock = self::parseNumeric($getVal($rawRow, $columnMap, 'opening_stock'), 'Opening Stock', $errors);
            $minStock = self::parseNumeric($getVal($rawRow, $columnMap, 'min_stock'), 'Min Stock', $errors);
            $maxStock = self::parseNumeric($getVal($rawRow, $columnMap, 'max_stock'), 'Max Stock', $errors);
            $reorderLevel = self::parseNumeric($getVal($rawRow, $columnMap, 'reorder_level'), 'Reorder Level', $errors);

            // Unit resolution
            $unitId = $ctx['default_unit_id'];
            $resolvedUnitLabel = 'PCS';
            if ($unitName !== '') {
                $uKey = mb_strtolower($unitName);
                if (isset($ctx['unit_map'][$uKey])) {
                    $unitId = $ctx['unit_map'][$uKey]['id'];
                    $resolvedUnitLabel = $ctx['unit_map'][$uKey]['label'];
                } else {
                    $errors[] = "Unknown Unit \"{$unitName}\" (use an existing unit such as PCS, KG, NOS, BOX).";
                }
            }

            // Item Group resolution
            $groupId = null;
            $willCreateGroup = false;
            if ($groupName !== '') {
                $gKey = mb_strtolower($groupName);
                if (isset($ctx['group_map'][$gKey])) {
                    $groupId = $ctx['group_map'][$gKey]['id'];
                } elseif ($autoCreateGroups) {
                    $willCreateGroup = true;
                    $warnings[] = "Will create Item Group \"{$groupName}\".";
                } else {
                    $errors[] = "Item Group \"{$groupName}\" does not exist (enable Auto-create Groups or create it first).";
                }
            }

            // Duplicate Checks (Existing Company DB + Intra-File)
            $normName = mb_strtolower($name);
            if ($normName !== '') {
                if (isset($ctx['existing_names'][$normName])) {
                    $isDuplicate = true;
                    $errors[] = "Duplicate item: \"{$name}\" already exists in Item Master.";
                } elseif (isset($seenNames[$normName])) {
                    $isDuplicate = true;
                    $errors[] = "Duplicate item in file: \"{$name}\" already appears on Excel row {$seenNames[$normName]}.";
                }
            }

            $normCode = mb_strtolower($code);
            if ($normCode !== '') {
                if (isset($ctx['existing_codes'][$normCode])) {
                    $isDuplicate = true;
                    $errors[] = "Duplicate Item Code \"{$code}\" already exists in Item Master.";
                } elseif (isset($seenCodes[$normCode])) {
                    $isDuplicate = true;
                    $errors[] = "Duplicate Item Code \"{$code}\" already appears on Excel row {$seenCodes[$normCode]}.";
                }
            }

            $normBc = mb_strtolower($barcode);
            if ($normBc !== '' && (!$ctx['barcode_enabled'] || !$ctx['allow_dup_barcode'])) {
                if (isset($ctx['existing_barcodes'][$normBc])) {
                    $isDuplicate = true;
                    $errors[] = "Duplicate Barcode \"{$barcode}\" already assigned to another item.";
                } elseif (isset($seenBarcodes[$normBc])) {
                    $isDuplicate = true;
                    $errors[] = "Duplicate Barcode \"{$barcode}\" already appears on Excel row {$seenBarcodes[$normBc]}.";
                }
            }
            if ($barcode !== '' && $ctx['barcode_enabled']) {
                $bcCheck = BarcodeService::validateBarcodeForItem($companyId, $barcode, null);
                if (!$bcCheck['valid']) {
                    $errors[] = (string)$bcCheck['error'];
                }
            }

            if (empty($errors)) {
                $status = 'valid';
                $validCount++;
                if ($normName !== '') $seenNames[$normName] = $excelRowNum;
                if ($normCode !== '') $seenCodes[$normCode] = $excelRowNum;
                if ($normBc !== '') $seenBarcodes[$normBc] = $excelRowNum;
            } elseif ($isDuplicate && count($errors) === 1) {
                $status = 'duplicate';
                $duplicateCount++;
            } else {
                $status = $isDuplicate ? 'duplicate' : 'error';
                if ($isDuplicate) {
                    $duplicateCount++;
                } else {
                    $errorCount++;
                }
            }

            $validatedRows[] = [
                'row_num' => $excelRowNum,
                'status' => $status,
                'errors' => $errors,
                'warnings' => $warnings,
                'data' => [
                    'name' => $name,
                    'code' => $code,
                    'barcode' => $barcode,
                    'group_id' => $groupId,
                    'group_name' => $groupName,
                    'will_create_group' => $willCreateGroup,
                    'unit_id' => $unitId,
                    'unit_label' => $resolvedUnitLabel,
                    'hsn_sac' => $hsnSac,
                    'gst_rate' => round($gstRate, 2),
                    'purchase_rate' => round($purchaseRate, 2),
                    'selling_rate' => round($sellingRate, 2),
                    'mrp' => round($mrp, 2),
                    'opening_stock' => round($openingStock, 3),
                    'min_stock' => round($minStock, 3),
                    'max_stock' => round($maxStock, 3),
                    'reorder_level' => round($reorderLevel, 3),
                    'description' => $description,
                ],
            ];
        }

        return [
            'total_rows' => count($validatedRows),
            'valid_count' => $validCount,
            'duplicate_count' => $duplicateCount,
            'error_count' => $errorCount,
            'rows' => $validatedRows,
        ];
    }

    /**
     * Execute bulk import into existing `items` table via existing Item model & StockEngine.
     */
    public static function executeImport(int $companyId, int $fyId, int $userId, array $rawRows, array $columnMap, array $options = []): array
    {
        $validation = self::validateMappedRows($companyId, $rawRows, $columnMap, $options);
        $autoCreateGroups = !empty($options['auto_create_groups']);

        $db = Database::getInstance();
        $itemModel = new Item();

        // Track newly created groups within this import batch
        $createdGroupsMap = [];
        $createdGroupsCount = 0;

        $importedCount = 0;
        $duplicateCount = 0;
        $failedCount = 0;
        $failureDetails = [];

        foreach ($validation['rows'] as $vr) {
            if ($vr['status'] !== 'valid') {
                if ($vr['status'] === 'duplicate') {
                    $duplicateCount++;
                } else {
                    $failedCount++;
                }
                $failureDetails[] = [
                    'row_num' => $vr['row_num'],
                    'name' => $vr['data']['name'] ?: '(Blank)',
                    'status' => $vr['status'],
                    'reason' => implode(' ', $vr['errors']),
                ];
                continue;
            }

            $d = $vr['data'];
            try {
                // Auto-create company-scoped Item Group if requested
                $groupId = $d['group_id'];
                if ($groupId === null && $d['group_name'] !== '' && $autoCreateGroups) {
                    $gKey = mb_strtolower($d['group_name']);
                    if (isset($createdGroupsMap[$gKey])) {
                        $groupId = $createdGroupsMap[$gKey];
                    } else {
                        $existingG = $db->fetchOne(
                            "SELECT `id` FROM `item_groups` WHERE `company_id` = :cid AND LOWER(TRIM(`name`)) = LOWER(:n) LIMIT 1",
                            ['cid' => $companyId, 'n' => $d['group_name']]
                        );
                        if ($existingG) {
                            $groupId = (int)$existingG['id'];
                        } else {
                            $db->execute(
                                "INSERT INTO `item_groups` (`company_id`, `name`, `status`) VALUES (:cid, :n, 'active')",
                                ['cid' => $companyId, 'n' => $d['group_name']]
                            );
                            $groupId = (int)$db->lastInsertId();
                            $createdGroupsCount++;
                        }
                        $createdGroupsMap[$gKey] = $groupId;
                    }
                }

                // Reuse existing Item Master model creation logic (100% identical to ItemController::store())
                $itemId = $itemModel->create([
                    'company_id' => $companyId,
                    'name' => $d['name'],
                    'code' => $d['code'] !== '' ? $d['code'] : null,
                    'barcode' => $d['barcode'] !== '' ? $d['barcode'] : null,
                    'group_id' => $groupId,
                    'unit_id' => $d['unit_id'],
                    'hsn_sac' => $d['hsn_sac'] !== '' ? $d['hsn_sac'] : null,
                    'gst_rate' => $d['gst_rate'],
                    'purchase_rate' => $d['purchase_rate'],
                    'selling_rate' => $d['selling_rate'],
                    'mrp' => $d['mrp'],
                    'opening_stock' => $d['opening_stock'],
                    'opening_stock_value' => round($d['opening_stock'] * $d['purchase_rate'], 2),
                    'min_stock' => $d['min_stock'],
                    'max_stock' => $d['max_stock'],
                    'reorder_level' => $d['reorder_level'],
                    'description' => $d['description'],
                    'status' => 'active',
                ]);

                // Record opening stock movement via StockEngine if opening_stock > 0 (exact match to ItemController::store())
                if ($d['opening_stock'] > 0 && $fyId > 0) {
                    StockEngine::recordMovement(
                        $companyId,
                        $fyId,
                        (int)$itemId,
                        'opening',
                        (int)$itemId,
                        null,
                        date('Y-m-d'),
                        $d['opening_stock'],
                        0.0,
                        $d['purchase_rate'],
                        round($d['opening_stock'] * $d['purchase_rate'], 2),
                        'Initial Opening Stock (Excel Bulk Import)'
                    );
                }

                $importedCount++;
            } catch (\Throwable $e) {
                $failedCount++;
                $failureDetails[] = [
                    'row_num' => $vr['row_num'],
                    'name' => $d['name'] ?: '(Blank)',
                    'status' => 'error',
                    'reason' => $e->getMessage(),
                ];
            }
        }

        AuditLog::log('Bulk Items Imported', 'Items', $companyId, [
            'imported' => $importedCount,
            'duplicates' => $duplicateCount,
            'failed' => $failedCount,
            'created_groups' => $createdGroupsCount,
        ]);

        return [
            'total_rows' => $validation['total_rows'],
            'imported_count' => $importedCount,
            'duplicate_count' => $duplicateCount,
            'failed_count' => $failedCount,
            'total_skipped_or_failed' => $duplicateCount + $failedCount,
            'created_groups' => $createdGroupsCount,
            'failures' => $failureDetails,
        ];
    }
}
