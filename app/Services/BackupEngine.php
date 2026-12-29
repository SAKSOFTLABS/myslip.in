<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use App\Models\AuditLog;
use Exception;
use RuntimeException;

/**
 * MYSLIP.IN — Unified Two-Way Portable Backup & Restore Engine (Cloud ↔ Offline)
 *
 * Capabilities:
 *  - Exports a complete, tenant-isolated, SHA-256 verified portable JSON archive (`MYSLIP_PORTABLE_BACKUP_V3`)
 *    containing ALL Masters, Transactions, Ledgers & Stock Movements (Reports), Global Settings,
 *    Financial Years, Numbering Series, Bill/Custom Invoice Designs, Barcode Templates/Configs,
 *    Opening Stock Entries, Pre-Orders, Company Profile, and Company Logo.
 *  - Restores seamlessly across Cloud → Offline AND Offline → Cloud (multi-tenant safe):
 *      * Full auto-increment Primary Key & Foreign Key remapping (zero PK collisions across tenants!)
 *      * Polymorphic remapping for `ledger_entries.voucher_id` and `stock_movements.transaction_id/item_id`
 *      * Preserves system `account_groups` / `units`, target tenant auth/roles/subscriptions,
 *        and machine-bound Offline license settings (`barcode_offline_license_key`, etc.)
 *      * Backward-compatible with legacy Cloud v1.0.0 `.json` backups AND Offline `.myslip-backup.enc` archives
 *      * Automatically refreshes active Session tenant & Financial Year context after restore
 */
class BackupEngine
{
    public const PORTABLE_FORMAT = 'MYSLIP_PORTABLE_BACKUP_V3';
    public const PORTABLE_VERSION = '3.0.0';

    /**
     * Ordered company-scoped business tables (parent -> child) for full portable backup & restore.
     * Deliberately excludes tenant auth/roles/subscriptions/backups so target login & license stay intact.
     */
    public static array $tenantTables = [
        'companies',
        'financial_years',
        'invoice_settings',
        'company_settings',
        'company_bill_settings',
        'company_bill_template_access',
        'custom_invoice_designs',
        'barcode_printer_configs',
        'barcode_sequences',
        'barcode_templates',
        'account_groups',
        'units',
        'item_groups',
        'items',
        'customers',
        'vendors',
        'accounts',
        'numbering_series',
        'opening_stock_entries',
        'opening_stock_entry_items',
        'sales',
        'sales_items',
        'purchases',
        'purchase_items',
        'item_barcodes',
        'sales_returns',
        'sales_return_items',
        'purchase_returns',
        'purchase_return_items',
        'receipts',
        'receipt_allocations',
        'payments',
        'payment_allocations',
        'journals',
        'journal_entries',
        'ledger_entries',
        'stock_movements',
        'pre_orders',
        'pre_order_bookings',
        'pre_order_payments',
        'pre_order_allocations',
        'pre_order_sales_drafts',
        'pre_order_sales_draft_items',
        'pre_order_activities',
        'fy_opening_snapshots',
        'fy_opening_balances',
        'fy_opening_outstandings',
        'fy_opening_stock_batches',
        'fy_reconciliation_adjustments',
        'fy_audit_events',
        'voucher_settlements',
    ];

    /**
     * Local/machine-bound `company_settings` keys that must NEVER be overwritten or transferred across machines.
     */
    private const PROTECTED_SETTING_KEYS = [
        'barcode_offline_license_key',
        'barcode_offline_license_meta',
    ];

    /**
     * Safe business profile columns on `companies` that should migrate Cloud ↔ Offline.
     */
    private const COMPANY_PROFILE_COLUMNS = [
        'company_name', 'business_name', 'business_type',
        'address_line1', 'address_line2', 'city', 'district', 'state', 'state_code', 'pin_code', 'country',
        'mobile', 'alternate_mobile', 'email', 'website',
        'gst_enabled', 'gstin', 'pan', 'cin',
        'bank_name', 'bank_account_no', 'bank_ifsc', 'bank_branch', 'upi_id',
        'invoice_prefix', 'currency_symbol', 'logo_url',
    ];

