<?php
namespace App\Services;

use App\Core\Database;

/**
 * Idempotent Runtime Schema & RBAC Migration Service for Financial Year Closing
 * and Opening Balance Management (Shared across Cloud, Offline Standalone & Offline LAN).
 *
 * - Never executes DDL inside an active DB transaction.
 * - Safe to invoke repeatedly; executes at most once per PHP process.
 * - Non-destructively backfills `financial_years.status`, `stock_movements.item_barcode_id/barcode`,
 *   and `receipt_allocations.receipt_fy_id` / `payment_allocations.payment_fy_id`.
 */
class FinancialYearMigrationService
{
    private static bool $ensured = false;

    public static function ensureSchemaAndPermissions(): void
    {
        if (self::$ensured) {
            return;
        }

        try {
            $db = Database::getInstance();
            if ($db->getConnection()->inTransaction()) {
                return;
            }

            self::ensureFinancialYearsColumns($db);
            self::ensureStockMovementsColumns($db);
            self::ensureLedgerEntriesEnum($db);
            self::ensureAllocationFyColumns($db);
            self::ensureItemBarcodesColumns($db);
            self::ensureNewTables($db);
            self::ensurePermissions($db);
            self::runSafeBackfills($db);

            self::$ensured = true;
        } catch (\Throwable $e) {
            error_log('FinancialYearMigrationService warning: ' . $e->getMessage());
        }
    }

    public static function resetRuntimeCache(): void
    {
        self::$ensured = false;
    }

