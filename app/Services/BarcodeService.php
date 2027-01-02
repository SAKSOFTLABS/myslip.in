<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use App\Models\AuditLog;

/**
 * Unified Premium Barcode Management, Sequence, Printer Configuration & Label Template Service
 * Shared across Cloud, Offline Standalone, and Offline LAN Server/Client editions.
 */
class BarcodeService
{
    public const KEY_BARCODE_CONFIG = 'barcode_module_config';

    public const DEFAULT_CONFIG = [
        'allow_duplicate' => false,
        'starting_number' => 1000,
        'use_prefix' => false,
        'prefix' => '',
        'symbology' => 'CODE128',
    ];

    public const DEFAULT_PRINTER_CONFIG = [
        'name' => 'Default Barcode Printer',
        'enabled' => true,
        'printer_name' => '',
        'printing_style' => 'browser',
        'paper_type' => 'continuous_roll',
        'labels_per_row' => 2,
        'rows_per_page' => 1,
        'top_margin_mm' => 0.0,
        'left_margin_mm' => 0.0,
        'label_width_mm' => 38.0,
        'label_height_mm' => 25.0,
        'horizontal_gap_mm' => 2.0,
        'vertical_gap_mm' => 2.0,
    ];

    public const LABEL_PRESETS = [
        ['key' => '38x25', 'label' => '38 × 25 mm (2-Up Thermal)', 'width_mm' => 38.0, 'height_mm' => 25.0, 'labels_per_row' => 2],
        ['key' => '50x25', 'label' => '50 × 25 mm (Standard Retail)', 'width_mm' => 50.0, 'height_mm' => 25.0, 'labels_per_row' => 2],
        ['key' => '50x30', 'label' => '50 × 30 mm (Product Label)', 'width_mm' => 50.0, 'height_mm' => 30.0, 'labels_per_row' => 2],
        ['key' => '60x40', 'label' => '60 × 40 mm (Supermarket)', 'width_mm' => 60.0, 'height_mm' => 40.0, 'labels_per_row' => 1],
        ['key' => '75x50', 'label' => '75 × 50 mm (Warehouse / Box)', 'width_mm' => 75.0, 'height_mm' => 50.0, 'labels_per_row' => 1],
    ];

    private static bool $schemaChecked = false;
    private static ?bool $purchaseItemBarcodeColExists = null;

    /**
     * Authoritative Dynamic Field Library derived strictly from actual MYSLIP.IN database tables.
     */
    public static function getDynamicFieldLibrary(): array
    {
        return [
            'Barcode Information' => [
                ['key' => 'BARCODE',        'label' => 'Barcode Value',   'sample' => 'MSP1000'],
                ['key' => 'BARCODE_NUMBER', 'label' => 'Barcode Number',  'sample' => 'MSP1000'],
            ],
            'Item Information' => [
                ['key' => 'ITEM_NAME',        'label' => 'Item Name',        'sample' => 'Sample Product'],
                ['key' => 'ITEM_CODE',        'label' => 'Item Code / SKU',  'sample' => 'ITEM001'],
                ['key' => 'HSN_SAC',          'label' => 'HSN / SAC',        'sample' => '84713010'],
                ['key' => 'UNIT',             'label' => 'Unit',             'sample' => 'PCS'],
                ['key' => 'ITEM_GROUP',       'label' => 'Item Group',       'sample' => 'General'],
                ['key' => 'ITEM_DESCRIPTION', 'label' => 'Item Description', 'sample' => 'Premium quality retail item'],
            ],
            'Pricing Information' => [
                ['key' => 'PURCHASE_PRICE', 'label' => 'Purchase Price', 'sample' => '₹100.00'],
                ['key' => 'SALE_PRICE',     'label' => 'Sale Price',     'sample' => '₹150.00'],
                ['key' => 'MRP',            'label' => 'MRP',            'sample' => '₹160.00'],
                ['key' => 'GST_PERCENTAGE', 'label' => 'GST %',          'sample' => '18%'],
            ],
            'Company Information' => [
                ['key' => 'COMPANY_NAME',    'label' => 'Company Name',    'sample' => 'MY COMPANY NAME'],
                ['key' => 'COMPANY_ADDRESS', 'label' => 'Company Address', 'sample' => 'MG Road, Mumbai'],
                ['key' => 'COMPANY_PHONE',   'label' => 'Company Phone',   'sample' => '9876543210'],
                ['key' => 'COMPANY_GSTIN',   'label' => 'Company GSTIN',   'sample' => '27AAAAA0000A1Z5'],
                ['key' => 'COMPANY_LOGO',    'label' => 'Company Logo',    'sample' => '', 'is_image' => true],
            ],
        ];
    }

    public static function getAllowedFieldKeys(): array
    {
        $keys = [];
        foreach (self::getDynamicFieldLibrary() as $fields) {
            foreach ($fields as $f) {
                $keys[] = $f['key'];
            }
        }
        return $keys;
    }

