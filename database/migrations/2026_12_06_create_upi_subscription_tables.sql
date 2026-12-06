-- ============================================================================
-- MYSLIP.IN - Dynamic UPI QR Subscription Payment Tables Migration
-- Date: 2026-12-06
-- Additive, non-destructive migration (MariaDB 10.4+ / MySQL 8.0+)
-- ============================================================================

-- 1. Global Super Admin Subscription UPI Payment Settings (single-row config)
CREATE TABLE IF NOT EXISTS `subscription_payment_settings` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed initial default settings row (disabled until Super Admin configures UPI ID)
INSERT INTO `subscription_payment_settings` (`id`, `upi_enabled`, `upi_id`, `payee_name`, `payment_instructions`)
SELECT 1, 0, '', 'MYSLIP.IN',
       '1. Scan the QR code using Google Pay, PhonePe, Paytm, BHIM, or any UPI app.\n2. Complete the exact payable amount shown above.\n3. Enter the 12-digit UPI UTR / Transaction Reference Number and submit your payment proof below.\n4. Your subscription will be activated once verified by our team.'
WHERE NOT EXISTS (SELECT 1 FROM `subscription_payment_settings` LIMIT 1);

-- 2. Subscription UPI Payment Requests & Verification Ledger
CREATE TABLE IF NOT EXISTS `subscription_payment_requests` (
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
    KEY `fk_spr_user` (`user_id`),
    CONSTRAINT `fk_spr_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_spr_plan` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`),
    CONSTRAINT `fk_spr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
