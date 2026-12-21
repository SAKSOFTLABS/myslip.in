-- MYSLIP.IN — Complete GST Composition Scheme Module (Cloud & Offline Unified Schema)
-- Preserves 100% of existing Regular GST schema and historical transactions.

-- 1. Effective-date-based configurable GST Composition Statutory Rules (never hardcoded in controllers)
CREATE TABLE IF NOT EXISTS `gst_composition_rules` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `rule_code` VARCHAR(60) NOT NULL,
    `category` ENUM('trader', 'manufacturer', 'restaurant', 'service_10_2a') NOT NULL,
    `applicable_section` VARCHAR(20) NOT NULL,
    `total_rate` DECIMAL(5,2) NOT NULL DEFAULT 1.00,
    `cgst_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.50,
    `sgst_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.50,
    `turnover_base` ENUM('taxable_supplies', 'state_turnover') NOT NULL DEFAULT 'state_turnover',
    `standard_threshold` DECIMAL(15,2) NOT NULL DEFAULT 15000000.00,
    `special_state_threshold` DECIMAL(15,2) NOT NULL DEFAULT 7500000.00,
    `special_states_json` TEXT NULL,
    `mixed_service_pct_limit` DECIMAL(5,2) NOT NULL DEFAULT 10.00,
    `mixed_service_flat_limit` DECIMAL(15,2) NOT NULL DEFAULT 500000.00,
    `ineligible_goods_json` TEXT NULL,
    `allow_ecommerce_goods_intrastate` TINYINT(1) NOT NULL DEFAULT 1,
    `allow_ecommerce_services_tcs` TINYINT(1) NOT NULL DEFAULT 0,
    `effective_from` DATE NOT NULL,
    `effective_to` DATE NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `notes` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_gcr_code_from` (`rule_code`, `effective_from`),
    KEY `idx_gcr_cat_eff` (`category`, `effective_from`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Company-wise GST Registration & Composition Configuration (1 row per company)
CREATE TABLE IF NOT EXISTS `company_gst_composition` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `registration_type` ENUM('regular', 'composition') NOT NULL DEFAULT 'regular',
    `composition_category` ENUM('trader', 'manufacturer', 'restaurant', 'service_10_2a') NULL DEFAULT NULL,
    `applicable_section` VARCHAR(20) NULL DEFAULT NULL,
    `custom_rate_override` DECIMAL(5,2) NULL DEFAULT NULL,
    `allow_mixed_services` TINYINT(1) NOT NULL DEFAULT 0,
    `effective_date` DATE NULL DEFAULT NULL,
    `scheme_start_date` DATE NULL DEFAULT NULL,
    `scheme_exit_date` DATE NULL DEFAULT NULL,
    `financial_year_id` INT UNSIGNED NULL DEFAULT NULL,
    `prev_fy_pan_turnover` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `prev_fy_state_turnover` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `curr_fy_other_gstin_turnover` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `pan_turnover_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `pan_turnover_verified_by` INT UNSIGNED NULL DEFAULT NULL,
    `pan_turnover_verified_at` DATETIME NULL DEFAULT NULL,
    `manufactures_notified_goods` TINYINT(1) NOT NULL DEFAULT 0,
    `notified_goods_notes` VARCHAR(255) NULL DEFAULT NULL,
    `is_casual_or_nrtp` TINYINT(1) NOT NULL DEFAULT 0,
    `is_isd_or_tds_tcs` TINYINT(1) NOT NULL DEFAULT 0,
    `supplies_non_taxable_goods` TINYINT(1) NOT NULL DEFAULT 0,
    `eligibility_status` ENUM('eligible', 'warning', 'ineligible', 'exited') NOT NULL DEFAULT 'eligible',
    `eligibility_summary` TEXT NULL,
    `declaration_text` VARCHAR(255) NOT NULL DEFAULT 'Composition Taxable Person, not eligible to collect tax on supplies.',
    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_cgc_company` (`company_id`),
    CONSTRAINT `fk_cgc_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Controlled GST Scheme Transition Audit Log (Regular <-> Composition, CMP-02 / CMP-03 / ITC-03)
CREATE TABLE IF NOT EXISTS `gst_composition_transitions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `financial_year_id` INT UNSIGNED NULL DEFAULT NULL,
    `previous_type` ENUM('regular', 'composition', 'non_gst') NOT NULL,
    `new_type` ENUM('regular', 'composition', 'non_gst') NOT NULL,
    `previous_category` VARCHAR(30) NULL DEFAULT NULL,
    `new_category` VARCHAR(30) NULL DEFAULT NULL,
    `effective_date` DATE NOT NULL,
    `compliance_form` VARCHAR(30) NULL DEFAULT NULL,
    `portal_reference` VARCHAR(100) NULL DEFAULT NULL,
    `opening_stock_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `itc_reversal_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `itc_reversal_posted` TINYINT(1) NOT NULL DEFAULT 0,
    `remarks` TEXT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_gct_comp_eff` (`company_id`, `effective_date`),
    CONSTRAINT `fk_gct_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Composition Tax & RCM Quarterly Payment Register (CMP-08 Payment Tracking)
CREATE TABLE IF NOT EXISTS `gst_composition_payments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `financial_year_id` INT UNSIGNED NOT NULL,
    `quarter` ENUM('Q1', 'Q2', 'Q3', 'Q4', 'ANNUAL') NOT NULL,
    `period_from` DATE NOT NULL,
    `period_to` DATE NOT NULL,
    `payment_date` DATE NOT NULL,
    `challan_no` VARCHAR(80) NULL DEFAULT NULL,
    `arn_no` VARCHAR(80) NULL DEFAULT NULL,
    `payment_mode` VARCHAR(30) NOT NULL DEFAULT 'bank',
    `cgst_paid` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `sgst_paid` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `rcm_igst_paid` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `rcm_cgst_paid` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `rcm_sgst_paid` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `interest_late_fee` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `total_paid` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('active', 'cancelled') NOT NULL DEFAULT 'active',
    `notes` VARCHAR(500) NULL DEFAULT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_gcp_comp_fy_q` (`company_id`, `financial_year_id`, `quarter`, `status`),
    CONSTRAINT `fk_gcp_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
