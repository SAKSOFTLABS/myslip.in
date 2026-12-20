-- MYSLIP.IN — Offline Barcode Add-On License Ledger (Super Admin)
-- Tracks every company+system-bound Offline Barcode License issued from /sakadmin/barcode-licenses

CREATE TABLE IF NOT EXISTS `offline_barcode_licenses` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `license_id` VARCHAR(40) NOT NULL,
    `request_code` TEXT NOT NULL,
    `system_id` VARCHAR(64) NOT NULL,
    `company_local_id` INT UNSIGNED NOT NULL DEFAULT 1,
    `company_name` VARCHAR(200) NOT NULL,
    `mobile` VARCHAR(30) NULL DEFAULT NULL,
    `gstin` VARCHAR(25) NULL DEFAULT NULL,
    `city` VARCHAR(100) NULL DEFAULT NULL,
    `state` VARCHAR(100) NULL DEFAULT NULL,
    `validity_type` ENUM('lifetime', '1_month', '6_months', '1_year', 'custom') NOT NULL DEFAULT 'lifetime',
    `expiry_date` DATE NULL DEFAULT NULL,
    `amount_collected` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `payment_reference` VARCHAR(120) NULL DEFAULT NULL,
    `license_key` VARCHAR(64) NOT NULL,
    `status` ENUM('active', 'revoked') NOT NULL DEFAULT 'active',
    `notes` VARCHAR(500) NULL DEFAULT NULL,
    `issued_by` INT UNSIGNED NULL DEFAULT NULL,
    `revoked_by` INT UNSIGNED NULL DEFAULT NULL,
    `revoked_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_obl_license_id` (`license_id`),
    KEY `idx_obl_system_company` (`system_id`, `company_local_id`),
    KEY `idx_obl_status` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
