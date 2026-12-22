-- ==============================================================================
-- MYSLIP.IN — Multiple Payment Mode Settlement (Split Payment) Table
-- Backward-compatible shared migration for Cloud SaaS, Offline Standalone & LAN
-- ==============================================================================

CREATE TABLE IF NOT EXISTS `voucher_settlements` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `financial_year_id` INT UNSIGNED NOT NULL,
    `voucher_type` ENUM('sale', 'purchase') NOT NULL,
    `voucher_id` INT UNSIGNED NOT NULL,
    `payment_mode` VARCHAR(30) NOT NULL,
    `mode_label` VARCHAR(120) NOT NULL,
    `account_id` INT UNSIGNED NOT NULL,
    `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `reference_no` VARCHAR(100) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_vs_comp_vouch` (`company_id`, `voucher_type`, `voucher_id`),
    INDEX `idx_vs_comp_fy` (`company_id`, `financial_year_id`),
    INDEX `idx_vs_account` (`company_id`, `account_id`),
    CONSTRAINT `fk_vs_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_vs_acc` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
