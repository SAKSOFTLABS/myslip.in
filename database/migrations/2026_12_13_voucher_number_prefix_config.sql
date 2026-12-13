-- MYSLIP.IN Migration: Voucher Number Prefix & Digit Configuration support
-- 1. Broaden numbering_series.voucher_type from ENUM to VARCHAR(30) so all voucher types
--    (including opening_stock) share the same atomic FOR UPDATE sequence table.
-- 2. Ensure company_settings exists for per-company Voucher Number Prefix settings.
-- Safe & idempotent for both Cloud and Offline (Standalone / LAN) databases.

CREATE TABLE IF NOT EXISTS `company_settings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_comp_key` (`company_id`, `setting_key`),
    CONSTRAINT `fk_cs_comp_vnp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `numbering_series`
    MODIFY COLUMN `voucher_type` VARCHAR(30) NOT NULL,
    MODIFY COLUMN `prefix` VARCHAR(30) NOT NULL DEFAULT '',
    MODIFY COLUMN `zero_pad` TINYINT UNSIGNED NOT NULL DEFAULT 3;
