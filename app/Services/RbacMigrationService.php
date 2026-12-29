<?php
namespace App\Services;

use App\Core\Database;

/**
 * Idempotent RBAC Schema Migration & Seeder Service
 * Safe to run repeatedly on MariaDB 10.4+ and MySQL 8.0+
 */
class RbacMigrationService
{
    public static function run(): array
    {
        $db = Database::getInstance();
        $log = [];

        // 1. Alter `users`
        self::addColumnIfMissing($db, 'users', 'username', 'VARCHAR(60) NULL DEFAULT NULL AFTER `full_name`', $log);
        self::addColumnIfMissing($db, 'users', 'must_change_password', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `password_hash`', $log);
        self::addColumnIfMissing($db, 'users', 'password_changed_at', 'DATETIME NULL DEFAULT NULL AFTER `must_change_password`', $log);
        self::addIndexIfMissing($db, 'users', 'uk_users_username', 'UNIQUE KEY `uk_users_username` (`username`)', $log);

        // 2. Alter `roles`
        self::addColumnIfMissing($db, 'roles', 'slug', 'VARCHAR(60) NULL DEFAULT NULL AFTER `role_name`', $log);
        self::addColumnIfMissing($db, 'roles', 'is_protected', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_system`', $log);
        self::addColumnIfMissing($db, 'roles', 'parent_template_id', 'INT(10) UNSIGNED NULL DEFAULT NULL AFTER `is_protected`', $log);
        self::addColumnIfMissing($db, 'roles', 'updated_at', 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`', $log);

        // 3. Alter `permissions`
        self::addColumnIfMissing($db, 'permissions', 'perm_key', 'VARCHAR(100) NULL DEFAULT NULL AFTER `id`', $log);
        self::addColumnIfMissing($db, 'permissions', 'module_label', 'VARCHAR(80) NULL DEFAULT NULL AFTER `module`', $log);
        self::addColumnIfMissing($db, 'permissions', 'display_name', 'VARCHAR(120) NULL DEFAULT NULL AFTER `action`', $log);
        self::addColumnIfMissing($db, 'permissions', 'is_sensitive', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `description`', $log);
        self::addColumnIfMissing($db, 'permissions', 'sort_order', 'INT(11) NOT NULL DEFAULT 0 AFTER `is_sensitive`', $log);
        $db->execute("UPDATE `permissions` SET `perm_key` = CONCAT(`module`, '.', `action`) WHERE `perm_key` IS NULL OR `perm_key` = ''");
        self::addIndexIfMissing($db, 'permissions', 'uk_perm_key', 'UNIQUE KEY `uk_perm_key` (`perm_key`)', $log);

        // 4. Alter `company_users`
        self::addColumnIfMissing($db, 'company_users', 'is_primary_admin', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `role_id`', $log);
        self::addColumnIfMissing($db, 'company_users', 'permission_version', 'INT(10) UNSIGNED NOT NULL DEFAULT 1 AFTER `status`', $log);
        self::addColumnIfMissing($db, 'company_users', 'updated_at', 'DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`', $log);

        // Backfill primary admin flag for existing company owners
        $db->execute(
            "UPDATE `company_users` cu
             JOIN `companies` c ON c.id = cu.company_id AND c.owner_user_id = cu.user_id
             SET cu.is_primary_admin = 1
             WHERE cu.is_primary_admin = 0"
        );

        // 5. Create new RBAC tables
        $db->execute(
            "CREATE TABLE IF NOT EXISTS `company_user_roles` (
                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `company_id` INT(10) UNSIGNED NOT NULL,
                `user_id` INT(10) UNSIGNED NOT NULL,
                `role_id` INT(10) UNSIGNED NOT NULL,
                `assigned_by` INT(10) UNSIGNED NULL DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_cur_comp_user_role` (`company_id`, `user_id`, `role_id`),
                KEY `idx_cur_user` (`user_id`),
                KEY `idx_cur_role` (`role_id`),
                CONSTRAINT `fk_cur_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_cur_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_cur_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->execute(
            "INSERT IGNORE INTO `company_user_roles` (`company_id`, `user_id`, `role_id`)
             SELECT `company_id`, `user_id`, `role_id` FROM `company_users`"
        );

        $db->execute(
            "CREATE TABLE IF NOT EXISTS `user_permission_overrides` (
                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `company_id` INT(10) UNSIGNED NOT NULL,
                `user_id` INT(10) UNSIGNED NOT NULL,
                `permission_id` INT(10) UNSIGNED NOT NULL,
                `effect` ENUM('allow','deny') NOT NULL,
                `updated_by` INT(10) UNSIGNED NULL DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_upo_comp_user_perm` (`company_id`, `user_id`, `permission_id`),
                KEY `idx_upo_user` (`user_id`),
                KEY `idx_upo_perm` (`permission_id`),
                CONSTRAINT `fk_upo_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_upo_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_upo_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->execute(
            "CREATE TABLE IF NOT EXISTS `user_access_restrictions` (
                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `company_id` INT(10) UNSIGNED NOT NULL,
                `user_id` INT(10) UNSIGNED NOT NULL,
                `record_scope` ENUM('all','own') NOT NULL DEFAULT 'all',
                `max_invoice_amount` DECIMAL(15,2) NULL DEFAULT NULL,
                `max_discount_percent` DECIMAL(5,2) NULL DEFAULT NULL,
                `allowed_financial_year_ids` TEXT NULL DEFAULT NULL,
                `allowed_customer_ids` TEXT NULL DEFAULT NULL,
                `allowed_report_keys` TEXT NULL DEFAULT NULL,
                `allowed_branch_ids` TEXT NULL DEFAULT NULL,
                `allowed_warehouse_ids` TEXT NULL DEFAULT NULL,
                `updated_by` INT(10) UNSIGNED NULL DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_uar_comp_user` (`company_id`, `user_id`),
                KEY `idx_uar_user` (`user_id`),
                CONSTRAINT `fk_uar_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_uar_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->execute(
            "CREATE TABLE IF NOT EXISTS `user_sessions` (
                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `session_id` VARCHAR(128) NOT NULL,
                `user_id` INT(10) UNSIGNED NOT NULL,
                `company_id` INT(10) UNSIGNED NULL DEFAULT NULL,
                `ip_address` VARCHAR(45) NULL DEFAULT NULL,
                `user_agent` VARCHAR(255) NULL DEFAULT NULL,
                `logged_in_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `last_activity_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `revoked_at` DATETIME NULL DEFAULT NULL,
                `revoked_by` INT(10) UNSIGNED NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_us_session_id` (`session_id`),
                KEY `idx_us_user` (`user_id`),
                KEY `idx_us_company` (`company_id`),
                KEY `idx_us_revoked` (`revoked_at`),
                CONSTRAINT `fk_us_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->execute(
            "CREATE TABLE IF NOT EXISTS `user_login_history` (
                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT(10) UNSIGNED NULL DEFAULT NULL,
                `company_id` INT(10) UNSIGNED NULL DEFAULT NULL,
                `login_identifier` VARCHAR(150) NOT NULL,
                `status` ENUM('success','failed','blocked') NOT NULL DEFAULT 'success',
                `failure_reason` VARCHAR(120) NULL DEFAULT NULL,
                `ip_address` VARCHAR(45) NULL DEFAULT NULL,
                `user_agent` VARCHAR(255) NULL DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_ulh_user` (`user_id`),
                KEY `idx_ulh_company` (`company_id`),
                KEY `idx_ulh_created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // 6. Seed / Update Granular Permissions Catalog
        $permCount = self::seedPermissions($db);
        $log[] = "Permissions synced: {$permCount} total permissions.";

        // 7. Seed / Update Default Role Templates & Role-Permission Mappings
        $roleCount = self::seedDefaultRoles($db);
        $log[] = "Default system roles synced: {$roleCount} role templates.";

        // 8. Bump permission_version so any existing logged-in sessions immediately reload newly seeded permissions
        try {
            $db->execute("UPDATE `company_users` SET `permission_version` = COALESCE(`permission_version`, 1) + 1");
        } catch (\Throwable $e) {
            // Non-fatal if company_users is empty
        }

        return $log;
    }

    private static function addColumnIfMissing(Database $db, string $table, string $column, string $definition, array &$log): void
    {
        $exists = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND COLUMN_NAME = :col",
            ['tbl' => $table, 'col' => $column]
        );
        if ($exists === 0) {
            $db->execute("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            $log[] = "Added column {$table}.{$column}";
        }
    }

    private static function addIndexIfMissing(Database $db, string $table, string $indexName, string $definition, array &$log): void
    {
        $exists = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND INDEX_NAME = :idx",
            ['tbl' => $table, 'idx' => $indexName]
        );
        if ($exists === 0) {
            $db->execute("ALTER TABLE `{$table}` ADD {$definition}");
            $log[] = "Added index {$table}.{$indexName}";
        }
    }

    /**
     * Full dynamic permission catalog across every MYSLIP.IN module.
     * Preserves all 43 pre-existing (module, action) keys with zero ID disruption.
     */
    public static function getPermissionCatalog(): array
    {
        // Format: [module, module_label, action, display_name, description, is_sensitive]
        return [
            // 1. Dashboard
            ['dashboard', 'Dashboard', 'view', 'View Dashboard', 'Access the main dashboard overview', 0],
            ['dashboard', 'Dashboard', 'view_financial_kpis', 'View Financial KPIs', 'View receivables, payables, and cash/bank summary cards', 0],
            ['dashboard', 'Dashboard', 'view_profit_kpis', 'View Profit KPIs', 'View monthly gross profit and margin cards on dashboard', 1],

            // 2. Sales Invoices
            ['sales', 'Sales Invoices', 'view', 'View Sales Invoices', 'View sales invoice register and invoice details', 0],
            ['sales', 'Sales Invoices', 'create', 'Create Sales Invoices', 'Create new GST / Non-GST sales invoices', 0],
            ['sales', 'Sales Invoices', 'edit', 'Edit Sales Invoices', 'Edit existing unpaid or pending sales invoices', 0],
            ['sales', 'Sales Invoices', 'delete', 'Delete Sales Invoices', 'Permanently delete sales invoices and reverse postings', 1],
            ['sales', 'Sales Invoices', 'cancel', 'Cancel Sales Invoices', 'Cancel active sales invoices and reverse stock/ledger', 1],
            ['sales', 'Sales Invoices', 'print', 'Print Invoices', 'Open print view (A4 / A5 / Thermal) for sales invoices', 0],
            ['sales', 'Sales Invoices', 'download_pdf', 'Download PDF', 'Download or save sales invoices as PDF', 0],
            ['sales', 'Sales Invoices', 'whatsapp_share', 'Share via WhatsApp', 'Share sales invoice links and messages via WhatsApp', 0],
            ['sales', 'Sales Invoices', 'apply_discount', 'Apply Discounts', 'Apply line-item discounts on sales invoices', 0],
            ['sales', 'Sales Invoices', 'edit_paid_invoice', 'Edit Paid Invoices', 'Modify invoices that already have partial or full payment', 1],
            ['sales', 'Sales Invoices', 'approve', 'Approve Invoices', 'Approve high-value or restricted sales invoices', 1],
            ['sales', 'Sales Invoices', 'view_profit_margin', 'View Profit Margin', 'View item/invoice profit margins and COGS figures', 1],

            // 3. Purchase Bills
            ['purchases', 'Purchase Bills', 'view', 'View Purchases', 'View purchase bill register and bill details', 0],
            ['purchases', 'Purchase Bills', 'create', 'Create Purchases', 'Record new supplier purchase bills', 0],
            ['purchases', 'Purchase Bills', 'edit', 'Edit Purchases', 'Edit existing purchase bills', 0],
            ['purchases', 'Purchase Bills', 'delete', 'Delete Purchases', 'Permanently delete purchase bills and reverse postings', 1],
            ['purchases', 'Purchase Bills', 'cancel', 'Cancel Purchases', 'Cancel active purchase bills and reverse stock/ledger', 1],
            ['purchases', 'Purchase Bills', 'print', 'Print Purchase Bills', 'Print supplier purchase bill copies', 0],
            ['purchases', 'Purchase Bills', 'export', 'Export Purchase Data', 'Export purchase register and bill details', 0],

            // 4. Returns (Credit / Debit Notes)
            ['returns', 'Sales & Purchase Returns', 'view', 'View Sales Returns', 'View sales returns (credit notes) register', 0],
            ['returns', 'Sales & Purchase Returns', 'create', 'Create Sales Returns', 'Record customer sales returns and credit notes', 0],
            ['returns', 'Sales & Purchase Returns', 'view_purchase', 'View Purchase Returns', 'View purchase returns (debit notes) register', 0],
            ['returns', 'Sales & Purchase Returns', 'create_purchase', 'Create Purchase Returns', 'Record vendor purchase returns and debit notes', 0],
            ['returns', 'Sales & Purchase Returns', 'cancel', 'Cancel Returns', 'Cancel sales or purchase returns', 1],

            // 5. Inventory & Items
            ['items', 'Inventory & Items', 'view', 'View Items', 'View product catalog and current stock quantities', 0],
            ['items', 'Inventory & Items', 'create', 'Create Items', 'Add new inventory items and services', 0],
            ['items', 'Inventory & Items', 'edit', 'Edit Items', 'Modify item details, pricing, and GST rates', 0],
            ['items', 'Inventory & Items', 'delete', 'Delete Items', 'Delete unused inventory items', 1],
            ['items', 'Inventory & Items', 'manage_units', 'Manage Units & Groups', 'Create or delete item measurement units and groups', 0],
            ['items', 'Inventory & Items', 'adjust_stock', 'Adjust / Opening Stock', 'Create, edit, or delete opening stock & stock adjustment entries', 1],
            ['items', 'Inventory & Items', 'view_purchase_cost', 'View Purchase Cost', 'View item purchase/cost rates across catalog and forms', 1],
            ['items', 'Inventory & Items', 'view_stock_valuation', 'View Stock Valuation', 'View total stock asset value and cost-based inventory totals', 1],

            // 6. Customers
            ['customers', 'Customers', 'view', 'View Customers', 'View customer directory and contact details', 0],
            ['customers', 'Customers', 'create', 'Create Customers', 'Add new customers and quick-add from billing', 0],
            ['customers', 'Customers', 'edit', 'Edit Customers', 'Edit customer profile, GSTIN, and credit details', 0],
            ['customers', 'Customers', 'delete', 'Delete Customers', 'Delete customers with no transactions', 1],
            ['customers', 'Customers', 'view_ledger', 'View Customer Ledger', 'View detailed customer statement and outstanding balances', 0],

            // 7. Vendors
            ['vendors', 'Vendors', 'view', 'View Vendors', 'View supplier directory and contact details', 0],
            ['vendors', 'Vendors', 'create', 'Create Vendors', 'Add new suppliers and quick-add from purchase entry', 0],
            ['vendors', 'Vendors', 'edit', 'Edit Vendors', 'Edit supplier profile and GSTIN details', 0],
            ['vendors', 'Vendors', 'delete', 'Delete Vendors', 'Delete suppliers with no transactions', 1],
            ['vendors', 'Vendors', 'view_ledger', 'View Vendor Ledger', 'View detailed supplier statement and payable balances', 0],

            // 8. Chart of Accounts
            ['accounts', 'Chart of Accounts', 'view', 'View Accounts', 'View chart of accounts and current ledger balances', 0],
            ['accounts', 'Chart of Accounts', 'create', 'Create Accounts', 'Add new ledger accounts (cash, bank, expense, etc.)', 0],
            ['accounts', 'Chart of Accounts', 'edit', 'Edit Accounts', 'Modify custom ledger account details', 0],
            ['accounts', 'Chart of Accounts', 'delete', 'Delete Accounts', 'Delete custom ledger accounts with no postings', 1],
            ['accounts', 'Chart of Accounts', 'view_ledger', 'View Account Ledger', 'View individual ledger transaction history', 0],

            // 9. Receipts
            ['receipts', 'Receipt Vouchers', 'view', 'View Receipts', 'View customer and general receipt vouchers', 0],
            ['receipts', 'Receipt Vouchers', 'create', 'Create Receipts', 'Record incoming cash/bank receipts', 0],
            ['receipts', 'Receipt Vouchers', 'edit', 'Edit Receipts', 'Edit existing receipt vouchers', 0],
            ['receipts', 'Receipt Vouchers', 'delete', 'Delete Receipts', 'Delete receipt vouchers and reverse ledger postings', 1],
            ['receipts', 'Receipt Vouchers', 'cancel', 'Cancel Receipts', 'Cancel receipt vouchers', 1],

            // 10. Payments
            ['payments', 'Payment Vouchers', 'view', 'View Payments', 'View vendor and expense payment vouchers', 0],
            ['payments', 'Payment Vouchers', 'create', 'Create Payments', 'Record outgoing vendor or expense payments', 0],
            ['payments', 'Payment Vouchers', 'edit', 'Edit Payments', 'Edit existing payment vouchers', 0],
            ['payments', 'Payment Vouchers', 'delete', 'Delete Payments', 'Delete payment vouchers and reverse ledger postings', 1],
            ['payments', 'Payment Vouchers', 'cancel', 'Cancel Payments', 'Cancel payment vouchers', 1],

            // 11. Journal Entries
            ['journals', 'Journal Entries', 'view', 'View Journal Entries', 'View double-entry journal vouchers', 0],
            ['journals', 'Journal Entries', 'create', 'Create Journal Entries', 'Create double-entry journal vouchers', 0],
            ['journals', 'Journal Entries', 'edit', 'Edit Journal Entries', 'Modify existing journal vouchers', 1],
            ['journals', 'Journal Entries', 'delete', 'Delete Journal Entries', 'Delete journal vouchers and reverse postings', 1],
            ['journals', 'Journal Entries', 'cancel', 'Cancel Journal Entries', 'Cancel journal vouchers', 1],

            // 12. Reports & Financial Statements
            ['reports', 'Reports & Statements', 'view', 'View Reports Overview', 'Access financial overview and summary reports hub', 0],
            ['reports', 'Reports & Statements', 'export', 'Export Financial Reports', 'Export reports to CSV/Excel/PDF', 0],
            ['reports', 'Reports & Statements', 'view_sales', 'View Sales Reports', 'Access Bill-Wise and Item-Wise Sales Reports', 0],
            ['reports', 'Reports & Statements', 'export_sales', 'Export Sales Reports', 'Export sales report data', 0],
            ['reports', 'Reports & Statements', 'view_profit', 'View Profit Reports', 'Access Sales Profit and Item Profit Reports', 1],
            ['reports', 'Reports & Statements', 'view_purchases', 'View Purchase Reports', 'Access Bill-Wise and Item-Wise Purchase Reports', 0],
            ['reports', 'Reports & Statements', 'export_purchases', 'Export Purchase Reports', 'Export purchase report data', 0],
            ['reports', 'Reports & Statements', 'view_stock', 'View Stock Reports', 'Access Stock Report and Item Movement History', 0],
            ['reports', 'Reports & Statements', 'export_stock', 'Export Stock Reports', 'Export stock & movement history data', 0],
            ['reports', 'Reports & Statements', 'view_cash_book', 'View Cash Book', 'Access Accounts Cash Book report', 0],
            ['reports', 'Reports & Statements', 'view_bank_book', 'View Bank Book', 'Access Accounts Bank Book report', 0],
            ['reports', 'Reports & Statements', 'view_day_book', 'View Day Book', 'Access Accounts Day Book report', 0],
            ['reports', 'Reports & Statements', 'view_ledger', 'View Ledger Report', 'Access Accounts Ledger statement report', 0],
            ['reports', 'Reports & Statements', 'view_profit_loss', 'View Profit & Loss', 'Access Profit & Loss Account financial statement', 1],
            ['reports', 'Reports & Statements', 'view_trial_balance', 'View Trial Balance', 'Access Trial Balance report', 0],
            ['reports', 'Reports & Statements', 'view_balance_sheet', 'View Balance Sheet', 'Access Balance Sheet financial statement', 1],

            // 13. GST Reports
            ['gst_reports', 'GST Compliance Reports', 'view', 'View GST Reports', 'View GSTR-1 and GSTR-3B tax summary reports', 0],
            ['gst_reports', 'GST Compliance Reports', 'export', 'Export GST Reports', 'Export GSTR-1 / GSTR-3B return summaries', 0],

            // 14. Company & Financial Settings
            ['settings', 'Company Settings', 'manage', 'Manage Company Profile', 'Edit company profile, GST mode, logo, and bank details', 1],
            ['settings', 'Company Settings', 'manage_invoice', 'Manage Invoice Settings', 'Configure invoice numbering, terms, and print defaults', 1],
            ['settings', 'Company Settings', 'manage_bill_designs', 'Manage Bill Designs', 'Browse and activate company bill design templates', 0],
            ['settings', 'Company Settings', 'manage_whatsapp', 'Manage WhatsApp Template', 'Customize WhatsApp invoice sharing message template', 0],
            ['settings', 'Company Settings', 'manage_subscription', 'Manage Subscription', 'View subscription status and upgrade plan', 1],
            ['settings', 'Company Settings', 'create_company', 'Create New Company', 'Create additional tenant companies under the account', 1],

            // 15. Users & Role Management
            ['users', 'Users & Role Management', 'view', 'View Team Users', 'View list of users assigned to the company', 0],
            ['users', 'Users & Role Management', 'create', 'Add Team Users', 'Create new company user accounts', 1],
            ['users', 'Users & Role Management', 'edit', 'Edit Team Users', 'Edit user profiles, roles, and company assignments', 1],
            ['users', 'Users & Role Management', 'deactivate', 'Activate / Deactivate Users', 'Suspend or re-enable user access', 1],
            ['users', 'Users & Role Management', 'reset_password', 'Reset User Passwords', 'Reset passwords for company team members', 1],
            ['users', 'Users & Role Management', 'manage_overrides', 'Manage Permission Overrides & Limits', 'Configure individual permission overrides and access restrictions', 1],
            ['users', 'Users & Role Management', 'view_history', 'View Login & Activity History', 'Inspect user login logs and activity audit trails', 0],
            ['users', 'Users & Role Management', 'revoke_sessions', 'Revoke Active Sessions', 'Force sign-out active user sessions', 1],
            ['users', 'Users & Role Management', 'manage_roles', 'Manage Roles & Templates', 'Create, edit, duplicate, and delete company roles', 1],
            ['users', 'Users & Role Management', 'manage', 'Full User Administration', 'Full legacy user and permission management access', 1],

            // 16. Backup & Restore
            ['backup', 'Backup & Restore', 'create', 'Create & Download Backups', 'Generate and download company database backups', 1],
            ['backup', 'Backup & Restore', 'restore', 'Restore Company Data', 'Restore company data from a backup archive', 1],
        ];
    }

    private static function seedPermissions(Database $db): int
    {
        $catalog = self::getPermissionCatalog();
        $order = 10;

        foreach ($catalog as $row) {
            [$module, $moduleLabel, $action, $displayName, $desc, $isSensitive] = $row;
            $permKey = "{$module}.{$action}";

            $existing = $db->fetchOne(
                "SELECT `id` FROM `permissions` WHERE `module` = :mod AND `action` = :act LIMIT 1",
                ['mod' => $module, 'act' => $action]
            );

            if ($existing) {
                $db->execute(
                    "UPDATE `permissions`
                     SET `perm_key` = :pkey,
                         `module_label` = :mlabel,
                         `display_name` = :dname,
                         `description` = :descr,
                         `is_sensitive` = :sens,
                         `sort_order` = :sorder
                     WHERE `id` = :id",
                    [
                        'pkey' => $permKey,
                        'mlabel' => $moduleLabel,
                        'dname' => $displayName,
                        'descr' => $desc,
                        'sens' => $isSensitive,
                        'sorder' => $order,
                        'id' => (int)$existing['id']
                    ]
                );
            } else {
                $db->execute(
                    "INSERT INTO `permissions` (`perm_key`, `module`, `module_label`, `action`, `display_name`, `description`, `is_sensitive`, `sort_order`)
                     VALUES (:pkey, :mod, :mlabel, :act, :dname, :descr, :sens, :sorder)",
                    [
                        'pkey' => $permKey,
                        'mod' => $module,
                        'mlabel' => $moduleLabel,
                        'act' => $action,
                        'dname' => $displayName,
                        'descr' => $desc,
                        'sens' => $isSensitive,
                        'sorder' => $order
                    ]
                );
            }

            $order += 10;
        }

        return (int)$db->fetchValue("SELECT COUNT(*) FROM `permissions`");
    }

    private static function seedDefaultRoles(Database $db): int
    {
        // Map perm_key => id
        $permRows = $db->fetchAll("SELECT `id`, `perm_key` FROM `permissions`");
        $permMap = [];
        foreach ($permRows as $pr) {
            $permMap[$pr['perm_key']] = (int)$pr['id'];
        }
        $allPermKeys = array_keys($permMap);

        $templates = [
            [
                'id' => 1,
                'slug' => 'company_admin',
                'role_name' => 'Company Admin',
                'description' => 'Full administrative control over company data, users, roles, billing, and settings.',
                'is_protected' => 1,
                'perms' => $allPermKeys
            ],
            [
                'id' => 2,
                'slug' => 'accountant',
                'role_name' => 'Accountant',
                'description' => 'Full accounting, vouchers, purchases, GST compliance, and financial reporting access.',
                'is_protected' => 0,
                'perms' => [
                    'dashboard.view', 'dashboard.view_financial_kpis', 'dashboard.view_profit_kpis',
                    'sales.view', 'sales.create', 'sales.edit', 'sales.cancel', 'sales.print', 'sales.download_pdf', 'sales.whatsapp_share', 'sales.apply_discount', 'sales.view_profit_margin',
                    'purchases.view', 'purchases.create', 'purchases.edit', 'purchases.cancel', 'purchases.print', 'purchases.export',
                    'returns.view', 'returns.create', 'returns.view_purchase', 'returns.create_purchase', 'returns.cancel',
                    'items.view', 'items.create', 'items.edit', 'items.manage_units', 'items.adjust_stock', 'items.view_purchase_cost', 'items.view_stock_valuation',
                    'customers.view', 'customers.create', 'customers.edit', 'customers.view_ledger',
                    'vendors.view', 'vendors.create', 'vendors.edit', 'vendors.view_ledger',
                    'accounts.view', 'accounts.create', 'accounts.edit', 'accounts.view_ledger',
                    'receipts.view', 'receipts.create', 'receipts.edit', 'receipts.cancel',
                    'payments.view', 'payments.create', 'payments.edit', 'payments.cancel',
                    'journals.view', 'journals.create', 'journals.edit', 'journals.delete', 'journals.cancel',
                    'reports.view', 'reports.export', 'reports.view_sales', 'reports.export_sales', 'reports.view_profit',
                    'reports.view_purchases', 'reports.export_purchases', 'reports.view_stock', 'reports.export_stock',
                    'reports.view_cash_book', 'reports.view_bank_book', 'reports.view_day_book', 'reports.view_ledger',
                    'reports.view_profit_loss', 'reports.view_trial_balance', 'reports.view_balance_sheet',
                    'gst_reports.view', 'gst_reports.export',
                    'backup.create'
                ]
            ],
            [
                'id' => 3,
                'slug' => 'billing_staff',
                'role_name' => 'Billing Staff',
                'description' => 'Front-desk billing, customer management, receipts, and invoice printing.',
                'is_protected' => 0,
                'perms' => [
                    'dashboard.view',
                    'sales.view', 'sales.create', 'sales.edit', 'sales.print', 'sales.download_pdf', 'sales.whatsapp_share', 'sales.apply_discount',
                    'returns.view', 'returns.create',
                    'items.view', 'items.create', 'items.edit',
                    'customers.view', 'customers.create', 'customers.edit', 'customers.view_ledger',
                    'receipts.view', 'receipts.create',
                    'reports.view_sales'
                ]
            ],
            [
                'id' => 4,
                'slug' => 'viewer',
                'role_name' => 'Viewer',
                'description' => 'Read-only access to transactions, masters, and operational reports.',
                'is_protected' => 0,
                'perms' => [
                    'dashboard.view',
                    'sales.view', 'sales.print',
                    'purchases.view', 'purchases.print',
                    'returns.view', 'returns.view_purchase',
                    'items.view',
                    'customers.view', 'customers.view_ledger',
                    'vendors.view', 'vendors.view_ledger',
                    'accounts.view', 'accounts.view_ledger',
                    'receipts.view', 'payments.view', 'journals.view',
                    'reports.view', 'reports.view_sales', 'reports.view_purchases', 'reports.view_stock',
                    'reports.view_cash_book', 'reports.view_bank_book', 'reports.view_day_book', 'reports.view_ledger', 'reports.view_trial_balance',
                    'gst_reports.view'
                ]
            ],
            [
                'id' => null,
                'slug' => 'purchase_staff',
                'role_name' => 'Purchase Staff',
                'description' => 'Manage supplier purchases, purchase returns, vendor directory, and vendor payments.',
                'is_protected' => 0,
                'perms' => [
                    'dashboard.view',
                    'purchases.view', 'purchases.create', 'purchases.edit', 'purchases.cancel', 'purchases.print', 'purchases.export',
                    'returns.view_purchase', 'returns.create_purchase',
                    'items.view', 'items.create', 'items.edit', 'items.manage_units', 'items.view_purchase_cost',
                    'vendors.view', 'vendors.create', 'vendors.edit', 'vendors.view_ledger',
                    'payments.view', 'payments.create',
                    'reports.view_purchases', 'reports.export_purchases', 'reports.view_stock'
                ]
            ],
            [
                'id' => null,
                'slug' => 'store_manager',
                'role_name' => 'Store Manager',
                'description' => 'Manage inventory catalog, stock adjustments, units/groups, purchases, and stock reports.',
                'is_protected' => 0,
                'perms' => [
                    'dashboard.view',
                    'items.view', 'items.create', 'items.edit', 'items.manage_units', 'items.adjust_stock', 'items.view_purchase_cost', 'items.view_stock_valuation',
                    'purchases.view', 'purchases.create', 'purchases.edit', 'purchases.print',
                    'sales.view', 'sales.print',
                    'returns.view', 'returns.create', 'returns.view_purchase', 'returns.create_purchase',
                    'reports.view_stock', 'reports.export_stock', 'reports.view_purchases', 'reports.view_sales'
                ]
            ],
            [
                'id' => null,
                'slug' => 'sales_executive',
                'role_name' => 'Sales Executive',
                'description' => 'Field and counter sales creation, customer management, receipts, and sales reporting.',
                'is_protected' => 0,
                'perms' => [
                    'dashboard.view',
                    'sales.view', 'sales.create', 'sales.edit', 'sales.print', 'sales.download_pdf', 'sales.whatsapp_share', 'sales.apply_discount',
                    'customers.view', 'customers.create', 'customers.edit', 'customers.view_ledger',
                    'items.view',
                    'receipts.view', 'receipts.create',
                    'returns.view', 'returns.create',
                    'reports.view_sales', 'reports.export_sales'
                ]
            ],
        ];

        foreach ($templates as $tpl) {
            $roleId = null;

            if ($tpl['id'] !== null) {
                $existing = $db->fetchOne("SELECT `id` FROM `roles` WHERE `id` = :id LIMIT 1", ['id' => $tpl['id']]);
                if ($existing) {
                    $roleId = (int)$existing['id'];
                    $db->execute(
                        "UPDATE `roles`
                         SET `slug` = :slug, `description` = :descr, `is_system` = 1, `is_protected` = :prot
                         WHERE `id` = :id",
                        [
                            'slug' => $tpl['slug'],
                            'descr' => $tpl['description'],
                            'prot' => $tpl['is_protected'],
                            'id' => $roleId
                        ]
                    );
                }
            }

            if ($roleId === null) {
                $existing = $db->fetchOne(
                    "SELECT `id` FROM `roles` WHERE `company_id` IS NULL AND (`slug` = :slug OR `role_name` = :rname) LIMIT 1",
                    ['slug' => $tpl['slug'], 'rname' => $tpl['role_name']]
                );
                if ($existing) {
                    $roleId = (int)$existing['id'];
                    $db->execute(
                        "UPDATE `roles`
                         SET `slug` = :slug, `description` = :descr, `is_system` = 1, `is_protected` = :prot
                         WHERE `id` = :id",
                        [
                            'slug' => $tpl['slug'],
                            'descr' => $tpl['description'],
                            'prot' => $tpl['is_protected'],
                            'id' => $roleId
                        ]
                    );
                } else {
                    $db->execute(
                        "INSERT INTO `roles` (`company_id`, `role_name`, `slug`, `description`, `is_system`, `is_protected`)
                         VALUES (NULL, :rname, :slug, :descr, 1, :prot)",
                        [
                            'rname' => $tpl['role_name'],
                            'slug' => $tpl['slug'],
                            'descr' => $tpl['description'],
                            'prot' => $tpl['is_protected']
                        ]
                    );
                    $roleId = (int)$db->lastInsertId();
                }
            }

            // Seed role_permissions (INSERT IGNORE preserves any custom additions while ensuring all template defaults exist)
            foreach ($tpl['perms'] as $pkey) {
                if (isset($permMap[$pkey])) {
                    $db->execute(
                        "INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`) VALUES (:rid, :pid)",
                        ['rid' => $roleId, 'pid' => $permMap[$pkey]]
                    );
                }
            }
        }

        return (int)$db->fetchValue("SELECT COUNT(*) FROM `roles` WHERE `company_id` IS NULL AND `is_system` = 1");
    }
}
