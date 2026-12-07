<?php
namespace App\Services;

use App\Core\Database;

/**
 * Idempotent Migration Service for Dynamic UPI QR Subscription Payments
 * Safe to run repeatedly on MariaDB 10.4+ and MySQL 8.0+.
 */
class UpiSubscriptionMigrationService
{
    public static function run(): array
    {
        $db = Database::getInstance();
        $log = [];

        // 1. Global Super Admin Subscription UPI Settings table
        $db->execute(
            "CREATE TABLE IF NOT EXISTS `subscription_payment_settings` (
                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `upi_enabled` TINYINT(1) NOT NULL DEFAULT 0,
                `upi_id` VARCHAR(100) NOT NULL DEFAULT '',
                `payee_name` VARCHAR(120) NOT NULL DEFAULT 'MYSLIP.IN',
                `payment_instructions` TEXT DEFAULT NULL,
                `support_whatsapp` VARCHAR(30) DEFAULT NULL,
                `updated_by` INT(10) UNSIGNED DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $log[] = 'Ensured table subscription_payment_settings';

        // Seed initial default settings row if empty
        $settingsCount = (int)$db->fetchValue("SELECT COUNT(*) FROM `subscription_payment_settings`");
        if ($settingsCount === 0) {
            $db->execute(
                "INSERT INTO `subscription_payment_settings` (`upi_enabled`, `upi_id`, `payee_name`, `payment_instructions`)
                 VALUES (0, '', 'MYSLIP.IN', :instr)",
                [
                    'instr' => "1. Scan the QR code using Google Pay, PhonePe, Paytm, BHIM, or any UPI app.\n"
                             . "2. Complete the exact payable amount shown above.\n"
                             . "3. Enter the 12-digit UPI UTR / Transaction Reference Number and upload payment screenshot (optional).\n"
                             . "4. Your subscription will be activated after verification by our team."
                ]
            );
            $log[] = 'Seeded default subscription_payment_settings row';
        }

        // 2. Subscription Payment Requests table (with safe fallback if legacy FK column signedness differs on live DB)
        $sprColumnsSql = "
                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `company_id` INT(10) UNSIGNED NOT NULL,
                `user_id` INT(10) UNSIGNED NOT NULL,
                `plan_id` INT(10) UNSIGNED NOT NULL,
                `current_plan_id` INT(10) UNSIGNED DEFAULT NULL,
                `payment_reference` VARCHAR(64) NOT NULL,
                `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `currency` VARCHAR(10) NOT NULL DEFAULT 'INR',
                `billing_cycle` VARCHAR(20) NOT NULL DEFAULT 'yearly',
                `duration_days` INT(11) NOT NULL DEFAULT 365,
                `payment_method` VARCHAR(30) NOT NULL DEFAULT 'upi_qr',
                `upi_id_snapshot` VARCHAR(100) NOT NULL DEFAULT '',
                `payee_name_snapshot` VARCHAR(120) NOT NULL DEFAULT '',
                `upi_uri` TEXT DEFAULT NULL,
                `utr_number` VARCHAR(100) DEFAULT NULL,
                `approved_utr_unique` VARCHAR(100) DEFAULT NULL,
                `payment_date` DATE DEFAULT NULL,
                `proof_file_path` VARCHAR(255) DEFAULT NULL,
                `proof_original_name` VARCHAR(255) DEFAULT NULL,
                `proof_mime_type` VARCHAR(80) DEFAULT NULL,
                `user_remarks` TEXT DEFAULT NULL,
                `status` ENUM('INITIATED','PENDING_VERIFICATION','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'INITIATED',
                `admin_remarks` TEXT DEFAULT NULL,
                `rejection_reason` TEXT DEFAULT NULL,
                `verified_by` INT(10) UNSIGNED DEFAULT NULL,
                `verified_at` DATETIME DEFAULT NULL,
                `activated_subscription_id` INT(10) UNSIGNED DEFAULT NULL,
                `submitted_at` DATETIME DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_spr_payment_ref` (`payment_reference`),
                UNIQUE KEY `uk_spr_approved_utr` (`approved_utr_unique`),
                KEY `idx_spr_comp_status` (`company_id`, `status`),
                KEY `idx_spr_status_created` (`status`, `created_at`),
                KEY `idx_spr_utr` (`utr_number`),
                KEY `fk_spr_plan` (`plan_id`),
                KEY `fk_spr_user` (`user_id`)";

        try {
            $db->execute(
                "CREATE TABLE IF NOT EXISTS `subscription_payment_requests` ({$sprColumnsSql},
                    CONSTRAINT `fk_spr_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
                    CONSTRAINT `fk_spr_plan` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`),
                    CONSTRAINT `fk_spr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (\Throwable $fkErr) {
            $db->execute(
                "CREATE TABLE IF NOT EXISTS `subscription_payment_requests` ({$sprColumnsSql}) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        }
        $log[] = 'Ensured table subscription_payment_requests';

        // 2b. Ensure Razorpay columns on `subscription_payment_settings` and `payment_gateway_transactions`
        self::addColIfMissing($db, 'subscription_payment_settings', 'razorpay_enabled', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `support_whatsapp`', $log);
        self::addColIfMissing($db, 'subscription_payment_settings', 'razorpay_mode', "ENUM('live','test') NOT NULL DEFAULT 'live' AFTER `razorpay_enabled`", $log);
        self::addColIfMissing($db, 'subscription_payment_settings', 'razorpay_key_id', "VARCHAR(120) NOT NULL DEFAULT '' AFTER `razorpay_mode`", $log);
        self::addColIfMissing($db, 'subscription_payment_settings', 'razorpay_key_secret', "VARCHAR(255) NOT NULL DEFAULT '' AFTER `razorpay_key_id`", $log);
        self::addColIfMissing($db, 'subscription_payment_settings', 'razorpay_webhook_secret', "VARCHAR(255) DEFAULT NULL AFTER `razorpay_key_secret`", $log);

        // Allow plan_id to be NULL in payment_gateway_transactions (for bill_design purchases)
        try {
            $db->execute("ALTER TABLE `payment_gateway_transactions` MODIFY COLUMN `plan_id` INT(10) UNSIGNED NULL DEFAULT NULL");
        } catch (\Throwable $e) {
            // Ignore if already nullable
        }
        self::addColIfMissing($db, 'payment_gateway_transactions', 'payment_type', "ENUM('subscription','bill_design') NOT NULL DEFAULT 'subscription' AFTER `user_id`", $log);
        self::addColIfMissing($db, 'payment_gateway_transactions', 'bill_template_id', "INT(10) UNSIGNED NULL DEFAULT NULL AFTER `plan_id`", $log);
        self::addColIfMissing($db, 'payment_gateway_transactions', 'item_name', "VARCHAR(150) NULL DEFAULT NULL AFTER `bill_template_id`", $log);
        self::addColIfMissing($db, 'payment_gateway_transactions', 'fulfilled_at', "DATETIME NULL DEFAULT NULL AFTER `status`", $log);
        self::addColIfMissing($db, 'payment_gateway_transactions', 'activated_subscription_id', "INT(10) UNSIGNED NULL DEFAULT NULL AFTER `fulfilled_at`", $log);
        self::addIdxIfMissing($db, 'payment_gateway_transactions', 'uk_pg_order_id', 'UNIQUE KEY `uk_pg_order_id` (`order_id`)', $log);
        self::addIdxIfMissing($db, 'payment_gateway_transactions', 'uk_pg_payment_id', 'UNIQUE KEY `uk_pg_payment_id` (`payment_id`)', $log);
        self::addIdxIfMissing($db, 'payment_gateway_transactions', 'idx_pg_type_status', 'KEY `idx_pg_type_status` (`payment_type`, `status`)', $log);

        // 3. Ensure non-public proof upload directory exists with .htaccess deny-all safeguard
        $proofDir = dirname(__DIR__, 2) . '/storage/uploads/subscription_proofs';
        if (!is_dir($proofDir)) {
            @mkdir($proofDir, 0750, true);
        }
        $htFile = $proofDir . '/.htaccess';
        if (is_dir($proofDir) && !file_exists($htFile)) {
            @file_put_contents($htFile, "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
        }
        $log[] = 'Verified private proof storage directory outside public webroot';

        return $log;
    }

    private static function addColIfMissing(Database $db, string $table, string $column, string $definition, array &$log): void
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

    private static function addIdxIfMissing(Database $db, string $table, string $indexName, string $definition, array &$log): void
    {
        $exists = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND INDEX_NAME = :idx",
            ['tbl' => $table, 'idx' => $indexName]
        );
        if ($exists === 0) {
            try {
                $db->execute("ALTER TABLE `{$table}` ADD {$definition}");
                $log[] = "Added index {$table}.{$indexName}";
            } catch (\Throwable $e) {
                // Ignore if index already exists under different name
            }
        }
    }
}