    /**
     * Explicit foreign-key remapping rules per table: column => referenced_table.
     */
    private const FK_REMAP_RULES = [
        'items' => [
            'group_id' => 'item_groups',
            'unit_id' => 'units',
        ],
        'accounts' => [
            'group_id' => 'account_groups',
        ],
        'numbering_series' => [
            'financial_year_id' => 'financial_years',
        ],
        'opening_stock_entries' => [
            'financial_year_id' => 'financial_years',
        ],
        'opening_stock_entry_items' => [
            'opening_stock_entry_id' => 'opening_stock_entries',
            'item_id' => 'items',
        ],
        'sales' => [
            'financial_year_id' => 'financial_years',
            'customer_id' => 'customers',
        ],
        'sales_items' => [
            'sale_id' => 'sales',
            'item_id' => 'items',
        ],
        'purchases' => [
            'financial_year_id' => 'financial_years',
            'vendor_id' => 'vendors',
        ],
        'purchase_items' => [
            'purchase_id' => 'purchases',
            'item_id' => 'items',
        ],
        'item_barcodes' => [
            'financial_year_id' => 'financial_years',
            'item_id' => 'items',
            'purchase_id' => 'purchases',
            'purchase_item_id' => 'purchase_items',
        ],
        'sales_returns' => [
            'financial_year_id' => 'financial_years',
            'customer_id' => 'customers',
            'original_sale_id' => 'sales',
        ],
        'sales_return_items' => [
            'sales_return_id' => 'sales_returns',
            'item_id' => 'items',
        ],
        'purchase_returns' => [
            'financial_year_id' => 'financial_years',
            'vendor_id' => 'vendors',
            'original_purchase_id' => 'purchases',
        ],
        'purchase_return_items' => [
            'purchase_return_id' => 'purchase_returns',
            'item_id' => 'items',
        ],
        'receipts' => [
            'financial_year_id' => 'financial_years',
            'customer_id' => 'customers',
            'account_id' => 'accounts',
            'deposit_account_id' => 'accounts',
        ],
        'receipt_allocations' => [
            'receipt_id' => 'receipts',
            'receipt_fy_id' => 'financial_years',
            'sale_id' => 'sales',
        ],
        'payments' => [
            'financial_year_id' => 'financial_years',
            'vendor_id' => 'vendors',
            'expense_account_id' => 'accounts',
            'paid_from_account_id' => 'accounts',
        ],
        'payment_allocations' => [
            'payment_id' => 'payments',
            'payment_fy_id' => 'financial_years',
            'purchase_id' => 'purchases',
        ],
        'journals' => [
            'financial_year_id' => 'financial_years',
        ],
        'journal_entries' => [
            'journal_id' => 'journals',
            'account_id' => 'accounts',
        ],
        'ledger_entries' => [
            'financial_year_id' => 'financial_years',
            'account_id' => 'accounts',
        ],
        'stock_movements' => [
            'financial_year_id' => 'financial_years',
            'item_id' => 'items',
            'item_barcode_id' => 'item_barcodes',
        ],
        'pre_orders' => [
            'financial_year_id' => 'financial_years',
            'item_id' => 'items',
        ],
        'pre_order_bookings' => [
            'pre_order_id' => 'pre_orders',
            'customer_id' => 'customers',
        ],
        'pre_order_payments' => [
            'pre_order_id' => 'pre_orders',
            'booking_id' => 'pre_order_bookings',
            'receipt_id' => 'receipts',
            'deposit_account_id' => 'accounts',
        ],
        'pre_order_allocations' => [
            'pre_order_id' => 'pre_orders',
            'booking_id' => 'pre_order_bookings',
            'item_id' => 'items',
            'purchase_id' => 'purchases',
            'purchase_item_id' => 'purchase_items',
        ],
        'pre_order_sales_drafts' => [
            'financial_year_id' => 'financial_years',
            'customer_id' => 'customers',
            'sale_id' => 'sales',
        ],
        'pre_order_sales_draft_items' => [
            'draft_id' => 'pre_order_sales_drafts',
            'pre_order_id' => 'pre_orders',
            'booking_id' => 'pre_order_bookings',
            'allocation_id' => 'pre_order_allocations',
            'item_id' => 'items',
        ],
        'pre_order_activities' => [
            'pre_order_id' => 'pre_orders',
            'booking_id' => 'pre_order_bookings',
        ],
        'fy_opening_snapshots' => [
            'financial_year_id' => 'financial_years',
            'source_fy_id' => 'financial_years',
        ],
        'fy_opening_balances' => [
            'financial_year_id' => 'financial_years',
            'snapshot_id' => 'fy_opening_snapshots',
            'account_id' => 'accounts',
        ],
        'fy_opening_outstandings' => [
            'financial_year_id' => 'financial_years',
            'snapshot_id' => 'fy_opening_snapshots',
            'account_id' => 'accounts',
            'origin_fy_id' => 'financial_years',
        ],
        'fy_opening_stock_batches' => [
            'financial_year_id' => 'financial_years',
            'snapshot_id' => 'fy_opening_snapshots',
            'item_id' => 'items',
            'item_barcode_id' => 'item_barcodes',
            'origin_fy_id' => 'financial_years',
            'purchase_id' => 'purchases',
            'purchase_item_id' => 'purchase_items',
        ],
        'fy_reconciliation_adjustments' => [
            'source_fy_id' => 'financial_years',
            'target_fy_id' => 'financial_years',
            'from_snapshot_id' => 'fy_opening_snapshots',
            'to_snapshot_id' => 'fy_opening_snapshots',
        ],
        'fy_audit_events' => [
            'financial_year_id' => 'financial_years',
        ],
        'voucher_settlements' => [
            'financial_year_id' => 'financial_years',
            'account_id' => 'accounts',
        ],
    ];

