<?php
namespace App\Services;

use App\Core\Database;

class OfflineLicenseMigrationService
{
    private static bool $ensured = false;

    public static function ensureTables(): void
    {
        if (self::$ensured) {
            return;
        }
        $db = Database::getInstance();

        $db->execute(
            "CREATE TABLE IF NOT EXISTS `offline_license_signing_keys` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `key_label` VARCHAR(80) NOT NULL DEFAULT 'primary_ecdsa_p256',
                `public_key_pem` TEXT NOT NULL,
                `private_key_pem` TEXT NOT NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `updated_by` INT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_offline_signing_label` (`key_label`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->execute(
            "CREATE TABLE IF NOT EXISTS `offline_issued_licenses` (
                `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `license_id` VARCHAR(40) NOT NULL,
                `system_id` VARCHAR(64) NOT NULL,
                `customer_name` VARCHAR(160) NOT NULL,
                `company_name` VARCHAR(180) NULL,
                `mobile` VARCHAR(30) NULL,
                `deployment_mode` ENUM('standalone','lan_server') NOT NULL DEFAULT 'standalone',
                `max_users` INT UNSIGNED NOT NULL DEFAULT 1,
                `duration_type` ENUM('1_month','6_months','1_year','custom') NOT NULL DEFAULT '1_year',
                `start_date` DATE NOT NULL,
                `expiry_date` DATE NOT NULL,
                `grace_days` INT UNSIGNED NOT NULL DEFAULT 7,
                `license_key` TEXT NOT NULL,
                `status` ENUM('active','revoked') NOT NULL DEFAULT 'active',
                `notes` VARCHAR(500) NULL,
                `issued_by` INT UNSIGNED NULL,
                `revoked_by` INT UNSIGNED NULL,
                `revoked_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_offline_lic_id` (`license_id`),
                INDEX `idx_offline_lic_sysid` (`system_id`),
                INDEX `idx_offline_lic_expiry` (`expiry_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->execute(
            "CREATE TABLE IF NOT EXISTS `offline_tenants` (
                `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `system_id` VARCHAR(64) NOT NULL,
                `company_name` VARCHAR(180) NOT NULL,
                `customer_name` VARCHAR(160) NOT NULL,
                `mobile` VARCHAR(30) NULL,
                `email` VARCHAR(160) NULL,
                `gstin` VARCHAR(20) NULL,
                `city` VARCHAR(100) NULL,
                `state` VARCHAR(80) NULL,
                `address` VARCHAR(300) NULL,
                `deployment_mode` ENUM('standalone','lan_server') NOT NULL DEFAULT 'standalone',
                `max_users` INT UNSIGNED NOT NULL DEFAULT 1,
                `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
                `notes` VARCHAR(500) NULL,
                `created_by` INT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_offline_tenant_sysid` (`system_id`),
                INDEX `idx_offline_tenant_company` (`company_name`),
                INDEX `idx_offline_tenant_mobile` (`mobile`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // Idempotently backfill existing issued licenses into offline_tenants so previously licensed customers are recalled automatically
        try {
            $db->execute(
                "INSERT IGNORE INTO `offline_tenants`
                    (`system_id`, `company_name`, `customer_name`, `mobile`, `deployment_mode`, `max_users`, `status`, `notes`, `created_by`, `created_at`)
                 SELECT
                    ol.`system_id`,
                    COALESCE(NULLIF(TRIM(ol.`company_name`), ''), ol.`customer_name`),
                    ol.`customer_name`,
                    ol.`mobile`,
                    ol.`deployment_mode`,
                    ol.`max_users`,
                    'active',
                    ol.`notes`,
                    ol.`issued_by`,
                    ol.`created_at`
                 FROM `offline_issued_licenses` ol
                 INNER JOIN (
                     SELECT `system_id`, MAX(`id`) AS latest_id
                     FROM `offline_issued_licenses`
                     GROUP BY `system_id`
                 ) latest ON latest.`latest_id` = ol.`id`"
            );
        } catch (\Throwable $e) {
            error_log('OfflineLicenseMigrationService backfill warning: ' . $e->getMessage());
        }

        self::$ensured = true;
    }
}