    private static function columnExists(Database $db, string $table, string $column): bool
    {
        $cnt = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND COLUMN_NAME = :col",
            ['tbl' => $table, 'col' => $column]
        );
        return $cnt > 0;
    }

    private static function indexExists(Database $db, string $table, string $indexName): bool
    {
        $cnt = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND INDEX_NAME = :idx",
            ['tbl' => $table, 'idx' => $indexName]
        );
        return $cnt > 0;
    }

    private static function tableExists(Database $db, string $table): bool
    {
        $cnt = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl",
            ['tbl' => $table]
        );
        return $cnt > 0;
    }

    private static function ensureFinancialYearsColumns(Database $db): void
    {
        $adds = [
            'previous_fy_id' => "ADD COLUMN `previous_fy_id` INT UNSIGNED NULL DEFAULT NULL AFTER `company_id`",
            'status' => "ADD COLUMN `status` ENUM('active', 'provisional_open', 'closing_in_progress', 'closed', 'reopened') NOT NULL DEFAULT 'active' AFTER `is_closed`",
            'opening_status' => "ADD COLUMN `opening_status` ENUM('initial', 'provisional', 'reconciliation_required', 'finalized') NOT NULL DEFAULT 'initial' AFTER `status`",
            'active_opening_version' => "ADD COLUMN `active_opening_version` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `opening_status`",
            'net_profit_loss' => "ADD COLUMN `net_profit_loss` DECIMAL(15,2) NULL DEFAULT NULL AFTER `active_opening_version`",
            'profit_transfer_account_id' => "ADD COLUMN `profit_transfer_account_id` INT UNSIGNED NULL DEFAULT NULL AFTER `net_profit_loss`",
            'closing_journal_id' => "ADD COLUMN `closing_journal_id` INT UNSIGNED NULL DEFAULT NULL AFTER `profit_transfer_account_id`",
            'closed_at' => "ADD COLUMN `closed_at` DATETIME NULL DEFAULT NULL AFTER `closing_journal_id`",
            'closed_by' => "ADD COLUMN `closed_by` INT UNSIGNED NULL DEFAULT NULL AFTER `closed_at`",
            'reopened_at' => "ADD COLUMN `reopened_at` DATETIME NULL DEFAULT NULL AFTER `closed_by`",
            'reopened_by' => "ADD COLUMN `reopened_by` INT UNSIGNED NULL DEFAULT NULL AFTER `reopened_at`",
            'reopen_reason' => "ADD COLUMN `reopen_reason` TEXT NULL AFTER `reopened_by`",
        ];

        $needsSyncStatus = false;
        foreach ($adds as $col => $ddl) {
            if (!self::columnExists($db, 'financial_years', $col)) {
                $db->execute("ALTER TABLE `financial_years` {$ddl}");
                if ($col === 'status') {
                    $needsSyncStatus = true;
                }
            }
        }

        if ($needsSyncStatus) {
            $db->execute("UPDATE `financial_years` SET `status` = 'closed' WHERE `is_closed` = 1");
        }

        if (!self::indexExists($db, 'financial_years', 'uk_fy_comp_dates')) {
            try {
                $db->execute("ALTER TABLE `financial_years` ADD UNIQUE KEY `uk_fy_comp_dates` (`company_id`, `start_date`, `end_date`)");
            } catch (\Throwable $e) {
                // Legacy duplicate date rows if any — keep non-fatal
            }
        }
        if (!self::indexExists($db, 'financial_years', 'idx_fy_prev')) {
            try {
                $db->execute("CREATE INDEX `idx_fy_prev` ON `financial_years` (`company_id`, `previous_fy_id`)");
            } catch (\Throwable $e) {}
        }
    }

    private static function ensureStockMovementsColumns(Database $db): void
    {
        if (!self::columnExists($db, 'stock_movements', 'item_barcode_id')) {
            $db->execute("ALTER TABLE `stock_movements` ADD COLUMN `item_barcode_id` INT UNSIGNED NULL DEFAULT NULL AFTER `item_id`");
        }
        if (!self::columnExists($db, 'stock_movements', 'barcode')) {
            $db->execute("ALTER TABLE `stock_movements` ADD COLUMN `barcode` VARCHAR(100) NULL DEFAULT NULL AFTER `item_barcode_id`");
        }
        if (!self::columnExists($db, 'stock_movements', 'warehouse_id')) {
            $db->execute("ALTER TABLE `stock_movements` ADD COLUMN `warehouse_id` INT UNSIGNED NULL DEFAULT NULL AFTER `barcode`");
        }
        if (!self::indexExists($db, 'stock_movements', 'idx_sm_comp_fy_item_bc')) {
            try {
                $db->execute("CREATE INDEX `idx_sm_comp_fy_item_bc` ON `stock_movements` (`company_id`, `financial_year_id`, `item_id`, `item_barcode_id`)");
            } catch (\Throwable $e) {}
        }
    }

    private static function ensureLedgerEntriesEnum(Database $db): void
    {
        $col = $db->fetchOne("SHOW COLUMNS FROM `ledger_entries` LIKE 'voucher_type'");
        $typeStr = strtolower((string)($col['Type'] ?? ''));
        if ($typeStr !== '' && !str_contains($typeStr, 'fy_closing')) {
            $db->execute(
                "ALTER TABLE `ledger_entries` MODIFY COLUMN `voucher_type` ENUM('opening', 'sale', 'purchase', 'sales_return', 'purchase_return', 'receipt', 'payment', 'journal', 'fy_closing') NOT NULL"
            );
        }
        if (!self::indexExists($db, 'ledger_entries', 'idx_le_comp_fy_acc_dt')) {
            try {
                $db->execute("CREATE INDEX `idx_le_comp_fy_acc_dt` ON `ledger_entries` (`company_id`, `financial_year_id`, `account_id`, `voucher_date`, `is_cancelled`)");
            } catch (\Throwable $e) {}
        }
    }

    private static function ensureAllocationFyColumns(Database $db): void
    {
        if (self::tableExists($db, 'receipt_allocations') && !self::columnExists($db, 'receipt_allocations', 'receipt_fy_id')) {
            $db->execute("ALTER TABLE `receipt_allocations` ADD COLUMN `receipt_fy_id` INT UNSIGNED NULL DEFAULT NULL AFTER `receipt_id`");
            try {
                $db->execute("CREATE INDEX `idx_ra_fy` ON `receipt_allocations` (`company_id`, `receipt_fy_id`, `sale_id`)");
            } catch (\Throwable $e) {}
        }
        if (self::tableExists($db, 'payment_allocations') && !self::columnExists($db, 'payment_allocations', 'payment_fy_id')) {
            $db->execute("ALTER TABLE `payment_allocations` ADD COLUMN `payment_fy_id` INT UNSIGNED NULL DEFAULT NULL AFTER `payment_id`");
            try {
                $db->execute("CREATE INDEX `idx_pa_fy` ON `payment_allocations` (`company_id`, `payment_fy_id`, `purchase_id`)");
            } catch (\Throwable $e) {}
        }
    }

    private static function ensureItemBarcodesColumns(Database $db): void
    {
        if (!self::tableExists($db, 'item_barcodes')) {
            return;
        }
        if (!self::columnExists($db, 'item_barcodes', 'financial_year_id')) {
            $db->execute("ALTER TABLE `item_barcodes` ADD COLUMN `financial_year_id` INT UNSIGNED NULL DEFAULT NULL AFTER `company_id`");
        }
        if (!self::columnExists($db, 'item_barcodes', 'initial_qty')) {
            $db->execute("ALTER TABLE `item_barcodes` ADD COLUMN `initial_qty` DECIMAL(15,3) NULL DEFAULT NULL AFTER `mrp`");
        }
    }

    private static function ensureNewTables(Database $db): void
    {
        $db->execute(
            "CREATE TABLE IF NOT EXISTS `fy_opening_snapshots` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `company_id` INT UNSIGNED NOT NULL,
                `financial_year_id` INT UNSIGNED NOT NULL,
                `source_fy_id` INT UNSIGNED NULL DEFAULT NULL,
                `version_no` INT UNSIGNED NOT NULL DEFAULT 1,
                `snapshot_type` ENUM('initial', 'provisional', 'reconciled', 'final') NOT NULL DEFAULT 'provisional',
                `status` ENUM('active', 'superseded') NOT NULL DEFAULT 'active',
                `total_opening_dr` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `total_opening_cr` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `total_receivable_opening` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `total_payable_opening` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `total_stock_qty` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
                `total_stock_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `source_profit_loss` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `trigger_reason` VARCHAR(255) NULL DEFAULT NULL,
                `created_by` INT UNSIGNED NULL DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_fy_snap_ver` (`company_id`, `financial_year_id`, `version_no`),
                INDEX `idx_fy_snap_active` (`company_id`, `financial_year_id`, `status`),
                CONSTRAINT `fk_fysnap_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_fysnap_fy` FOREIGN KEY (`financial_year_id`) REFERENCES `financial_years` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->execute(
            "CREATE TABLE IF NOT EXISTS `fy_opening_balances` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `company_id` INT UNSIGNED NOT NULL,
                `financial_year_id` INT UNSIGNED NOT NULL,
                `snapshot_id` INT UNSIGNED NOT NULL,
                `account_id` INT UNSIGNED NOT NULL,
                `account_category` ENUM('assets', 'liabilities', 'capital', 'income', 'expenses') NOT NULL,
                `opening_debit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `opening_credit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `net_signed_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `source_closing_balance` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `delta_from_prev_version` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_fyob_snap_acc` (`snapshot_id`, `account_id`),
                INDEX `idx_fyob_comp_fy_acc` (`company_id`, `financial_year_id`, `account_id`),
                CONSTRAINT `fk_fyob_snap` FOREIGN KEY (`snapshot_id`) REFERENCES `fy_opening_snapshots` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_fyob_acc` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->execute(
            "CREATE TABLE IF NOT EXISTS `fy_opening_outstandings` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `company_id` INT UNSIGNED NOT NULL,
                `financial_year_id` INT UNSIGNED NOT NULL,
                `snapshot_id` INT UNSIGNED NOT NULL,
                `party_type` ENUM('customer', 'vendor') NOT NULL,
                `party_id` INT UNSIGNED NOT NULL,
                `account_id` INT UNSIGNED NULL DEFAULT NULL,
                `reference_type` ENUM('sale', 'purchase', 'sales_return', 'purchase_return', 'party_opening', 'unallocated_advance') NOT NULL,
                `reference_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `origin_fy_id` INT UNSIGNED NULL DEFAULT NULL,
                `original_voucher_number` VARCHAR(80) NOT NULL DEFAULT '',
                `original_voucher_date` DATE NULL DEFAULT NULL,
                `due_date` DATE NULL DEFAULT NULL,
                `original_voucher_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `settled_before_fy_start` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `opening_outstanding_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `delta_from_prev_version` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_fyoo_snap_party` (`company_id`, `financial_year_id`, `snapshot_id`, `party_type`, `party_id`),
                INDEX `idx_fyoo_ref` (`company_id`, `reference_type`, `reference_id`),
                CONSTRAINT `fk_fyoo_snap` FOREIGN KEY (`snapshot_id`) REFERENCES `fy_opening_snapshots` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->execute(
            "CREATE TABLE IF NOT EXISTS `fy_opening_stock_batches` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `company_id` INT UNSIGNED NOT NULL,
                `financial_year_id` INT UNSIGNED NOT NULL,
                `snapshot_id` INT UNSIGNED NOT NULL,
                `item_id` INT UNSIGNED NOT NULL,
                `item_barcode_id` INT UNSIGNED NULL DEFAULT NULL,
                `barcode` VARCHAR(100) NULL DEFAULT NULL,
                `origin_fy_id` INT UNSIGNED NULL DEFAULT NULL,
                `purchase_id` INT UNSIGNED NULL DEFAULT NULL,
                `purchase_item_id` INT UNSIGNED NULL DEFAULT NULL,
                `warehouse_id` INT UNSIGNED NULL DEFAULT NULL,
                `opening_qty` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
                `cost_rate` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `valuation_method` ENUM('batch_cost', 'wac') NOT NULL DEFAULT 'wac',
                `opening_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `selling_rate` DECIMAL(15,2) NULL DEFAULT NULL,
                `mrp` DECIMAL(15,2) NULL DEFAULT NULL,
                `delta_qty_from_prev_version` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
                `delta_val_from_prev_version` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_fyosb_snap_item` (`company_id`, `financial_year_id`, `snapshot_id`, `item_id`),
                INDEX `idx_fyosb_barcode` (`company_id`, `financial_year_id`, `barcode`),
                CONSTRAINT `fk_fyosb_snap` FOREIGN KEY (`snapshot_id`) REFERENCES `fy_opening_snapshots` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_fyosb_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->execute(
            "CREATE TABLE IF NOT EXISTS `fy_reconciliation_adjustments` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `company_id` INT UNSIGNED NOT NULL,
                `source_fy_id` INT UNSIGNED NOT NULL,
                `target_fy_id` INT UNSIGNED NOT NULL,
                `from_snapshot_id` INT UNSIGNED NULL DEFAULT NULL,
                `to_snapshot_id` INT UNSIGNED NOT NULL,
                `domain` ENUM('ledger', 'receivable', 'payable', 'stock_batch', 'gst', 'profit_loss') NOT NULL,
                `entity_type` VARCHAR(50) NOT NULL,
                `entity_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `entity_label` VARCHAR(200) NOT NULL DEFAULT '',
                `source_voucher_type` VARCHAR(50) NULL DEFAULT NULL,
                `source_voucher_id` INT UNSIGNED NULL DEFAULT NULL,
                `previous_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `new_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `delta_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `previous_qty` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
                `new_qty` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
                `delta_qty` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
                `impact_severity` ENUM('info', 'warning', 'conflict') NOT NULL DEFAULT 'info',
                `impact_note` TEXT NULL,
                `resolved_status` ENUM('auto_applied', 'needs_review', 'resolved') NOT NULL DEFAULT 'auto_applied',
                `created_by` INT UNSIGNED NULL DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_fyra_target_snap` (`company_id`, `target_fy_id`, `to_snapshot_id`),
                INDEX `idx_fyra_severity` (`company_id`, `target_fy_id`, `impact_severity`),
                CONSTRAINT `fk_fyra_to_snap` FOREIGN KEY (`to_snapshot_id`) REFERENCES `fy_opening_snapshots` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->execute(
            "CREATE TABLE IF NOT EXISTS `fy_audit_events` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `company_id` INT UNSIGNED NOT NULL,
                `financial_year_id` INT UNSIGNED NOT NULL,
                `event_type` VARCHAR(60) NOT NULL,
                `actor_user_id` INT UNSIGNED NULL DEFAULT NULL,
                `reason` TEXT NULL,
                `before_state_json` LONGTEXT NULL,
                `after_state_json` LONGTEXT NULL,
                `checksum_sha256` VARCHAR(64) NOT NULL,
                `ip_address` VARCHAR(50) NULL DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_fyae_comp_fy` (`company_id`, `financial_year_id`, `created_at`),
                CONSTRAINT `fk_fyae_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    private static function ensurePermissions(Database $db): void
    {
        if (!self::tableExists($db, 'permissions') || !self::columnExists($db, 'permissions', 'perm_key')) {
            return;
        }

        $perms = [
            ['fy.view',       'view',       'View Financial Years',           'View financial years list, opening snapshots, and status', 0, 840],
            ['fy.switch',     'switch',     'Switch Financial Year',          'Switch active workspace between permitted financial years', 0, 841],
            ['fy.create',     'create',     'Create Financial Year',          'Create new financial years and initialize opening balances', 1, 842],
            ['fy.reconcile',  'reconcile',  'Reconcile Opening Balances',     'Sync and reconcile provisional opening balances after prior-year edits', 1, 843],
            ['fy.close',      'close',      'Close Financial Year',           'Run year-end pre-close checks, post closing journal, and lock financial year', 1, 844],
            ['fy.reopen',     'reopen',     'Reopen Closed Financial Year',   'Reopen a locked financial year for authorized audit adjustments', 1, 845],
            ['fy.view_audit', 'view_audit', 'View Financial Year Audit Log',  'Inspect financial year closing, reopen, and snapshot reconciliation history', 0, 846],
        ];

        $existingCount = (int)$db->fetchValue("SELECT COUNT(*) FROM `permissions` WHERE `module` = 'financial_year'");
        foreach ($perms as $p) {
            $db->execute(
                "INSERT IGNORE INTO `permissions` (`perm_key`, `module`, `module_label`, `action`, `display_name`, `description`, `is_sensitive`, `sort_order`)
                 VALUES (:pkey, 'financial_year', 'Financial Years', :act, :dname, :descr, :sens, :ord)",
                ['pkey' => $p[0], 'act' => $p[1], 'dname' => $p[2], 'descr' => $p[3], 'sens' => $p[4], 'ord' => $p[5]]
            );
        }

        // Grant all FY permissions to company_admin / protected roles
        $db->execute(
            "INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
             SELECT r.id, p.id FROM `roles` r
             JOIN `permissions` p ON p.module = 'financial_year'
             WHERE r.slug = 'company_admin' OR r.is_protected = 1"
        );

        // Grant fy.view and fy.switch to all non-admin roles so team members can switch within their allowed FYs
        $db->execute(
            "INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
             SELECT r.id, p.id FROM `roles` r
             JOIN `permissions` p ON p.perm_key IN ('fy.view', 'fy.switch')"
        );

        $afterCount = (int)$db->fetchValue("SELECT COUNT(*) FROM `permissions` WHERE `module` = 'financial_year'");
        if ($afterCount > $existingCount) {
            try {
                $db->execute("UPDATE `company_users` SET `permission_version` = `permission_version` + 1");
                PermissionService::clearCache();
            } catch (\Throwable $e) {}
        }
    }

    /**
     * Non-destructive backfill of existing operational rows for FY traceability.
     */
    private static function runSafeBackfills(Database $db): void
    {
        // 1. Backfill receipt_allocations.receipt_fy_id & payment_allocations.payment_fy_id where NULL
        try {
            $db->execute(
                "UPDATE `receipt_allocations` ra
                 JOIN `receipts` r ON ra.receipt_id = r.id
                 SET ra.receipt_fy_id = r.financial_year_id
                 WHERE ra.receipt_fy_id IS NULL"
            );
            $db->execute(
                "UPDATE `payment_allocations` pa
                 JOIN `payments` p ON pa.payment_id = p.id
                 SET pa.payment_fy_id = p.financial_year_id
                 WHERE pa.payment_fy_id IS NULL"
            );
        } catch (\Throwable $e) {}

        // 2. Backfill item_barcodes.financial_year_id & initial_qty from purchases / purchase_items
        if (self::tableExists($db, 'item_barcodes')) {
            try {
                $db->execute(
                    "UPDATE `item_barcodes` ib
                     JOIN `purchases` p ON ib.purchase_id = p.id
                     LEFT JOIN `purchase_items` pi ON ib.purchase_item_id = pi.id
                     SET ib.financial_year_id = COALESCE(ib.financial_year_id, p.financial_year_id),
                         ib.initial_qty = COALESCE(ib.initial_qty, pi.quantity)
                     WHERE ib.financial_year_id IS NULL OR ib.initial_qty IS NULL"
                );
            } catch (\Throwable $e) {}

            // 3. Backfill stock_movements.item_barcode_id & barcode for purchase movements
            try {
                if (self::columnExists($db, 'purchase_items', 'barcode')) {
                    $db->execute(
                        "UPDATE `stock_movements` sm
                         JOIN `purchase_items` pi ON sm.transaction_type = 'purchase' AND sm.transaction_item_id = pi.id
                         LEFT JOIN `item_barcodes` ib ON ib.purchase_item_id = pi.id AND ib.company_id = sm.company_id
                         SET sm.item_barcode_id = COALESCE(sm.item_barcode_id, ib.id),
                             sm.barcode = COALESCE(NULLIF(sm.barcode, ''), NULLIF(pi.barcode, ''), ib.barcode)
                         WHERE sm.transaction_type = 'purchase'
                           AND (sm.item_barcode_id IS NULL OR sm.barcode IS NULL)
                           AND (pi.barcode IS NOT NULL OR ib.id IS NOT NULL)"
                    );
                }
            } catch (\Throwable $e) {}

            // 4. Backfill stock_movements.barcode & item_barcode_id for sale movements
            try {
                $db->execute(
                    "UPDATE `stock_movements` sm
                     JOIN `sales_items` si ON sm.transaction_type = 'sale' AND sm.transaction_item_id = si.id
                     LEFT JOIN `item_barcodes` ib ON ib.company_id = sm.company_id
                        AND ib.item_id = sm.item_id
                        AND LOWER(TRIM(ib.barcode)) = LOWER(TRIM(si.barcode))
                     SET sm.barcode = COALESCE(NULLIF(sm.barcode, ''), NULLIF(si.barcode, '')),
                         sm.item_barcode_id = COALESCE(sm.item_barcode_id, ib.id)
                     WHERE sm.transaction_type = 'sale'
                       AND si.barcode IS NOT NULL AND TRIM(si.barcode) != ''
                       AND (sm.barcode IS NULL OR sm.item_barcode_id IS NULL)"
                );
            } catch (\Throwable $e) {}
        }
    }
}