    private const USER_ACTOR_COLUMNS = [
        'created_by', 'updated_by', 'cancelled_by', 'received_by',
        'allocated_by', 'finalised_by', 'reversed_by', 'actor_id', 'granted_by',
        'closed_by', 'reopened_by', 'actor_user_id',
    ];

    private static array $tableColumnsCache = [];

    private static function tableExists(Database $db, string $table): bool
    {
        $cnt = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t",
            ['t' => $table]
        );
        return $cnt > 0;
    }

    private static function getTableColumns(Database $db, string $table): array
    {
        if (isset(self::$tableColumnsCache[$table])) {
            return self::$tableColumnsCache[$table];
        }
        $rows = $db->fetchAll(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t
             ORDER BY ORDINAL_POSITION",
            ['t' => $table]
        );
        $cols = [];
        foreach ($rows as $r) {
            $cols[(string)$r['COLUMN_NAME']] = (string)($r['EXTRA'] ?? '');
        }
        self::$tableColumnsCache[$table] = $cols;
        return $cols;
    }

    private static function tableHasColumn(Database $db, string $table, string $column): bool
    {
        $cols = self::getTableColumns($db, $table);
        return array_key_exists($column, $cols);
    }

    private static function resolveBackupDir(): string
    {
        $candidates = [];
        if (class_exists('\App\Core\DeploymentContainer')) {
            try {
                foreach (['paths.backups', 'paths.backups_dir'] as $cfgKey) {
                    $dir = trim((string)\App\Core\DeploymentContainer::config($cfgKey, ''));
                    if ($dir !== '') {
                        $candidates[] = rtrim($dir, "\\/");
                    }
                }
            } catch (\Throwable $e) {
                // fallback below
            }
        }
        $envDataDir = trim((string)(function_exists('env') ? env('MYSLIP_DATA_DIR', '') : (getenv('MYSLIP_DATA_DIR') ?: '')));
        if ($envDataDir !== '') {
            $candidates[] = rtrim($envDataDir, "\\/") . DIRECTORY_SEPARATOR . 'backups';
        }
        $candidates[] = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
        $candidates[] = rtrim(sys_get_temp_dir(), "\\/") . DIRECTORY_SEPARATOR . 'myslip_backups';

        foreach (array_unique($candidates) as $candidate) {
            if (!is_dir($candidate)) {
                @mkdir($candidate, 0750, true);
            }
            if (!is_dir($candidate)) {
                continue;
            }
            $probe = $candidate . DIRECTORY_SEPARATOR . '.write_test_' . getmypid();
            if (@file_put_contents($probe, '1') !== false) {
                @unlink($probe);
                return $candidate;
            }
        }
        return rtrim(sys_get_temp_dir(), "\\/");
    }

    private static function ensureModuleSchemasBeforeRestore(): void
    {
        // Always ensure optional feature tables exist BEFORE opening the restore transaction (no DDL inside tx)
        try { GlobalSettingsService::ensureTable(); } catch (\Throwable $e) {}
        try { GlobalSettingsService::ensureNumberingSeriesSchema(); } catch (\Throwable $e) {}
        try { BarcodeService::ensureSchemaAndPermissions(); } catch (\Throwable $e) {}
        try { CustomInvoiceDesignService::ensureSchema(); } catch (\Throwable $e) {}
        try { PreOrderService::ensureSchemaAndPermissions(); } catch (\Throwable $e) {}
        self::$tableColumnsCache = [];
    }

    /**
     * Backward-compatible entrypoint returning the created portable JSON filename.
     */
    public static function createBackup(int $companyId, int $userId): string
    {
        $res = self::createPortableBackup($companyId, $userId);
        return $res['file_name'];
    }

    /**
     * Create a complete, portable, Cloud ↔ Offline compatible JSON backup archive
     * including all Masters, Transactions, Accounting Ledgers/Reports, Stock Movements,
     * Global Settings, Invoice/Barcode Designs, Opening Stocks, Pre-Orders & Company Logo.
     */
    public static function createPortableBackup(int $companyId, int $userId): array
    {
        if ($companyId <= 0) {
            throw new RuntimeException('Active company is required to create a backup.');
        }

        $db = Database::getInstance();
        $tablesPayload = [];
        $rowCounts = [];

        foreach (self::$tenantTables as $table) {
            if (!self::tableExists($db, $table)) {
                continue;
            }

            if ($table === 'companies') {
                $rows = $db->fetchAll("SELECT * FROM `companies` WHERE `id` = :cid", ['cid' => $companyId]);
            } elseif (self::tableHasColumn($db, $table, 'company_id')) {
                if ($table === 'company_settings') {
                    $placeholders = [];
                    $params = ['cid' => $companyId];
                    foreach (self::PROTECTED_SETTING_KEYS as $i => $pk) {
                        $placeholders[] = ":pk{$i}";
                        $params["pk{$i}"] = $pk;
                    }
                    $rows = $db->fetchAll(
                        "SELECT * FROM `company_settings` WHERE `company_id` = :cid AND `setting_key` NOT IN (" . implode(',', $placeholders) . ")",
                        $params
                    );
                } else {
                    $rows = $db->fetchAll("SELECT * FROM `{$table}` WHERE `company_id` = :cid", ['cid' => $companyId]);
                }
            } else {
                continue;
            }

            $tablesPayload[$table] = $rows;
            $rowCounts[$table] = count($rows);
        }

        // Embed company logo binary if stored locally so logo transfers seamlessly Cloud ↔ Offline
        $embeddedFiles = [];
        $compRow = $tablesPayload['companies'][0] ?? null;
        if (is_array($compRow) && !empty($compRow['logo_url'])) {
            $relLogo = ltrim((string)$compRow['logo_url'], '/\\');
            $logoPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relLogo);
            if (is_file($logoPath) && is_readable($logoPath) && filesize($logoPath) <= 5 * 1024 * 1024) {
                $rawLogo = @file_get_contents($logoPath);
                if ($rawLogo !== false) {
                    $embeddedFiles[] = [
                        'kind' => 'company_logo',
                        'relative_path' => str_replace('\\', '/', $relLogo),
                        'sha256' => hash('sha256', $rawLogo),
                        'content_b64' => base64_encode($rawLogo),
                    ];
                }
            }
        }

        $sourceEdition = BarcodeLicenseService::isOfflineEdition() ? 'offline' : 'cloud';
        $payload = [
            'format' => self::PORTABLE_FORMAT,
            'version' => self::PORTABLE_VERSION,
            'source_edition' => $sourceEdition,
            'created_at' => date('Y-m-d H:i:s'),
            'company_id' => $companyId,
            'company_name' => (string)($compRow['company_name'] ?? ''),
            'row_counts' => $rowCounts,
            'tables' => $tablesPayload,
            'embedded_files' => $embeddedFiles,
        ];

        $tablesJson = json_encode($tablesPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $payload['checksum_sha256'] = hash('sha256', (string)$tablesJson);

        $jsonContent = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonContent === false) {
            throw new RuntimeException('Failed to serialize company backup to JSON.');
        }

        $storageDir = self::resolveBackupDir();
        $safeSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string)($compRow['company_name'] ?? ('comp_' . $companyId)));
        $safeSlug = trim(substr($safeSlug, 0, 32), '_') ?: ('comp_' . $companyId);
        $fileName = sprintf('myslip_backup_%s_%s.json', strtolower($safeSlug), date('Ymd_His'));
        $filePath = $storageDir . DIRECTORY_SEPARATOR . $fileName;

        if (@file_put_contents($filePath, $jsonContent, LOCK_EX) === false) {
            throw new RuntimeException("Unable to write backup file to {$storageDir}.");
        }

        $fileSize = (int)filesize($filePath);
        if (self::tableExists($db, 'backups')) {
            try {
                $db->execute(
                    "INSERT INTO `backups` (`company_id`, `user_id`, `file_name`, `file_size`, `version`)
                     VALUES (:cid, :uid, :fname, :fsize, :ver)",
                    ['cid' => $companyId, 'uid' => $userId ?: null, 'fname' => $fileName, 'fsize' => $fileSize, 'ver' => self::PORTABLE_VERSION]
                );
            } catch (\Throwable $e) {
                // Non-blocking history log
            }
        }

        return [
            'file_name' => $fileName,
            'file_path' => $filePath,
            'file_size' => $fileSize,
            'row_counts' => $rowCounts,
            'total_rows' => array_sum($rowCounts),
            'source_edition' => $sourceEdition,
        ];
    }

    /**
     * Restore a company from:
     *  - Portable v3 JSON backup (`MYSLIP_PORTABLE_BACKUP_V3`, Cloud ↔ Offline)
     *  - Legacy Cloud v1.0.0 JSON backup (`version: 1.0.0`)
     *  - Offline AES-256-GCM encrypted backup (`.myslip-backup.enc`, when CryptoArchiveService is available)
     *
     * Performs complete Primary Key & Foreign Key remapping so backups transfer cleanly between
     * Cloud and Offline with ZERO primary key collisions or broken references.
     */
    public static function restoreBackup(int $companyId, string $rawContent, ?int $userId = null, ?string $passphrase = null): array
    {
        if ($companyId <= 0) {
            throw new RuntimeException('Active company is required to restore a backup.');
        }

        // Strip UTF-8 BOM if present
        if (str_starts_with($rawContent, "\xEF\xBB\xBF")) {
            $rawContent = substr($rawContent, 3);
        }

        // Support encrypted Offline archives if uploaded on Offline server
        if (str_starts_with($rawContent, 'MYSLIP_ENC_V1')) {
            if (!class_exists('\App\Services\CryptoArchiveService')) {
                throw new RuntimeException('This file is an encrypted local-only backup (.enc). Please download a Portable Backup (.json) from Settings → Backup & Restore to transfer between Offline and Cloud.');
            }
            $plaintext = \App\Services\CryptoArchiveService::decrypt($rawContent, $passphrase);
            $envelope = json_decode($plaintext, true);
            if (!is_array($envelope) || empty($envelope['payload']['tables'])) {
                throw new RuntimeException('Encrypted backup manifest is invalid.');
            }
            $data = $envelope['payload'];
        } else {
            $data = json_decode($rawContent, true);
            if (!is_array($data) || empty($data['tables']) || !is_array($data['tables'])) {
                throw new Exception('Invalid backup archive format. Please upload a valid MYSLIP (.json) backup file.');
            }
            // Verify checksum if present on v3 portable backups
            if (!empty($data['checksum_sha256'])) {
                $recomputed = hash('sha256', (string)json_encode($data['tables'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                if (!hash_equals((string)$data['checksum_sha256'], $recomputed)) {
                    throw new RuntimeException('Backup file integrity check failed (SHA-256 checksum mismatch). The file may be corrupted or modified.');
                }
            }
        }

        $actingUserId = $userId ?? (int)(Session::getUserId() ?? 0);

        // Ensure all module schemas exist before starting the atomic transaction
        self::ensureModuleSchemasBeforeRestore();

        // Take an automatic local pre-restore safety snapshot (non-blocking if directory unwritable)
        try {
            self::createPortableBackup($companyId, $actingUserId);
        } catch (\Throwable $e) {
            error_log('Pre-restore safety backup warning: ' . $e->getMessage());
        }

        $db = Database::getInstance();
        $tablesData = $data['tables'];

        $summary = $db->transaction(function (Database $db) use ($companyId, $actingUserId, $tablesData): array {
            $pdo = $db->getConnection();
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

            $idMap = [];
            $restoredCounts = [];

            try {
                // 1. Snapshot protected local settings (e.g., Offline Barcode License keys) before cleaning
                $preservedSettings = [];
                if (self::tableExists($db, 'company_settings')) {
                    $pPlaceholders = [];
                    $pParams = ['cid' => $companyId];
                    foreach (self::PROTECTED_SETTING_KEYS as $i => $pk) {
                        $pPlaceholders[] = ":pk{$i}";
                        $pParams["pk{$i}"] = $pk;
                    }
                    $preservedSettings = $db->fetchAll(
                        "SELECT `setting_key`, `setting_value` FROM `company_settings` WHERE `company_id` = :cid AND `setting_key` IN (" . implode(',', $pPlaceholders) . ")",
                        $pParams
                    );
                }

                // Cache valid system-level account_groups & units (company_id IS NULL) on target DB
                $systemAccountGroupIds = [];
                if (self::tableExists($db, 'account_groups')) {
                    foreach ($db->fetchAll("SELECT `id` FROM `account_groups` WHERE `company_id` IS NULL") as $gr) {
                        $systemAccountGroupIds[(int)$gr['id']] = true;
                    }
                }
                $systemUnitIds = [];
                if (self::tableExists($db, 'units')) {
                    foreach ($db->fetchAll("SELECT `id` FROM `units` WHERE `company_id` IS NULL") as $ur) {
                        $systemUnitIds[(int)$ur['id']] = true;
                    }
                }

                // 2. Clean existing company-scoped business tables in reverse dependency order
                foreach (array_reverse(self::$tenantTables) as $tbl) {
                    if ($tbl === 'companies' || !self::tableExists($db, $tbl) || !self::tableHasColumn($db, $tbl, 'company_id')) {
                        continue;
                    }
                    $db->execute("DELETE FROM `{$tbl}` WHERE `company_id` = :cid", ['cid' => $companyId]);
                }

                // 3. Update safe company profile fields on target `companies` row (never changes id/owner/status)
                if (!empty($tablesData['companies'][0]) && is_array($tablesData['companies'][0])) {
                    $srcComp = $tablesData['companies'][0];
                    $targetCols = self::getTableColumns($db, 'companies');
                    $sets = [];
                    $params = ['cid' => $companyId];
                    foreach (self::COMPANY_PROFILE_COLUMNS as $col) {
                        if (array_key_exists($col, $srcComp) && array_key_exists($col, $targetCols)) {
                            $sets[] = "`{$col}` = :{$col}";
                            $params[$col] = $srcComp[$col];
                        }
                    }
                    if (!empty($sets)) {
                        $db->execute("UPDATE `companies` SET " . implode(', ', $sets) . " WHERE `id` = :cid", $params);
                    }
                }

                // 4. Insert all child tables in strict parent -> child order with complete ID & FK remapping
                foreach (self::$tenantTables as $tbl) {
                    if ($tbl === 'companies' || empty($tablesData[$tbl]) || !is_array($tablesData[$tbl]) || !self::tableExists($db, $tbl)) {
                        continue;
                    }

                    $targetCols = self::getTableColumns($db, $tbl);
                    $hasAutoIncId = isset($targetCols['id']) && stripos($targetCols['id'], 'auto_increment') !== false;
                    $fkRules = self::FK_REMAP_RULES[$tbl] ?? [];
                    $idMap[$tbl] = [];
                    $inserted = 0;

                    foreach ($tablesData[$tbl] as $srcRow) {
                        if (!is_array($srcRow)) {
                            continue;
                        }

                        // Skip protected local license settings if present in an older backup
                        if ($tbl === 'company_settings' && in_array((string)($srcRow['setting_key'] ?? ''), self::PROTECTED_SETTING_KEYS, true)) {
                            continue;
                        }
                        // Skip system-level account_groups / units (company_id IS NULL) if ever included
                        if (in_array($tbl, ['account_groups', 'units'], true) && empty($srcRow['company_id'])) {
                            continue;
                        }

                        $oldId = isset($srcRow['id']) ? (int)$srcRow['id'] : null;
                        $row = [];

                        foreach ($srcRow as $col => $val) {
                            if (!array_key_exists($col, $targetCols)) {
                                continue; // Safely ignore columns not present on target schema
                            }
                            if ($col === 'id' && $hasAutoIncId) {
                                continue; // Let target DB assign collision-free auto-increment ID!
                            }
                            $row[$col] = $val;
                        }

                        if (array_key_exists('company_id', $targetCols)) {
                            $row['company_id'] = $companyId;
                        }

                        // Map actor/user FK columns to currently logged-in user (prevents cross-DB user_id mismatch)
                        foreach (self::USER_ACTOR_COLUMNS as $uCol) {
                            if (array_key_exists($uCol, $row) && $row[$uCol] !== null && $row[$uCol] !== '') {
                                $row[$uCol] = $actingUserId > 0 ? $actingUserId : null;
                            }
                        }

                        // Remap explicit foreign keys using `$idMap`
                        foreach ($fkRules as $fkCol => $refTbl) {
                            if (!array_key_exists($fkCol, $row) || $row[$fkCol] === null || $row[$fkCol] === '') {
                                continue;
                            }
                            $oldRefId = (int)$row[$fkCol];
                            if ($oldRefId <= 0) {
                                continue;
                            }
                            if (isset($idMap[$refTbl][$oldRefId])) {
                                $row[$fkCol] = $idMap[$refTbl][$oldRefId];
                            } elseif ($refTbl === 'account_groups') {
                                $row[$fkCol] = isset($systemAccountGroupIds[$oldRefId]) ? $oldRefId : 1;
                            } elseif ($refTbl === 'units') {
                                $row[$fkCol] = isset($systemUnitIds[$oldRefId]) ? $oldRefId : 1;
                            }
                        }

                        // Polymorphic remapping for `ledger_entries.voucher_id`
                        if ($tbl === 'ledger_entries' && !empty($row['voucher_id'])) {
                            $vType = strtolower(trim((string)($row['voucher_type'] ?? '')));
                            $vMapTbl = match ($vType) {
                                'sale' => 'sales',
                                'purchase' => 'purchases',
                                'sales_return' => 'sales_returns',
                                'purchase_return' => 'purchase_returns',
                                'receipt' => 'receipts',
                                'payment' => 'payments',
                                'journal' => 'journals',
                                'opening' => 'opening_stock_entries',
                                default => null,
                            };
                            $oldVid = (int)$row['voucher_id'];
                            if ($vMapTbl !== null && isset($idMap[$vMapTbl][$oldVid])) {
                                $row['voucher_id'] = $idMap[$vMapTbl][$oldVid];
                            }
                        }

                        // Polymorphic remapping for `stock_movements.transaction_id` & `transaction_item_id`
                        if ($tbl === 'stock_movements') {
                            $tType = strtolower(trim((string)($row['transaction_type'] ?? '')));
                            [$tParentTbl, $tItemTbl] = match ($tType) {
                                'sale' => ['sales', 'sales_items'],
                                'purchase' => ['purchases', 'purchase_items'],
                                'sales_return' => ['sales_returns', 'sales_return_items'],
                                'purchase_return' => ['purchase_returns', 'purchase_return_items'],
                                'opening' => ['opening_stock_entries', 'opening_stock_entry_items'],
                                default => [null, null],
                            };
                            if (!empty($row['transaction_id']) && $tParentTbl !== null) {
                                $oldTid = (int)$row['transaction_id'];
                                if (isset($idMap[$tParentTbl][$oldTid])) {
                                    $row['transaction_id'] = $idMap[$tParentTbl][$oldTid];
                                }
                            }
                            if (!empty($row['transaction_item_id']) && $tItemTbl !== null) {
                                $oldTiid = (int)$row['transaction_item_id'];
                                if (isset($idMap[$tItemTbl][$oldTiid])) {
                                    $row['transaction_item_id'] = $idMap[$tItemTbl][$oldTiid];
                                }
                            }
                        }

                        if (empty($row)) {
                            continue;
                        }

                        $fields = array_keys($row);
                        $placeholders = array_map(static fn($f) => ":{$f}", $fields);
                        $sql = "INSERT INTO `{$tbl}` (`" . implode('`, `', $fields) . "`) VALUES (" . implode(', ', $placeholders) . ")";
                        $db->execute($sql, $row);
                        $inserted++;

                        if ($hasAutoIncId && $oldId !== null && $oldId > 0) {
                            $idMap[$tbl][$oldId] = (int)$db->lastInsertId();
                        }
                    }

                    $restoredCounts[$tbl] = $inserted;
                }

                // 5. Re-apply preserved local Offline license settings so restoring never wipes paid local licenses
                foreach ($preservedSettings as $ps) {
                    $db->execute(
                        "INSERT INTO `company_settings` (`company_id`, `setting_key`, `setting_value`, `created_at`, `updated_at`)
                         VALUES (:cid, :sk, :sv, NOW(), NOW())
                         ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = NOW()",
                        ['cid' => $companyId, 'sk' => $ps['setting_key'], 'sv' => $ps['setting_value']]
                    );
                }

                // 6. Ensure at least one Financial Year exists for this company
                $activeFy = $db->fetchOne(
                    "SELECT * FROM `financial_years` WHERE `company_id` = :cid ORDER BY `is_current` DESC, `end_date` DESC, `id` DESC LIMIT 1",
                    ['cid' => $companyId]
                );
                if (!$activeFy) {
                    $curMonth = (int)date('n');
                    $fyStartYear = ($curMonth >= 4) ? (int)date('Y') : ((int)date('Y') - 1);
                    $fyEndYear = $fyStartYear + 1;
                    $fyName = "{$fyStartYear}-{$fyEndYear}";
                    $db->execute(
                        "INSERT INTO `financial_years` (`company_id`, `fy_name`, `start_date`, `end_date`, `is_current`, `is_closed`)
                         VALUES (:cid, :name, :sd, :ed, 1, 0)",
                        ['cid' => $companyId, 'name' => $fyName, 'sd' => "{$fyStartYear}-04-01", 'ed' => "{$fyEndYear}-03-31"]
                    );
                    $activeFy = $db->fetchOne("SELECT * FROM `financial_years` WHERE `id` = :id", ['id' => (int)$db->lastInsertId()]);
                }
            } finally {
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            }

            return [
                'restored' => true,
                'counts' => $restoredCounts,
                'total_rows' => array_sum($restoredCounts),
                'active_fy' => $activeFy,
            ];
        });

        // Restore embedded company logo file if bundled
        if (!empty($data['embedded_files']) && is_array($data['embedded_files'])) {
            $publicRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public';
            foreach ($data['embedded_files'] as $ef) {
                $rel = ltrim((string)($ef['relative_path'] ?? ''), '/\\');
                if ($rel === '' || str_contains($rel, '..') || !str_starts_with($rel, 'uploads/')) {
                    continue;
                }
                $raw = base64_decode((string)($ef['content_b64'] ?? ''), true);
                if ($raw === false || (!empty($ef['sha256']) && hash('sha256', $raw) !== (string)$ef['sha256'])) {
                    continue;
                }
                $dest = $publicRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                $destDir = dirname($dest);
                if (!is_dir($destDir)) {
                    @mkdir($destDir, 0775, true);
                }
                @file_put_contents($dest, $raw, LOCK_EX);
            }
        }

        // Refresh active Session context (Company Profile + Active Financial Year) so restored data shows immediately!
        if (Session::getCompanyId() === $companyId) {
            $freshComp = $db->fetchOne("SELECT * FROM `companies` WHERE `id` = :id LIMIT 1", ['id' => $companyId]);
            if ($freshComp) {
                Session::setTenant($freshComp, $summary['active_fy'] ?? null);
            }
        }

        GlobalSettingsService::clearCache($companyId);
        BarcodeLicenseService::clearCache($companyId);

        return $summary;
    }

    /**
     * List recent backups created for this company.
     */
    public static function listRecentBackups(int $companyId, int $limit = 15): array
    {
        $db = Database::getInstance();
        if (!self::tableExists($db, 'backups')) {
            return [];
        }
        return $db->fetchAll(
            "SELECT * FROM `backups` WHERE `company_id` = :cid ORDER BY `id` DESC LIMIT " . max(1, min(50, $limit)),
            ['cid' => $companyId]
        );
    }

    /**
     * Offline Server Encrypted Archive compatibility wrapper (used by CloudMigrationService).
     */
    public static function createEncryptedBackup(
        int $companyId,
        int $userId,
        string $backupType = 'manual',
        ?string $passphrase = null,
        bool $includeUploads = true,
        string $notes = ''
    ): array {
        if (!class_exists('\App\Core\DeploymentContainer') || !class_exists('\App\Services\CryptoArchiveService')) {
            return self::createPortableBackup($companyId, $userId);
        }

        $backupStorage = \App\Core\DeploymentContainer::backupStorage();
        if (!$backupStorage->isServerAuthorized()) {
            throw new RuntimeException('Backup creation is allowed only on the MYSLIP Server (not on LAN client machines).');
        }

        $portable = self::createPortableBackup($companyId, $userId);
        $rawJson = (string)file_get_contents($portable['file_path']);
        $innerData = json_decode($rawJson, true) ?: [];
        $innerData['backup_type'] = $backupType;

        $envelope = json_encode([
            'manifest_version' => 2,
            'payload_sha256' => hash('sha256', (string)json_encode($innerData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'payload' => $innerData,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $encryptedBytes = \App\Services\CryptoArchiveService::encrypt((string)$envelope, $passphrase);
        $prefix = ($backupType === 'pre_restore') ? 'prerestore' : 'backup';
        $fileName = sprintf('%s_comp_%d_%s.myslip-backup.enc', $prefix, $companyId, date('Ymd_His'));
        $savedPath = $backupStorage->saveArchive($fileName, $encryptedBytes);

        return [
            'file_name' => $fileName,
            'path' => $savedPath,
            'file_size' => strlen($encryptedBytes),
            'sha256' => hash('sha256', $encryptedBytes),
            'row_counts' => $portable['row_counts'] ?? [],
        ];
    }

    public static function verifyEncryptedArchive(string $binaryData, ?string $passphrase = null): array
    {
        if (!class_exists('\App\Services\CryptoArchiveService')) {
            throw new RuntimeException('Encrypted archive verification is only available on Offline Server.');
        }
        $plaintext = \App\Services\CryptoArchiveService::decrypt($binaryData, $passphrase);
        $envelope = json_decode($plaintext, true);
        if (!is_array($envelope) || empty($envelope['payload']['tables']) || empty($envelope['payload_sha256'])) {
            throw new RuntimeException('Backup manifest structure is invalid.');
        }
        $recomputed = hash('sha256', (string)json_encode($envelope['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if (!hash_equals((string)$envelope['payload_sha256'], $recomputed)) {
            throw new RuntimeException('Backup integrity verification failed: SHA-256 checksum mismatch.');
        }
        return [
            'valid' => true,
            'payload' => $envelope['payload'],
            'row_counts' => $envelope['payload']['row_counts'] ?? [],
        ];
    }

    public static function exportToUsb(string $fileName, string $usbDirectory): string
    {
        if (!class_exists('\App\Core\DeploymentContainer')) {
            throw new RuntimeException('USB export is only available in Myslip Offline Edition.');
        }
        return \App\Core\DeploymentContainer::backupStorage()->exportToExternalPath($fileName, $usbDirectory);
    }
}