    /**
     * Idempotently ensure barcode tables and RBAC permissions exist (Cloud & Offline safe).
     * Never runs DDL inside an active transaction.
     */
    public static function ensureSchemaAndPermissions(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        try {
            $db = Database::getInstance();
            if ($db->getConnection()->inTransaction()) {
                return;
            }

            GlobalSettingsService::ensureTable();

            $db->execute(
                "CREATE TABLE IF NOT EXISTS `barcode_sequences` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `next_number` BIGINT UNSIGNED NOT NULL DEFAULT 1000,
                    `last_generated` VARCHAR(100) NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY `uk_barcode_seq_company` (`company_id`),
                    CONSTRAINT `fk_barcode_seq_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $db->execute(
                "CREATE TABLE IF NOT EXISTS `barcode_printer_configs` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `name` VARCHAR(100) NOT NULL DEFAULT 'Default Barcode Printer',
                    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                    `enabled` TINYINT(1) NOT NULL DEFAULT 1,
                    `printer_name` VARCHAR(180) NOT NULL DEFAULT '',
                    `printing_style` VARCHAR(30) NOT NULL DEFAULT 'browser',
                    `paper_type` VARCHAR(30) NOT NULL DEFAULT 'continuous_roll',
                    `labels_per_row` TINYINT UNSIGNED NOT NULL DEFAULT 2,
                    `rows_per_page` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
                    `top_margin_mm` DECIMAL(8,3) NOT NULL DEFAULT 0.000,
                    `left_margin_mm` DECIMAL(8,3) NOT NULL DEFAULT 0.000,
                    `label_width_mm` DECIMAL(8,3) NOT NULL DEFAULT 38.000,
                    `label_height_mm` DECIMAL(8,3) NOT NULL DEFAULT 25.000,
                    `horizontal_gap_mm` DECIMAL(8,3) NOT NULL DEFAULT 2.000,
                    `vertical_gap_mm` DECIMAL(8,3) NOT NULL DEFAULT 2.000,
                    `created_by` INT UNSIGNED NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    KEY `idx_bpc_comp_active` (`company_id`, `is_active`),
                    CONSTRAINT `fk_bpc_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $db->execute(
                "CREATE TABLE IF NOT EXISTS `barcode_templates` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `name` VARCHAR(120) NOT NULL,
                    `is_default` TINYINT(1) NOT NULL DEFAULT 0,
                    `label_width_mm` DECIMAL(8,3) NOT NULL DEFAULT 50.000,
                    `label_height_mm` DECIMAL(8,3) NOT NULL DEFAULT 25.000,
                    `schema_version` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                    `template_json` LONGTEXT NOT NULL,
                    `created_by` INT UNSIGNED NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    KEY `idx_bt_comp_default` (`company_id`, `is_default`),
                    CONSTRAINT `fk_bt_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $db->execute(
                "CREATE TABLE IF NOT EXISTS `item_barcodes` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `item_id` INT UNSIGNED NOT NULL,
                    `barcode` VARCHAR(100) NOT NULL,
                    `purchase_id` INT UNSIGNED NULL DEFAULT NULL,
                    `purchase_item_id` INT UNSIGNED NULL DEFAULT NULL,
                    `purchase_rate` DECIMAL(15,2) NULL DEFAULT NULL,
                    `selling_rate` DECIMAL(15,2) NULL DEFAULT NULL,
                    `mrp` DECIMAL(15,2) NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY `idx_ib_comp_barcode` (`company_id`, `barcode`),
                    KEY `idx_ib_comp_item` (`company_id`, `item_id`),
                    KEY `idx_ib_purchase` (`purchase_id`),
                    CONSTRAINT `fk_ib_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
                    CONSTRAINT `fk_ib_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            // Idempotently add `barcode` column on `purchase_items` for per-row purchase barcodes
            $piCol = $db->fetchAll("SHOW COLUMNS FROM `purchase_items` LIKE 'barcode'");
            if (empty($piCol)) {
                $db->execute("ALTER TABLE `purchase_items` ADD COLUMN `barcode` VARCHAR(100) NULL DEFAULT NULL AFTER `item_name`");
                try {
                    $db->execute("CREATE INDEX `idx_pi_company_barcode` ON `purchase_items` (`company_id`, `barcode`)");
                } catch (\Throwable $idxErr) {
                    // Index may already exist
                }
            }
            self::$purchaseItemBarcodeColExists = true;

            // Seed barcode permissions idempotently
            $perms = [
                ['barcode.view_config',   'view_config',   'View Barcode Configuration',   'View barcode numbering, prefix, and printer configuration', 0, 810],
                ['barcode.manage_config', 'manage_config', 'Manage Barcode Configuration', 'Modify barcode sequence, prefix, duplicate policy, and printer setup', 1, 811],
                ['barcode.generate',      'generate',      'Generate Barcode',             'Generate and assign new barcodes to items', 0, 812],
                ['barcode.edit',          'edit',          'Edit Item Barcode',            'Edit or reassign existing item barcode values', 1, 813],
                ['barcode.print',         'print',         'Print Barcode Labels',         'Print barcode stickers from Purchase, Opening Stock, and Item Master', 0, 814],
                ['barcode.design',        'design',        'Use Barcode Label Designer',   'Create, edit, duplicate, and manage custom barcode label templates', 0, 815],
            ];
            $hasPermTable = !empty($db->fetchAll("SHOW TABLES LIKE 'permissions'"));
            if ($hasPermTable) {
                $existingCount = (int)$db->fetchValue("SELECT COUNT(*) FROM `permissions` WHERE `module` = 'barcode'");
                foreach ($perms as $p) {
                    $db->execute(
                        "INSERT IGNORE INTO `permissions` (`perm_key`, `module`, `module_label`, `action`, `display_name`, `description`, `is_sensitive`, `sort_order`)
                         VALUES (:pkey, 'barcode', 'Barcode & Labels', :act, :dname, :descr, :sens, :ord)",
                        ['pkey' => $p[0], 'act' => $p[1], 'dname' => $p[2], 'descr' => $p[3], 'sens' => $p[4], 'ord' => $p[5]]
                    );
                }
                $db->execute(
                    "INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
                     SELECT r.id, p.id FROM `roles` r
                     JOIN `permissions` p ON p.module = 'barcode'
                     WHERE r.slug = 'company_admin' OR r.is_protected = 1"
                );
                $afterCount = (int)$db->fetchValue("SELECT COUNT(*) FROM `permissions` WHERE `module` = 'barcode'");
                if ($afterCount > $existingCount) {
                    $db->execute("UPDATE `company_users` SET `permission_version` = `permission_version` + 1");
                    PermissionService::clearCache();
                } elseif (
                    !empty($_SESSION['_rbac_cache']['context']['is_company_admin']) &&
                    empty($_SESSION['_rbac_cache']['context']['permissions']['barcode.print'])
                ) {
                    PermissionService::clearCache();
                }
            }

            self::$schemaChecked = true;
        } catch (\Throwable $e) {
            error_log('BarcodeService::ensureSchemaAndPermissions warning: ' . $e->getMessage());
        }
    }

    /**
     * Load company-scoped Barcode Numbering & Policy configuration.
     */
    public static function getConfig(int $companyId): array
    {
        self::ensureSchemaAndPermissions();
        $cfg = self::DEFAULT_CONFIG;
        if ($companyId <= 0) {
            return $cfg;
        }

        try {
            $db = Database::getInstance();
            $row = $db->fetchOne(
                "SELECT `setting_value` FROM `company_settings` WHERE `company_id` = :cid AND `setting_key` = :skey LIMIT 1",
                ['cid' => $companyId, 'skey' => self::KEY_BARCODE_CONFIG]
            );
            if ($row && !empty($row['setting_value'])) {
                $decoded = json_decode((string)$row['setting_value'], true);
                if (is_array($decoded)) {
                    $cfg['allow_duplicate'] = !empty($decoded['allow_duplicate']);
                    $start = (int)($decoded['starting_number'] ?? 1000);
                    $cfg['starting_number'] = $start >= 1 ? $start : 1000;
                    $cfg['use_prefix'] = !empty($decoded['use_prefix']);
                    $cfg['prefix'] = trim((string)($decoded['prefix'] ?? ''));
                    $cfg['symbology'] = BarcodeEncoder::normalizeFormat((string)($decoded['symbology'] ?? 'CODE128'));
                }
            }

            $seqRow = $db->fetchOne(
                "SELECT `next_number`, `last_generated` FROM `barcode_sequences` WHERE `company_id` = :cid LIMIT 1",
                ['cid' => $companyId]
            );
            $cfg['sequence_initialized'] = ($seqRow !== false && $seqRow !== null);
            $cfg['next_number'] = $cfg['sequence_initialized'] ? (int)$seqRow['next_number'] : $cfg['starting_number'];
            $cfg['last_generated'] = $cfg['sequence_initialized'] ? ($seqRow['last_generated'] ?? null) : null;
        } catch (\Throwable $e) {
            error_log('BarcodeService::getConfig warning: ' . $e->getMessage());
        }

        return $cfg;
    }

    /**
     * Format a barcode string from numeric sequence + prefix policy.
     */
    public static function formatSequenceBarcode(int $number, bool $usePrefix, string $prefix): string
    {
        $cleanPrefix = $usePrefix ? trim($prefix) : '';
        return $cleanPrefix . (string)$number;
    }

    /**
     * Check whether a candidate barcode is already used in `items` or `item_barcodes` for this company.
     */
    public static function isSequenceBarcodeTaken(Database $db, int $companyId, string $candidate, ?int $excludePurchaseId = null, ?int $excludeOpeningEntryId = null): bool
    {
        $bc = trim($candidate);
        if ($companyId <= 0 || $bc === '') {
            return false;
        }
        $inItems = $db->fetchOne(
            "SELECT `id` FROM `items` WHERE `company_id` = :cid AND `is_deleted` = 0 AND LOWER(TRIM(`barcode`)) = LOWER(:bc) LIMIT 1",
            ['cid' => $companyId, 'bc' => $bc]
        );
        if ($inItems) {
            return true;
        }
        try {
            $sql = "SELECT `id` FROM `item_barcodes` WHERE `company_id` = :cid AND LOWER(TRIM(`barcode`)) = LOWER(:bc)";
            $params = ['cid' => $companyId, 'bc' => $bc];
            if ($excludePurchaseId !== null && $excludePurchaseId > 0) {
                $sql .= " AND (`purchase_id` IS NULL OR `purchase_id` != :ex_pid)";
                $params['ex_pid'] = $excludePurchaseId;
            }
            if ($excludeOpeningEntryId !== null && $excludeOpeningEntryId > 0) {
                $sql .= " AND (`opening_stock_entry_id` IS NULL OR `opening_stock_entry_id` != :ex_oid)";
                $params['ex_oid'] = $excludeOpeningEntryId;
            }
            $sql .= " LIMIT 1";
            $inBatches = $db->fetchOne($sql, $params);
            if ($inBatches) {
                return true;
            }
        } catch (\Throwable $e) {
            // item_barcodes table may not exist yet
        }
        return false;
    }

    /**
     * Preview the next generated barcode without incrementing the sequence.
     * Uses the exact same unused-sequence resolution logic as generateNextBarcode()
     * so on-screen preview barcodes always match saved barcodes.
     */
    public static function previewNextBarcode(int $companyId, ?array $overrides = null): array
    {
        $cfg = self::getConfig($companyId);
        if (is_array($overrides)) {
            $cfg = array_merge($cfg, $overrides);
        }
        $num = !empty($cfg['sequence_initialized']) && empty($overrides['reset_sequence'])
            ? (int)$cfg['next_number']
            : max(1, (int)$cfg['starting_number']);
        $usePrefix = !empty($cfg['use_prefix']);
        $prefix = trim((string)($cfg['prefix'] ?? ''));
        $symbology = BarcodeEncoder::normalizeFormat((string)($cfg['symbology'] ?? 'CODE128'));

        $barcode = self::formatSequenceBarcode($num, $usePrefix, $prefix);
        $validation = BarcodeEncoder::validate($barcode, $symbology);

        // When previewing live sequence (not a draft override), skip already-used barcodes to match generateNextBarcode()
        if ($validation['valid'] && $overrides === null && $companyId > 0) {
            $db = Database::getInstance();
            $attempts = 0;
            while ($attempts < 5000) {
                $raw = self::formatSequenceBarcode($num, $usePrefix, $prefix);
                $chk = BarcodeEncoder::validate($raw, $symbology);
                if (!$chk['valid']) {
                    $validation = $chk;
                    $barcode = $raw;
                    break;
                }
                if (!self::isSequenceBarcodeTaken($db, $companyId, $chk['normalized'])) {
                    $barcode = $chk['normalized'];
                    $validation = $chk;
                    break;
                }
                $num++;
                $attempts++;
            }
        }

        return [
            'barcode' => $validation['valid'] ? $validation['normalized'] : $barcode,
            'next_number' => $num,
            'number' => $num,
            'symbology' => $symbology,
            'valid' => $validation['valid'],
            'error' => $validation['error'],
        ];
    }

    /**
     * Save Barcode Configuration safely.
     * - Editing `starting_number` NEVER silently resets an existing running sequence.
     * - Sequence resets ONLY when `$resetSequence === true` is explicitly requested by the user.
     */
    public static function saveConfig(int $companyId, array $input, bool $resetSequence = false): array
    {
        if ($companyId <= 0) {
            throw new \RuntimeException('Active company is required.');
        }

        self::ensureSchemaAndPermissions();
        $allowDuplicate = !empty($input['allow_duplicate']);
        $rawStart = $input['starting_number'] ?? 1000;
        if (!is_numeric($rawStart) || (int)$rawStart != (float)$rawStart || (int)$rawStart < 1) {
            throw new \InvalidArgumentException('Barcode Starting Number must be a positive whole number (e.g. 1000, 10000).');
        }
        $startingNumber = (int)$rawStart;
        if ($startingNumber > 999999999999) {
            throw new \InvalidArgumentException('Barcode Starting Number is too large.');
        }

        $usePrefix = !empty($input['use_prefix']);
        $prefix = trim((string)($input['prefix'] ?? ''));
        if ($usePrefix) {
            if (mb_strlen($prefix) > 20) {
                throw new \InvalidArgumentException('Barcode Prefix cannot exceed 20 characters.');
            }
            if ($prefix !== '' && !preg_match('/^[A-Za-z0-9\-_.\/]+$/', $prefix)) {
                throw new \InvalidArgumentException('Barcode Prefix may only contain letters, numbers, and - _ . / characters.');
            }
        }

        $symbology = BarcodeEncoder::normalizeFormat((string)($input['symbology'] ?? 'CODE128'));

        // Validate that configured format can encode the preview barcode (prevents invalid combinations like letters in EAN-13)
        $sampleBarcode = self::formatSequenceBarcode($startingNumber, $usePrefix, $prefix);
        $sampleCheck = BarcodeEncoder::validate($sampleBarcode, $symbology);
        if (!$sampleCheck['valid']) {
            throw new \InvalidArgumentException("Configuration incompatible with {$symbology}: " . $sampleCheck['error']);
        }

        $stored = [
            'allow_duplicate' => $allowDuplicate,
            'starting_number' => $startingNumber,
            'use_prefix' => $usePrefix,
            'prefix' => $prefix,
            'symbology' => $symbology,
        ];

        $db = Database::getInstance();
        $persistFn = function (Database $db) use ($companyId, $stored, $startingNumber, $resetSequence) {
            $db->execute(
                "INSERT INTO `company_settings` (`company_id`, `setting_key`, `setting_value`, `created_at`, `updated_at`)
                 VALUES (:cid, :skey, :sval, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = NOW()",
                [
                    'cid' => $companyId,
                    'skey' => self::KEY_BARCODE_CONFIG,
                    'sval' => json_encode($stored, JSON_UNESCAPED_UNICODE),
                ]
            );

            $seqRow = $db->fetchOne(
                "SELECT `id`, `next_number` FROM `barcode_sequences` WHERE `company_id` = :cid FOR UPDATE",
                ['cid' => $companyId]
            );
            if (!$seqRow) {
                $db->execute(
                    "INSERT INTO `barcode_sequences` (`company_id`, `next_number`, `created_at`, `updated_at`)
                     VALUES (:cid, :nnum, NOW(), NOW())",
                    ['cid' => $companyId, 'nnum' => $startingNumber]
                );
            } elseif ($resetSequence) {
                $db->execute(
                    "UPDATE `barcode_sequences` SET `next_number` = :nnum, `updated_at` = NOW() WHERE `company_id` = :cid",
                    ['nnum' => $startingNumber, 'cid' => $companyId]
                );
            }
        };

        if ($db->getConnection()->inTransaction()) {
            $persistFn($db);
        } else {
            $db->transaction($persistFn);
        }

        return self::getConfig($companyId);
    }

    /**
     * Validate a manually entered or assigned barcode against company duplicate policy & symbology.
     */
    public static function validateBarcodeForItem(int $companyId, string $barcode, ?int $excludeItemId = null): array
    {
        $val = trim($barcode);
        if ($val === '') {
            return ['valid' => true, 'normalized' => '', 'error' => null];
        }

        $cfg = self::getConfig($companyId);
        if (empty($cfg['allow_duplicate'])) {
            $db = Database::getInstance();
            $sql = "SELECT `id`, `name` FROM `items`
                    WHERE `company_id` = :cid AND `is_deleted` = 0 AND LOWER(TRIM(`barcode`)) = LOWER(:bc)";
            $params = ['cid' => $companyId, 'bc' => $val];
            if ($excludeItemId !== null && $excludeItemId > 0) {
                $sql .= " AND `id` != :exid";
                $params['exid'] = $excludeItemId;
            }
            $sql .= " LIMIT 1";
            $dup = $db->fetchOne($sql, $params);
            if ($dup) {
                return [
                    'valid' => false,
                    'normalized' => $val,
                    'error' => "Duplicate barcode \"{$val}\" is already assigned to item \"{$dup['name']}\". Enable 'Allow Duplicate Barcodes' in Barcode Configuration if duplicates are intended.",
                ];
            }
        }

        return ['valid' => true, 'normalized' => $val, 'error' => null];
    }

    /**
     * Atomically generate the next unique barcode for `$companyId` (concurrency-safe via FOR UPDATE).
     */
    public static function generateNextBarcode(int $companyId): array
    {
        if ($companyId <= 0) {
            throw new \RuntimeException('Active company is required to generate a barcode.');
        }

        self::ensureSchemaAndPermissions();
        $cfg = self::getConfig($companyId);
        $db = Database::getInstance();

        $runTx = function (Database $db) use ($companyId, $cfg): array {
            $seqRow = $db->fetchOne(
                "SELECT `id`, `next_number` FROM `barcode_sequences` WHERE `company_id` = :cid FOR UPDATE",
                ['cid' => $companyId]
            );
            if (!$seqRow) {
                $startNum = max(1, (int)$cfg['starting_number']);
                $db->execute(
                    "INSERT INTO `barcode_sequences` (`company_id`, `next_number`, `created_at`, `updated_at`)
                     VALUES (:cid, :nnum, NOW(), NOW())",
                    ['cid' => $companyId, 'nnum' => $startNum]
                );
                $currentNum = $startNum;
            } else {
                $currentNum = max(1, (int)$seqRow['next_number']);
            }

            $usePrefix = !empty($cfg['use_prefix']);
            $prefix = (string)($cfg['prefix'] ?? '');
            $symbology = BarcodeEncoder::normalizeFormat((string)($cfg['symbology'] ?? 'CODE128'));
            $allowDuplicate = !empty($cfg['allow_duplicate']);

            // Skip any existing item or purchase-row barcodes automatically so auto-generated sequences never collide
            $attempts = 0;
            $candidate = '';
            while ($attempts < 5000) {
                $raw = self::formatSequenceBarcode($currentNum, $usePrefix, $prefix);
                $check = BarcodeEncoder::validate($raw, $symbology);
                if (!$check['valid']) {
                    throw new \InvalidArgumentException("Cannot generate barcode with {$symbology}: " . $check['error']);
                }
                $candidate = $check['normalized'];

                if (!self::isSequenceBarcodeTaken($db, $companyId, $candidate)) {
                    break;
                }
                $currentNum++;
                $attempts++;
            }

            if ($candidate === '') {
                throw new \RuntimeException('Unable to allocate a unique barcode number.');
            }

            $nextNum = $currentNum + 1;
            $db->execute(
                "UPDATE `barcode_sequences` SET `next_number` = :nnum, `last_generated` = :last_bc, `updated_at` = NOW()
                 WHERE `company_id` = :cid",
                ['nnum' => $nextNum, 'last_bc' => $candidate, 'cid' => $companyId]
            );

            return [
                'barcode' => $candidate,
                'sequence_used' => $currentNum,
                'next_number' => $nextNum,
                'symbology' => $symbology,
            ];
        };

        return $db->getConnection()->inTransaction() ? $runTx($db) : $db->transaction($runTx);
    }

    /**
     * Atomically claim a previewed per-row Purchase barcode if it is still available (so printed labels
     * match the saved bill 100%), or allocate the next free sequential barcode if already taken concurrently.
     */
    public static function claimOrGenerateRowBarcode(
        int $companyId,
        ?string $preferredBarcode = null,
        ?int $excludePurchaseId = null,
        ?int $excludeOpeningEntryId = null
    ): array {
        if ($companyId <= 0) {
            throw new \RuntimeException('Active company is required to generate a barcode.');
        }

        self::ensureSchemaAndPermissions();
        $preferred = trim((string)($preferredBarcode ?? ''));
        if ($preferred === '') {
            return self::generateNextBarcode($companyId);
        }

        $cfg = self::getConfig($companyId);
        $usePrefix = !empty($cfg['use_prefix']);
        $prefix = $usePrefix ? trim((string)($cfg['prefix'] ?? '')) : '';
        $symbology = BarcodeEncoder::normalizeFormat((string)($cfg['symbology'] ?? 'CODE128'));

        $check = BarcodeEncoder::validate($preferred, $symbology);
        if (!$check['valid']) {
            return self::generateNextBarcode($companyId);
        }
        $normalized = $check['normalized'];

        $db = Database::getInstance();
        $runTx = function (Database $db) use ($companyId, $cfg, $prefix, $symbology, $normalized, $excludePurchaseId, $excludeOpeningEntryId): array {
            $seqRow = $db->fetchOne(
                "SELECT `id`, `next_number` FROM `barcode_sequences` WHERE `company_id` = :cid FOR UPDATE",
                ['cid' => $companyId]
            );
            $currentNext = $seqRow ? max(1, (int)$seqRow['next_number']) : max(1, (int)$cfg['starting_number']);

            // If another user/bill already claimed this barcode, allocate a fresh unused sequential barcode
            if (self::isSequenceBarcodeTaken($db, $companyId, $normalized, $excludePurchaseId, $excludeOpeningEntryId)) {
                return self::generateNextBarcode($companyId);
            }

            // Parse numeric suffix when it matches configured prefix so barcode_sequences advances past it
            $parsedNum = null;
            if ($prefix === '') {
                if (ctype_digit($normalized)) {
                    $parsedNum = (int)$normalized;
                }
            } elseif (stripos($normalized, $prefix) === 0) {
                $tail = substr($normalized, strlen($prefix));
                if ($tail !== '' && ctype_digit($tail)) {
                    $parsedNum = (int)$tail;
                }
            }

            $newNext = $parsedNum !== null ? max($currentNext, $parsedNum + 1) : $currentNext;
            if (!$seqRow) {
                $db->execute(
                    "INSERT INTO `barcode_sequences` (`company_id`, `next_number`, `last_generated`, `created_at`, `updated_at`)
                     VALUES (:cid, :nnum, :last_bc, NOW(), NOW())",
                    ['cid' => $companyId, 'nnum' => $newNext, 'last_bc' => $normalized]
                );
            } else {
                $db->execute(
                    "UPDATE `barcode_sequences` SET `next_number` = :nnum, `last_generated` = :last_bc, `updated_at` = NOW()
                     WHERE `company_id` = :cid",
                    ['nnum' => $newNext, 'last_bc' => $normalized, 'cid' => $companyId]
                );
            }

            return [
                'barcode' => $normalized,
                'sequence_used' => $parsedNum ?? $currentNext,
                'next_number' => $newNext,
                'symbology' => $symbology,
            ];
        };

        return $db->getConnection()->inTransaction() ? $runTx($db) : $db->transaction($runTx);
    }

    /**
     * Safely assign (or reuse existing) barcode for a persisted item inside an atomic transaction.
     * - If item already has a barcode and `$forceOverwrite` is false, reuses it without consuming sequence.
     * - Never touches unrelated item fields.
     */
    public static function ensureOrAssignItemBarcode(
        int $companyId,
        int $itemId,
        int $userId,
        ?string $customBarcode = null,
        bool $forceOverwrite = false
    ): array {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $runTx = function (Database $db) use ($companyId, $itemId, $userId, $customBarcode, $forceOverwrite): array {
            $item = $db->fetchOne(
                "SELECT `id`, `name`, `barcode` FROM `items` WHERE `id` = :id AND `company_id` = :cid AND `is_deleted` = 0 FOR UPDATE",
                ['id' => $itemId, 'cid' => $companyId]
            );
            if (!$item) {
                throw new \RuntimeException('Item not found or access denied.');
            }

            $existing = trim((string)($item['barcode'] ?? ''));
            if ($existing !== '' && !$forceOverwrite && $customBarcode === null) {
                return [
                    'item_id' => $itemId,
                    'item_name' => $item['name'],
                    'barcode' => $existing,
                    'generated' => false,
                ];
            }

            if ($customBarcode !== null && trim($customBarcode) !== '') {
                $check = self::validateBarcodeForItem($companyId, $customBarcode, $itemId);
                if (!$check['valid']) {
                    throw new \InvalidArgumentException($check['error']);
                }
                $newBarcode = $check['normalized'];
                $generated = false;
            } else {
                $gen = self::generateNextBarcode($companyId);
                $newBarcode = $gen['barcode'];
                $generated = true;
            }

            $db->execute(
                "UPDATE `items` SET `barcode` = :bc, `updated_at` = NOW() WHERE `id` = :id AND `company_id` = :cid",
                ['bc' => $newBarcode, 'id' => $itemId, 'cid' => $companyId]
            );

            AuditLog::log($generated ? 'Item Barcode Generated' : 'Item Barcode Updated', 'Barcode', $itemId, [
                'item_name' => $item['name'],
                'old_barcode' => $existing,
                'new_barcode' => $newBarcode,
                'user_id' => $userId,
            ]);

            return [
                'item_id' => $itemId,
                'item_name' => $item['name'],
                'barcode' => $newBarcode,
                'generated' => $generated,
            ];
        };

        return $db->getConnection()->inTransaction() ? $runTx($db) : $db->transaction($runTx);
    }

    /* =========================================================================
     * PRINTER CONFIGURATION MANAGEMENT (Company-Scoped, Multi-Profile)
     * ========================================================================= */

    public static function getPrinterConfigs(int $companyId): array
    {
        self::ensureSchemaAndPermissions();
        if ($companyId <= 0) {
            return [];
        }
        $db = Database::getInstance();
        return $db->fetchAll(
            "SELECT * FROM `barcode_printer_configs` WHERE `company_id` = :cid ORDER BY `is_active` DESC, `id` ASC",
            ['cid' => $companyId]
        );
    }

    public static function getActivePrinterConfig(int $companyId): array
    {
        $configs = self::getPrinterConfigs($companyId);
        if (!empty($configs)) {
            $row = $configs[0];
            return self::normalizePrinterConfigRow($row);
        }
        return array_merge(['id' => 0, 'company_id' => $companyId, 'is_active' => true], self::DEFAULT_PRINTER_CONFIG);
    }

    private static function normalizePrinterConfigRow(array $row): array
    {
        return [
            'id' => (int)($row['id'] ?? 0),
            'company_id' => (int)($row['company_id'] ?? 0),
            'name' => (string)($row['name'] ?? 'Default Barcode Printer'),
            'is_active' => !empty($row['is_active']),
            'enabled' => !empty($row['enabled']),
            'printer_name' => (string)($row['printer_name'] ?? ''),
            'printing_style' => in_array($row['printing_style'] ?? 'browser', ['windows', 'browser', 'pdf'], true) ? $row['printing_style'] : 'browser',
            'paper_type' => in_array($row['paper_type'] ?? 'continuous_roll', ['continuous_roll', 'sheet_labels', 'custom'], true) ? $row['paper_type'] : 'continuous_roll',
            'labels_per_row' => max(1, min(12, (int)($row['labels_per_row'] ?? 2))),
            'rows_per_page' => max(1, min(50, (int)($row['rows_per_page'] ?? 1))),
            'top_margin_mm' => round(max(0.0, (float)($row['top_margin_mm'] ?? 0.0)), 3),
            'left_margin_mm' => round(max(0.0, (float)($row['left_margin_mm'] ?? 0.0)), 3),
            'label_width_mm' => round(max(10.0, min(300.0, (float)($row['label_width_mm'] ?? 38.0))), 3),
            'label_height_mm' => round(max(10.0, min(300.0, (float)($row['label_height_mm'] ?? 25.0))), 3),
            'horizontal_gap_mm' => round(max(0.0, min(50.0, (float)($row['horizontal_gap_mm'] ?? 2.0))), 3),
            'vertical_gap_mm' => round(max(0.0, min(50.0, (float)($row['vertical_gap_mm'] ?? 2.0))), 3),
        ];
    }

    public static function savePrinterConfig(int $companyId, int $userId, array $input): array
    {
        self::ensureSchemaAndPermissions();
        if ($companyId <= 0) {
            throw new \RuntimeException('Active company is required.');
        }

        $id = (int)($input['id'] ?? 0);
        $name = trim((string)($input['name'] ?? 'Default Barcode Printer'));
        if ($name === '') $name = 'Default Barcode Printer';
        $name = mb_substr($name, 0, 100);

        $enabled = !empty($input['enabled']) ? 1 : 0;
        $printerName = mb_substr(trim((string)($input['printer_name'] ?? '')), 0, 180);
        $style = strtolower(trim((string)($input['printing_style'] ?? 'browser')));
        if (!in_array($style, ['windows', 'browser', 'pdf'], true)) $style = 'browser';

        $paperType = strtolower(trim((string)($input['paper_type'] ?? 'continuous_roll')));
        if (!in_array($paperType, ['continuous_roll', 'sheet_labels', 'custom'], true)) $paperType = 'continuous_roll';

        $labelsPerRow = max(1, min(12, (int)($input['labels_per_row'] ?? 2)));
        $rowsPerPage = max(1, min(50, (int)($input['rows_per_page'] ?? 1)));
        $topMargin = round(max(0.0, min(100.0, (float)($input['top_margin_mm'] ?? 0.0))), 3);
        $leftMargin = round(max(0.0, min(100.0, (float)($input['left_margin_mm'] ?? 0.0))), 3);
        $labelWidth = round((float)($input['label_width_mm'] ?? 38.0), 3);
        $labelHeight = round((float)($input['label_height_mm'] ?? 25.0), 3);
        $hGap = round(max(0.0, min(50.0, (float)($input['horizontal_gap_mm'] ?? 2.0))), 3);
        $vGap = round(max(0.0, min(50.0, (float)($input['vertical_gap_mm'] ?? 2.0))), 3);

        if ($labelWidth < 10.0 || $labelWidth > 300.0) {
            throw new \InvalidArgumentException('Label Width must be between 10 mm and 300 mm.');
        }
        if ($labelHeight < 10.0 || $labelHeight > 300.0) {
            throw new \InvalidArgumentException('Label Height must be between 10 mm and 300 mm.');
        }

        $db = Database::getInstance();
        $savedId = $db->transaction(function (Database $db) use (
            $companyId, $userId, $id, $name, $enabled, $printerName, $style, $paperType,
            $labelsPerRow, $rowsPerPage, $topMargin, $leftMargin, $labelWidth, $labelHeight, $hGap, $vGap
        ) {
            $db->execute("UPDATE `barcode_printer_configs` SET `is_active` = 0 WHERE `company_id` = :cid", ['cid' => $companyId]);

            if ($id > 0) {
                $existing = $db->fetchOne(
                    "SELECT `id` FROM `barcode_printer_configs` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
                    ['id' => $id, 'cid' => $companyId]
                );
                if ($existing) {
                    $db->execute(
                        "UPDATE `barcode_printer_configs`
                         SET `name` = :name, `is_active` = 1, `enabled` = :en, `printer_name` = :pname,
                             `printing_style` = :style, `paper_type` = :ptype, `labels_per_row` = :lpr,
                             `rows_per_page` = :rpp, `top_margin_mm` = :tm, `left_margin_mm` = :lm,
                             `label_width_mm` = :lw, `label_height_mm` = :lh,
                             `horizontal_gap_mm` = :hg, `vertical_gap_mm` = :vg, `updated_at` = NOW()
                         WHERE `id` = :id AND `company_id` = :cid",
                        [
                            'name' => $name, 'en' => $enabled, 'pname' => $printerName, 'style' => $style,
                            'ptype' => $paperType, 'lpr' => $labelsPerRow, 'rpp' => $rowsPerPage,
                            'tm' => $topMargin, 'lm' => $leftMargin, 'lw' => $labelWidth, 'lh' => $labelHeight,
                            'hg' => $hGap, 'vg' => $vGap, 'id' => $id, 'cid' => $companyId,
                        ]
                    );
                    return $id;
                }
            }

            $db->execute(
                "INSERT INTO `barcode_printer_configs`
                 (`company_id`, `name`, `is_active`, `enabled`, `printer_name`, `printing_style`, `paper_type`,
                  `labels_per_row`, `rows_per_page`, `top_margin_mm`, `left_margin_mm`,
                  `label_width_mm`, `label_height_mm`, `horizontal_gap_mm`, `vertical_gap_mm`, `created_by`, `created_at`, `updated_at`)
                 VALUES
                 (:cid, :name, 1, :en, :pname, :style, :ptype, :lpr, :rpp, :tm, :lm, :lw, :lh, :hg, :vg, :uid, NOW(), NOW())",
                [
                    'cid' => $companyId, 'name' => $name, 'en' => $enabled, 'pname' => $printerName,
                    'style' => $style, 'ptype' => $paperType, 'lpr' => $labelsPerRow, 'rpp' => $rowsPerPage,
                    'tm' => $topMargin, 'lm' => $leftMargin, 'lw' => $labelWidth, 'lh' => $labelHeight,
                    'hg' => $hGap, 'vg' => $vGap, 'uid' => $userId > 0 ? $userId : null,
                ]
            );
            return (int)$db->lastInsertId();
        });

        return self::getActivePrinterConfig($companyId);
    }

    public static function resetPrinterConfig(int $companyId, int $userId): array
    {
        $active = self::getActivePrinterConfig($companyId);
        $payload = self::DEFAULT_PRINTER_CONFIG;
        $payload['id'] = $active['id'] ?? 0;
        return self::savePrinterConfig($companyId, $userId, $payload);
    }

    /* =========================================================================
     * VISUAL BARCODE LABEL TEMPLATE MANAGEMENT (Millimetre-Based, Sanitized JSON)
     * ========================================================================= */

    /**
     * Built-in Default Retail Barcode Template (stored strictly in millimetres).
     */
    public static function getBuiltInDefaultTemplate(float $widthMm = 50.0, float $heightMm = 25.0): array
    {
        $w = max(20.0, round($widthMm, 2));
        $h = max(15.0, round($heightMm, 2));
        $padX = 2.0;
        $innerW = round($w - ($padX * 2), 2);
        $halfW = round($innerW / 2, 2);

        return [
            'schema_version' => 1,
            'label_width_mm' => $w,
            'label_height_mm' => $h,
            'background_color' => '#ffffff',
            'border_enabled' => false,
            'border_color' => '#cccccc',
            'grid_size_mm' => 1.0,
            'elements' => [
                [
                    'id' => 'el_company',
                    'type' => 'dynamic_field',
                    'field' => 'COMPANY_NAME',
                    'caption' => '',
                    'text' => '',
                    'top_mm' => 1.0,
                    'left_mm' => $padX,
                    'width_mm' => $innerW,
                    'height_mm' => 3.6,
                    'orientation' => 'horizontal',
                    'align' => 'center',
                    'font_family' => 'Arial',
                    'font_size' => 8,
                    'font_weight' => 'bold',
                    'font_style' => 'normal',
                    'underline' => false,
                    'strikeout' => false,
                    'color' => '#111111',
                    'bg_color' => 'transparent',
                    'max_chars' => 40,
                    'wrap' => false,
                    'draw_box' => false,
                    'border_width' => 0.2,
                    'border_color' => '#000000',
                    'visible' => true,
                    'z_index' => 1,
                ],
                [
                    'id' => 'el_item_name',
                    'type' => 'dynamic_field',
                    'field' => 'ITEM_NAME',
                    'caption' => '',
                    'text' => '',
                    'top_mm' => 4.8,
                    'left_mm' => $padX,
                    'width_mm' => $innerW,
                    'height_mm' => 3.8,
                    'orientation' => 'horizontal',
                    'align' => 'center',
                    'font_family' => 'Arial',
                    'font_size' => 7.5,
                    'font_weight' => 'bold',
                    'font_style' => 'normal',
                    'underline' => false,
                    'strikeout' => false,
                    'color' => '#000000',
                    'bg_color' => 'transparent',
                    'max_chars' => 36,
                    'wrap' => false,
                    'draw_box' => false,
                    'border_width' => 0.2,
                    'border_color' => '#000000',
                    'visible' => true,
                    'z_index' => 2,
                ],
                [
                    'id' => 'el_barcode',
                    'type' => 'barcode',
                    'field' => 'BARCODE',
                    'symbology' => 'CODE128',
                    'caption' => '',
                    'show_text' => true,
                    'caption_font_size' => 7,
                    'top_mm' => 8.8,
                    'left_mm' => $padX,
                    'width_mm' => $innerW,
                    'height_mm' => round(max(8.0, $h - 14.5), 2),
                    'rotation' => 0,
                    'align' => 'center',
                    'color' => '#000000',
                    'bg_color' => 'transparent',
                    'draw_box' => false,
                    'border_width' => 0.2,
                    'border_color' => '#000000',
                    'visible' => true,
                    'z_index' => 3,
                ],
                [
                    'id' => 'el_sale_price',
                    'type' => 'dynamic_field',
                    'field' => 'SALE_PRICE',
                    'caption' => 'Price: ',
                    'text' => '',
                    'top_mm' => round($h - 4.8, 2),
                    'left_mm' => $padX,
                    'width_mm' => $halfW,
                    'height_mm' => 3.8,
                    'orientation' => 'horizontal',
                    'align' => 'left',
                    'font_family' => 'Arial',
                    'font_size' => 8,
                    'font_weight' => 'bold',
                    'font_style' => 'normal',
                    'underline' => false,
                    'strikeout' => false,
                    'color' => '#000000',
                    'bg_color' => 'transparent',
                    'max_chars' => 24,
                    'wrap' => false,
                    'draw_box' => false,
                    'border_width' => 0.2,
                    'border_color' => '#000000',
                    'visible' => true,
                    'z_index' => 4,
                ],
                [
                    'id' => 'el_mrp',
                    'type' => 'dynamic_field',
                    'field' => 'MRP',
                    'caption' => 'MRP: ',
                    'text' => '',
                    'top_mm' => round($h - 4.8, 2),
                    'left_mm' => round($padX + $halfW, 2),
                    'width_mm' => $halfW,
                    'height_mm' => 3.8,
                    'orientation' => 'horizontal',
                    'align' => 'right',
                    'font_family' => 'Arial',
                    'font_size' => 7.5,
                    'font_weight' => 'normal',
                    'font_style' => 'normal',
                    'underline' => false,
                    'strikeout' => false,
                    'color' => '#111111',
                    'bg_color' => 'transparent',
                    'max_chars' => 24,
                    'wrap' => false,
                    'draw_box' => false,
                    'border_width' => 0.2,
                    'border_color' => '#000000',
                    'visible' => true,
                    'z_index' => 5,
                ],
            ],
        ];
    }

    /**
     * Strictly validate and sanitize a Visual Label Template JSON structure.
     * Rejects arbitrary executable code/HTML; enforces safe numeric millimetre coordinates.
     */
    public static function sanitizeTemplatePayload(array $raw): array
    {
        $widthMm = round(max(10.0, min(300.0, (float)($raw['label_width_mm'] ?? 50.0))), 3);
        $heightMm = round(max(10.0, min(300.0, (float)($raw['label_height_mm'] ?? 25.0))), 3);
        $allowedFields = self::getAllowedFieldKeys();
        $allowedFonts = ['Arial', 'Helvetica', 'Segoe UI', 'Verdana', 'Tahoma', 'Trebuchet MS', 'Courier New', 'Georgia', 'Times New Roman'];
        $allowedTypes = ['barcode', 'dynamic_field', 'static_text', 'image'];

        $elements = [];
        $rawEls = is_array($raw['elements'] ?? null) ? $raw['elements'] : [];
        $idx = 1;
        foreach ($rawEls as $el) {
            if (!is_array($el) || count($elements) >= 60) {
                continue;
            }
            $type = strtolower(trim((string)($el['type'] ?? 'static_text')));
            if (!in_array($type, $allowedTypes, true)) {
                continue;
            }

            $field = strtoupper(trim((string)($el['field'] ?? 'ITEM_NAME')));
            if ($type === 'dynamic_field' && !in_array($field, $allowedFields, true)) {
                $field = 'ITEM_NAME';
            }
            if ($type === 'barcode' && !in_array($field, ['BARCODE', 'BARCODE_NUMBER', 'ITEM_CODE'], true)) {
                $field = 'BARCODE';
            }
            if ($type === 'image') {
                $field = 'COMPANY_LOGO';
            }

            $fontFamily = (string)($el['font_family'] ?? 'Arial');
            if (!in_array($fontFamily, $allowedFonts, true)) {
                $fontFamily = 'Arial';
            }

            $align = strtolower((string)($el['align'] ?? 'left'));
            if (!in_array($align, ['left', 'center', 'right'], true)) $align = 'left';

            $orientation = strtolower((string)($el['orientation'] ?? 'horizontal'));
            if (!in_array($orientation, ['horizontal', 'vertical'], true)) $orientation = 'horizontal';

            $rotation = (int)($el['rotation'] ?? 0);
            if (!in_array($rotation, [0, 90, 180, 270], true)) $rotation = 0;

            $elId = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)($el['id'] ?? ('el_' . $idx)));
            if ($elId === '') $elId = 'el_' . $idx;

            $elements[] = [
                'id' => $elId,
                'type' => $type,
                'field' => $field,
                'symbology' => BarcodeEncoder::normalizeFormat((string)($el['symbology'] ?? 'CODE128')),
                'caption' => mb_substr(strip_tags((string)($el['caption'] ?? '')), 0, 60),
                'text' => mb_substr(strip_tags((string)($el['text'] ?? '')), 0, 200),
                'show_text' => array_key_exists('show_text', $el) ? !empty($el['show_text']) : true,
                'caption_font_size' => round(max(4.0, min(36.0, (float)($el['caption_font_size'] ?? 7.0))), 1),
                'top_mm' => round(max(0.0, min($heightMm, (float)($el['top_mm'] ?? 1.0))), 3),
                'left_mm' => round(max(0.0, min($widthMm, (float)($el['left_mm'] ?? 1.0))), 3),
                'width_mm' => round(max(2.0, min($widthMm, (float)($el['width_mm'] ?? 20.0))), 3),
                'height_mm' => round(max(2.0, min($heightMm, (float)($el['height_mm'] ?? 6.0))), 3),
                'orientation' => $orientation,
                'rotation' => $rotation,
                'align' => $align,
                'font_family' => $fontFamily,
                'font_size' => round(max(4.0, min(48.0, (float)($el['font_size'] ?? 8.0))), 1),
                'font_weight' => (($el['font_weight'] ?? 'normal') === 'bold') ? 'bold' : 'normal',
                'font_style' => (($el['font_style'] ?? 'normal') === 'italic') ? 'italic' : 'normal',
                'underline' => !empty($el['underline']),
                'strikeout' => !empty($el['strikeout']),
                'color' => self::sanitizeHexColor((string)($el['color'] ?? '#000000'), '#000000'),
                'bg_color' => self::sanitizeHexColor((string)($el['bg_color'] ?? 'transparent'), 'transparent'),
                'max_chars' => max(0, min(200, (int)($el['max_chars'] ?? 0))),
                'wrap' => !empty($el['wrap']),
                'draw_box' => !empty($el['draw_box']),
                'border_width' => round(max(0.1, min(3.0, (float)($el['border_width'] ?? 0.2))), 2),
                'border_color' => self::sanitizeHexColor((string)($el['border_color'] ?? '#000000'), '#000000'),
                'visible' => array_key_exists('visible', $el) ? !empty($el['visible']) : true,
                'z_index' => max(1, min(999, (int)($el['z_index'] ?? $idx))),
            ];
            $idx++;
        }

        return [
            'schema_version' => 1,
            'label_width_mm' => $widthMm,
            'label_height_mm' => $heightMm,
            'background_color' => self::sanitizeHexColor((string)($raw['background_color'] ?? '#ffffff'), '#ffffff'),
            'border_enabled' => !empty($raw['border_enabled']),
            'border_color' => self::sanitizeHexColor((string)($raw['border_color'] ?? '#cccccc'), '#cccccc'),
            'grid_size_mm' => round(max(0.5, min(10.0, (float)($raw['grid_size_mm'] ?? 1.0))), 2),
            'elements' => $elements,
        ];
    }

    private static function sanitizeHexColor(string $color, string $fallback): string
    {
        $c = trim($color);
        if (strtolower($c) === 'transparent') return 'transparent';
        return preg_match('/^#[0-9a-fA-F]{3,6}$/', $c) ? $c : $fallback;
    }

    public static function getTemplates(int $companyId): array
    {
        self::ensureSchemaAndPermissions();
        if ($companyId <= 0) return [];
        $db = Database::getInstance();
        $rows = $db->fetchAll(
            "SELECT * FROM `barcode_templates` WHERE `company_id` = :cid ORDER BY `is_default` DESC, `updated_at` DESC",
            ['cid' => $companyId]
        );
        if (empty($rows)) {
            $printer = self::getActivePrinterConfig($companyId);
            $defaultJson = self::getBuiltInDefaultTemplate((float)$printer['label_width_mm'], (float)$printer['label_height_mm']);
            $saved = self::saveTemplate($companyId, (int)(Session::getUserId() ?? 0), [
                'name' => 'Default Retail Barcode',
                'is_default' => true,
                'template' => $defaultJson,
            ]);
            return [$saved];
        }
        return array_map([self::class, 'hydrateTemplateRow'], $rows);
    }

    public static function getDefaultTemplate(int $companyId): array
    {
        $templates = self::getTemplates($companyId);
        return $templates[0];
    }

    public static function getTemplateById(int $companyId, int $templateId): ?array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        $row = $db->fetchOne(
            "SELECT * FROM `barcode_templates` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
            ['id' => $templateId, 'cid' => $companyId]
        );
        return $row ? self::hydrateTemplateRow($row) : null;
    }

    private static function hydrateTemplateRow(array $row): array
    {
        $decoded = json_decode((string)($row['template_json'] ?? ''), true);
        if (!is_array($decoded)) {
            $decoded = self::getBuiltInDefaultTemplate((float)($row['label_width_mm'] ?? 50), (float)($row['label_height_mm'] ?? 25));
        }
        return [
            'id' => (int)$row['id'],
            'company_id' => (int)$row['company_id'],
            'name' => (string)$row['name'],
            'is_default' => !empty($row['is_default']),
            'label_width_mm' => (float)$row['label_width_mm'],
            'label_height_mm' => (float)$row['label_height_mm'],
            'schema_version' => (int)($row['schema_version'] ?? 1),
            'template' => self::sanitizeTemplatePayload($decoded),
            'updated_at' => (string)($row['updated_at'] ?? ''),
        ];
    }

    public static function saveTemplate(int $companyId, int $userId, array $payload): array
    {
        self::ensureSchemaAndPermissions();
        if ($companyId <= 0) {
            throw new \RuntimeException('Active company is required.');
        }

        $id = (int)($payload['id'] ?? 0);
        $name = trim(strip_tags((string)($payload['name'] ?? '')));
        if ($name === '') {
            throw new \InvalidArgumentException('Template name is required.');
        }
        $name = mb_substr($name, 0, 120);
        $isDefault = !empty($payload['is_default']);
        $rawTemplate = is_array($payload['template'] ?? null) ? $payload['template'] : $payload;
        $sanitized = self::sanitizeTemplatePayload($rawTemplate);
        $json = json_encode($sanitized, JSON_UNESCAPED_UNICODE);

        $db = Database::getInstance();
        $savedId = $db->transaction(function (Database $db) use ($companyId, $userId, $id, $name, $isDefault, $sanitized, $json) {
            $existingCount = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `barcode_templates` WHERE `company_id` = :cid",
                ['cid' => $companyId]
            );
            $makeDefault = $isDefault || ($existingCount === 0);
            if ($makeDefault) {
                $db->execute("UPDATE `barcode_templates` SET `is_default` = 0 WHERE `company_id` = :cid", ['cid' => $companyId]);
            }

            if ($id > 0) {
                $existing = $db->fetchOne(
                    "SELECT `id`, `is_default` FROM `barcode_templates` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
                    ['id' => $id, 'cid' => $companyId]
                );
                if ($existing) {
                    $defFlag = $makeDefault ? 1 : (int)$existing['is_default'];
                    $db->execute(
                        "UPDATE `barcode_templates`
                         SET `name` = :name, `is_default` = :def, `label_width_mm` = :lw, `label_height_mm` = :lh,
                             `template_json` = :tjson, `updated_at` = NOW()
                         WHERE `id` = :id AND `company_id` = :cid",
                        [
                            'name' => $name, 'def' => $defFlag, 'lw' => $sanitized['label_width_mm'],
                            'lh' => $sanitized['label_height_mm'], 'tjson' => $json, 'id' => $id, 'cid' => $companyId,
                        ]
                    );
                    return $id;
                }
            }

            $db->execute(
                "INSERT INTO `barcode_templates`
                 (`company_id`, `name`, `is_default`, `label_width_mm`, `label_height_mm`, `schema_version`, `template_json`, `created_by`, `created_at`, `updated_at`)
                 VALUES (:cid, :name, :def, :lw, :lh, 1, :tjson, :uid, NOW(), NOW())",
                [
                    'cid' => $companyId, 'name' => $name, 'def' => $makeDefault ? 1 : 0,
                    'lw' => $sanitized['label_width_mm'], 'lh' => $sanitized['label_height_mm'],
                    'tjson' => $json, 'uid' => $userId > 0 ? $userId : null,
                ]
            );
            return (int)$db->lastInsertId();
        });

        return self::getTemplateById($companyId, $savedId);
    }

    public static function duplicateTemplate(int $companyId, int $userId, int $sourceId): array
    {
        $src = self::getTemplateById($companyId, $sourceId);
        if (!$src) {
            throw new \RuntimeException('Source template not found.');
        }
        return self::saveTemplate($companyId, $userId, [
            'name' => mb_substr($src['name'] . ' (Copy)', 0, 120),
            'is_default' => false,
            'template' => $src['template'],
        ]);
    }

    public static function setDefaultTemplate(int $companyId, int $templateId): array
    {
        self::ensureSchemaAndPermissions();
        $tpl = self::getTemplateById($companyId, $templateId);
        if (!$tpl) {
            throw new \RuntimeException('Template not found.');
        }
        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($companyId, $templateId) {
            $db->execute("UPDATE `barcode_templates` SET `is_default` = 0 WHERE `company_id` = :cid", ['cid' => $companyId]);
            $db->execute("UPDATE `barcode_templates` SET `is_default` = 1, `updated_at` = NOW() WHERE `id` = :id AND `company_id` = :cid", ['id' => $templateId, 'cid' => $companyId]);
        });
        return self::getTemplateById($companyId, $templateId);
    }

    public static function deleteTemplate(int $companyId, int $templateId): void
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        $all = $db->fetchAll("SELECT `id`, `is_default` FROM `barcode_templates` WHERE `company_id` = :cid ORDER BY `id` ASC", ['cid' => $companyId]);
        if (count($all) <= 1) {
            throw new \InvalidArgumentException('At least one barcode label template must remain.');
        }
        $db->transaction(function (Database $db) use ($companyId, $templateId) {
            $db->execute("DELETE FROM `barcode_templates` WHERE `id` = :id AND `company_id` = :cid", ['id' => $templateId, 'cid' => $companyId]);
            $hasDef = (int)$db->fetchValue("SELECT COUNT(*) FROM `barcode_templates` WHERE `company_id` = :cid AND `is_default` = 1", ['cid' => $companyId]);
            if ($hasDef === 0) {
                $first = $db->fetchOne("SELECT `id` FROM `barcode_templates` WHERE `company_id` = :cid ORDER BY `id` ASC LIMIT 1", ['cid' => $companyId]);
                if ($first) {
                    $db->execute("UPDATE `barcode_templates` SET `is_default` = 1 WHERE `id` = :id", ['id' => (int)$first['id']]);
                }
            }
        });
    }

    /* =========================================================================
     * DYNAMIC FIELD RESOLUTION FOR PRINT & PREVIEW
     * ========================================================================= */

    public static function resolveStickerData(array $company, array $item, array $overrides = []): array
    {
        $currency = '₹';
        $addrParts = array_filter([
            trim((string)($company['address_line1'] ?? '')),
            trim((string)($company['address_line2'] ?? '')),
            trim((string)($company['city'] ?? '')),
            trim((string)($company['state'] ?? '')),
            trim((string)($company['pin_code'] ?? '')),
        ], static fn($v) => $v !== '');

        $barcodeVal = trim((string)($overrides['barcode'] ?? $item['barcode'] ?? ''));
        $purchaseRate = isset($overrides['purchase_rate']) && is_numeric($overrides['purchase_rate'])
            ? (float)$overrides['purchase_rate']
            : (float)($item['purchase_rate'] ?? 0);
        $sellingRate = isset($overrides['selling_rate']) && is_numeric($overrides['selling_rate'])
            ? (float)$overrides['selling_rate']
            : (float)($item['selling_rate'] ?? 0);
        $mrp = isset($overrides['mrp']) && is_numeric($overrides['mrp'])
            ? (float)$overrides['mrp']
            : (float)($item['mrp'] ?? 0);
        $gstRate = isset($overrides['gst_rate']) && is_numeric($overrides['gst_rate'])
            ? (float)$overrides['gst_rate']
            : (float)($item['gst_rate'] ?? 0);

        $logoUrl = '';
        if (!empty($company['logo_url'])) {
            $rawLogo = ltrim((string)$company['logo_url'], '/');
            $logoUrl = str_starts_with($rawLogo, 'http') ? $rawLogo : url('/' . $rawLogo);
        }

        return [
            'BARCODE' => $barcodeVal,
            'BARCODE_NUMBER' => $barcodeVal,
            'ITEM_NAME' => (string)($item['name'] ?? $item['item_name'] ?? ''),
            'ITEM_CODE' => (string)($item['code'] ?? $item['item_code'] ?? ''),
            'ITEM_DESCRIPTION' => (string)($item['description'] ?? ''),
            'HSN_SAC' => (string)($item['hsn_sac'] ?? ''),
            'UNIT' => (string)($item['unit_name'] ?? 'PCS'),
            'ITEM_GROUP' => (string)($item['group_name'] ?? ''),
            'PURCHASE_PRICE' => $currency . number_format($purchaseRate, 2),
            'SALE_PRICE' => $currency . number_format($sellingRate, 2),
            'MRP' => $currency . number_format($mrp > 0 ? $mrp : $sellingRate, 2),
            'GST_PERCENTAGE' => rtrim(rtrim(number_format($gstRate, 2, '.', ''), '0'), '.') . '%',
            'COMPANY_NAME' => (string)($company['company_name'] ?? ''),
            'COMPANY_ADDRESS' => implode(', ', $addrParts),
            'COMPANY_PHONE' => (string)($company['mobile'] ?? ''),
            'COMPANY_GSTIN' => (string)($company['gstin'] ?? ''),
            'COMPANY_LOGO' => $logoUrl,
        ];
    }

    /**
     * Check whether Per-Row Automatic Barcode Generation in Purchase Entry is active.
     * Active ONLY when Global Settings -> Enable Barcode AND Allow Duplicate Barcodes are BOTH enabled.
     */
    public static function isPurchaseAutoRowBarcodeEnabled(int $companyId): bool
    {
        if ($companyId <= 0 || !GlobalSettingsService::isBarcodeEnabled($companyId)) {
            return false;
        }
        $cfg = self::getConfig($companyId);
        return !empty($cfg['allow_duplicate']);
    }

    /**
     * Check whether `purchase_items.barcode` column exists (cached per request).
     */
    public static function hasPurchaseItemBarcodeColumn(): bool
    {
        if (self::$purchaseItemBarcodeColExists !== null) {
            return self::$purchaseItemBarcodeColExists;
        }
        try {
            $db = Database::getInstance();
            $col = $db->fetchAll("SHOW COLUMNS FROM `purchase_items` LIKE 'barcode'");
            self::$purchaseItemBarcodeColExists = !empty($col);
        } catch (\Throwable $e) {
            self::$purchaseItemBarcodeColExists = false;
        }
        return self::$purchaseItemBarcodeColExists;
    }

    /**
     * Record a per-row purchase or opening stock barcode mapping in `item_barcodes`
     * so scanning it in Sales / POS resolves the item, line & batch pricing.
     * Returns the inserted `item_barcodes.id` (or null if skipped/unavailable).
     */
    public static function recordItemBarcode(
        Database $db,
        int $companyId,
        int $itemId,
        string $barcode,
        ?int $purchaseId = null,
        ?int $purchaseItemId = null,
        ?float $purchaseRate = null,
        ?float $sellingRate = null,
        ?float $mrp = null,
        ?int $financialYearId = null,
        ?float $initialQty = null,
        ?int $unitSeq = null,
        ?int $openingStockEntryId = null,
        ?int $openingStockItemId = null
    ): ?int {
        $bc = trim($barcode);
        if ($companyId <= 0 || $itemId <= 0 || $bc === '') {
            return null;
        }
        try {
            $db->execute(
                "INSERT INTO `item_barcodes` (`company_id`, `financial_year_id`, `item_id`, `barcode`, `purchase_id`, `purchase_item_id`, `opening_stock_entry_id`, `opening_stock_item_id`, `unit_seq`, `purchase_rate`, `selling_rate`, `mrp`, `initial_qty`, `created_at`)
                 VALUES (:cid, :fy_id, :iid, :bc, :pid, :piid, :oeid, :oiid, :useq, :prate, :srate, :mrp, :iqty, NOW())",
                [
                    'cid' => $companyId,
                    'fy_id' => $financialYearId,
                    'iid' => $itemId,
                    'bc' => $bc,
                    'pid' => $purchaseId,
                    'piid' => $purchaseItemId,
                    'oeid' => $openingStockEntryId,
                    'oiid' => $openingStockItemId,
                    'useq' => $unitSeq,
                    'prate' => $purchaseRate,
                    'srate' => $sellingRate,
                    'mrp' => $mrp,
                    'iqty' => $initialQty,
                ]
            );
            return (int)$db->lastInsertId();
        } catch (\Throwable $e) {
            // Backward-compatible fallback if line-level opening columns not yet migrated
            try {
                $db->execute(
                    "INSERT INTO `item_barcodes` (`company_id`, `financial_year_id`, `item_id`, `barcode`, `purchase_id`, `purchase_item_id`, `purchase_rate`, `selling_rate`, `mrp`, `initial_qty`, `created_at`)
                     VALUES (:cid, :fy_id, :iid, :bc, :pid, :piid, :prate, :srate, :mrp, :iqty, NOW())",
                    [
                        'cid' => $companyId,
                        'fy_id' => $financialYearId,
                        'iid' => $itemId,
                        'bc' => $bc,
                        'pid' => $purchaseId,
                        'piid' => $purchaseItemId,
                        'prate' => $purchaseRate,
                        'srate' => $sellingRate,
                        'mrp' => $mrp,
                        'iqty' => $initialQty,
                    ]
                );
                return (int)$db->lastInsertId();
            } catch (\Throwable $e2) {
                error_log('BarcodeService::recordItemBarcode warning: ' . $e2->getMessage());
                return null;
            }
        }
    }

    private static ?bool $lineLevelColumnsChecked = null;

    /**
     * Idempotently ensure line-level barcode columns exist on `item_barcodes` and `opening_stock_entry_items`.
     * Never runs DDL inside an active transaction.
     */
    public static function ensureLineLevelBarcodeColumns(): void
    {
        if (self::$lineLevelColumnsChecked === true) {
            return;
        }
        try {
            $db = Database::getInstance();
            if ($db->getConnection()->inTransaction()) {
                return;
            }
            if (!empty($db->fetchAll("SHOW TABLES LIKE 'item_barcodes'"))) {
                $existingCols = array_column($db->fetchAll("SHOW COLUMNS FROM `item_barcodes`"), 'Field');
                if (!in_array('opening_stock_entry_id', $existingCols, true)) {
                    $db->execute("ALTER TABLE `item_barcodes` ADD COLUMN `opening_stock_entry_id` INT UNSIGNED NULL DEFAULT NULL AFTER `purchase_item_id`");
                }
                if (!in_array('opening_stock_item_id', $existingCols, true)) {
                    $db->execute("ALTER TABLE `item_barcodes` ADD COLUMN `opening_stock_item_id` INT UNSIGNED NULL DEFAULT NULL AFTER `opening_stock_entry_id`");
                }
                if (!in_array('unit_seq', $existingCols, true)) {
                    $db->execute("ALTER TABLE `item_barcodes` ADD COLUMN `unit_seq` INT UNSIGNED NULL DEFAULT NULL AFTER `opening_stock_item_id`");
                }
                $idxRows = $db->fetchAll("SHOW INDEX FROM `item_barcodes` WHERE Key_name = 'idx_ib_opening'");
                if (empty($idxRows)) {
                    $db->execute("ALTER TABLE `item_barcodes` ADD KEY `idx_ib_opening` (`company_id`, `opening_stock_entry_id`, `opening_stock_item_id`)");
                }
            }
            if (!empty($db->fetchAll("SHOW TABLES LIKE 'opening_stock_entry_items'"))) {
                $osCols = array_column($db->fetchAll("SHOW COLUMNS FROM `opening_stock_entry_items`"), 'Field');
                if (!in_array('barcode', $osCols, true)) {
                    $db->execute("ALTER TABLE `opening_stock_entry_items` ADD COLUMN `barcode` VARCHAR(100) NULL DEFAULT NULL AFTER `item_id`");
                }
            }
            self::$lineLevelColumnsChecked = true;
        } catch (\Throwable $e) {
            error_log('BarcodeService::ensureLineLevelBarcodeColumns warning: ' . $e->getMessage());
        }
    }

    /**
     * Unified line-level barcode allocator for BOTH Purchase Entry and Opening Stock Entry.
     *
     * Guarantees:
     *  - Never reuses a barcode across two separate lines in the same voucher (even when both lines share the same Item ID).
     *  - When `$allowDuplicate === true`: allocates `ceil($qty)` distinct unique unit-level barcodes (unit_seq 1..N, unit_qty = 1.0).
     *  - When `$allowDuplicate === false`: allocates 1 unique batch barcode for the line (unit_seq = 1, unit_qty = $qty),
     *    never colliding with any other line in `$usedVoucherBarcodes` or another item.
     *
     * @param array<string, bool> $usedVoucherBarcodes Passed by reference across all lines in the voucher
     * @return array<int, array{unit_seq:int, barcode:string, unit_qty:float}>
     */
    public static function allocateLineBarcodes(
        Database $db,
        int $companyId,
        int $itemId,
        string $itemMasterBarcode,
        float $qty,
        string $submittedBarcode,
        array $decodedUnitBarcodes,
        bool $allowDuplicate,
        array &$usedVoucherBarcodes,
        ?int $excludePurchaseId = null,
        ?int $excludeOpeningEntryId = null
    ): array {
        $result = [];
        $itemMasterBc = trim($itemMasterBarcode);

        if ($allowDuplicate) {
            $unitCount = max(1, min(200, (int)ceil($qty)));
            for ($uIdx = 0; $uIdx < $unitCount; $uIdx++) {
                $uEntry = isset($decodedUnitBarcodes[$uIdx]) && is_array($decodedUnitBarcodes[$uIdx]) ? $decodedUnitBarcodes[$uIdx] : [];
                $prefBc = trim((string)($uEntry['barcode'] ?? ($uIdx === 0 ? $submittedBarcode : '')));
                if ($prefBc !== '' && isset($usedVoucherBarcodes[strtolower($prefBc)])) {
                    $prefBc = '';
                }
                $genBc = self::claimOrGenerateRowBarcode(
                    $companyId,
                    $prefBc !== '' ? $prefBc : null,
                    $excludePurchaseId,
                    $excludeOpeningEntryId
                );
                $finalBc = (string)$genBc['barcode'];
                while (isset($usedVoucherBarcodes[strtolower($finalBc)])) {
                    $genBc = self::generateNextBarcode($companyId);
                    $finalBc = (string)$genBc['barcode'];
                }
                $usedVoucherBarcodes[strtolower($finalBc)] = true;
                $result[] = [
                    'unit_seq' => $uIdx + 1,
                    'barcode' => $finalBc,
                    'unit_qty' => 1.0,
                ];
            }
            return $result;
        }

        // Batch-level mode (1 barcode per line), STILL strictly unique across separate lines in the same voucher!
        $uEntry = isset($decodedUnitBarcodes[0]) && is_array($decodedUnitBarcodes[0]) ? $decodedUnitBarcodes[0] : [];
        $prefBc = trim((string)($uEntry['barcode'] ?? $submittedBarcode));
        if ($prefBc === '' && $itemMasterBc !== '' && !isset($usedVoucherBarcodes[strtolower($itemMasterBc)])) {
            $prefBc = $itemMasterBc;
        }

        $finalBc = '';
        if ($prefBc !== '' && !isset($usedVoucherBarcodes[strtolower($prefBc)])) {
            if ($itemMasterBc !== '' && strcasecmp($prefBc, $itemMasterBc) === 0) {
                $finalBc = $itemMasterBc;
            } else {
                $valChk = self::validateBarcodeForItem($companyId, $prefBc, $itemId);
                if (!empty($valChk['valid'])) {
                    $norm = (string)$valChk['normalized'];
                    $genBc = self::claimOrGenerateRowBarcode($companyId, $norm, $excludePurchaseId, $excludeOpeningEntryId);
                    $finalBc = (string)($genBc['barcode'] ?? $norm);
                }
            }
        }

        if ($finalBc === '' || isset($usedVoucherBarcodes[strtolower($finalBc)])) {
            do {
                $genBc = self::generateNextBarcode($companyId);
                $finalBc = (string)$genBc['barcode'];
            } while (isset($usedVoucherBarcodes[strtolower($finalBc)]));
        }

        $usedVoucherBarcodes[strtolower($finalBc)] = true;
        $result[] = [
            'unit_seq' => 1,
            'barcode' => $finalBc,
            'unit_qty' => (float)$qty,
        ];
        return $result;
    }

    /**
     * Check whether a persisted `item_barcodes` record is already referenced by outward/sale/return transactions.
     */
    public static function isBarcodeReferencedByTransactions(Database $db, int $companyId, int $barcodeId, string $barcode): bool
    {
        if ($companyId <= 0) {
            return false;
        }
        try {
            if ($barcodeId > 0) {
                $mv = $db->fetchOne(
                    "SELECT `id` FROM `stock_movements`
                     WHERE `company_id` = :cid AND `item_barcode_id` = :bid
                       AND `transaction_type` NOT IN ('purchase', 'opening')
                       AND `is_cancelled` = 0
                     LIMIT 1",
                    ['cid' => $companyId, 'bid' => $barcodeId]
                );
                if ($mv) {
                    return true;
                }
            }
            $bc = trim($barcode);
            if ($bc !== '') {
                $inSales = $db->fetchOne(
                    "SELECT si.`id` FROM `sales_items` si
                     JOIN `sales` s ON s.`id` = si.`sale_id`
                     WHERE si.`company_id` = :cid AND s.`status` != 'cancelled'
                       AND LOWER(TRIM(si.`barcode`)) = LOWER(:bc)
                     LIMIT 1",
                    ['cid' => $companyId, 'bc' => $bc]
                );
                if ($inSales) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            return false;
        }
        return false;
    }

    /**
     * Fetch existing `item_barcodes` rows for a purchase bill, annotated with `is_referenced`.
     * @return array<int, array<int, array<string, mixed>>> keyed by `purchase_item_id`
     */
    public static function getPurchaseBarcodesByLine(Database $db, int $companyId, int $purchaseId): array
    {
        $byLine = [];
        try {
            $rows = $db->fetchAll(
                "SELECT * FROM `item_barcodes` WHERE `company_id` = :cid AND `purchase_id` = :pid ORDER BY `purchase_item_id` ASC, `id` ASC",
                ['cid' => $companyId, 'pid' => $purchaseId]
            );
            foreach ($rows as $r) {
                $r['is_referenced'] = self::isBarcodeReferencedByTransactions($db, $companyId, (int)$r['id'], (string)$r['barcode']);
                $byLine[(int)$r['purchase_item_id']][] = $r;
            }
        } catch (\Throwable $e) {
            return [];
        }
        return $byLine;
    }

    /**
     * Fetch existing `item_barcodes` rows for an opening stock entry, annotated with `is_referenced`.
     * @return array<int, array<int, array<string, mixed>>> keyed by `opening_stock_item_id`
     */
    public static function getOpeningStockBarcodesByLine(Database $db, int $companyId, int $entryId): array
    {
        $byLine = [];
        try {
            $rows = $db->fetchAll(
                "SELECT * FROM `item_barcodes` WHERE `company_id` = :cid AND `opening_stock_entry_id` = :eid ORDER BY `opening_stock_item_id` ASC, `id` ASC",
                ['cid' => $companyId, 'eid' => $entryId]
            );
            foreach ($rows as $r) {
                $r['is_referenced'] = self::isBarcodeReferencedByTransactions($db, $companyId, (int)$r['id'], (string)$r['barcode']);
                $byLine[(int)$r['opening_stock_item_id']][] = $r;
            }
        } catch (\Throwable $e) {
            return [];
        }
        return $byLine;
    }

    /**
     * Resolve `item_barcodes.id` for a scanned/selected barcode on Sales or Returns (most recent batch).
     */
    public static function resolveItemBarcodeId(Database $db, int $companyId, int $itemId, ?string $barcode): ?int
    {
        $bc = trim((string)($barcode ?? ''));
        if ($companyId <= 0 || $itemId <= 0 || $bc === '') {
            return null;
        }
        try {
            $id = $db->fetchValue(
                "SELECT `id` FROM `item_barcodes`
                 WHERE `company_id` = :cid AND `item_id` = :iid AND LOWER(TRIM(`barcode`)) = LOWER(:bc)
                 ORDER BY `id` DESC LIMIT 1",
                ['cid' => $companyId, 'iid' => $itemId, 'bc' => $bc]
            );
            return $id ? (int)$id : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Safely remove ONLY unreferenced `item_barcodes` mappings belonging to a purchase bill.
     * Any barcode already referenced by Sales / outward stock movements is preserved untouched (unlinked from replaced line id only if needed).
     */
    public static function deletePurchaseItemBarcodes(Database $db, int $companyId, int $purchaseId): void
    {
        if ($companyId <= 0 || $purchaseId <= 0) {
            return;
        }
        try {
            $rows = $db->fetchAll(
                "SELECT `id`, `barcode` FROM `item_barcodes` WHERE `company_id` = :cid AND `purchase_id` = :pid",
                ['cid' => $companyId, 'pid' => $purchaseId]
            );
            foreach ($rows as $r) {
                $bid = (int)$r['id'];
                if (!self::isBarcodeReferencedByTransactions($db, $companyId, $bid, (string)$r['barcode'])) {
                    $db->execute(
                        "DELETE FROM `item_barcodes` WHERE `id` = :id AND `company_id` = :cid",
                        ['id' => $bid, 'cid' => $companyId]
                    );
                }
            }
        } catch (\Throwable $e) {
            // Table may not exist yet on fresh installations before barcode module is activated
        }
    }

    /**
     * Safely remove ONLY unreferenced `item_barcodes` mappings belonging to an opening stock entry.
     */
    public static function deleteOpeningStockItemBarcodes(Database $db, int $companyId, int $entryId): void
    {
        if ($companyId <= 0 || $entryId <= 0) {
            return;
        }
        try {
            $rows = $db->fetchAll(
                "SELECT `id`, `barcode` FROM `item_barcodes` WHERE `company_id` = :cid AND `opening_stock_entry_id` = :eid",
                ['cid' => $companyId, 'eid' => $entryId]
            );
            foreach ($rows as $r) {
                $bid = (int)$r['id'];
                if (!self::isBarcodeReferencedByTransactions($db, $companyId, $bid, (string)$r['barcode'])) {
                    $db->execute(
                        "DELETE FROM `item_barcodes` WHERE `id` = :id AND `company_id` = :cid",
                        ['id' => $bid, 'cid' => $companyId]
                    );
                }
            }
        } catch (\Throwable $e) {
            // Table/column may not exist yet
        }
    }
}
