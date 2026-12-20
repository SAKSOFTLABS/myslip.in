-- MYSLIP.IN — Custom Drag & Drop Invoice Designs (Cloud & Offline Unified Schema)
-- Adds company-scoped visual invoice designs alongside the existing bill_templates system.

CREATE TABLE IF NOT EXISTS `custom_invoice_designs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `document_type` VARCHAR(40) NOT NULL DEFAULT 'sales_invoice',
    `paper_format` VARCHAR(30) NOT NULL DEFAULT 'a4_portrait',
    `paper_width_mm` DECIMAL(8,2) NOT NULL DEFAULT 210.00,
    `paper_height_mm` DECIMAL(8,2) NOT NULL DEFAULT 297.00,
    `orientation` VARCHAR(20) NOT NULL DEFAULT 'portrait',
    `is_thermal` TINYINT(1) NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 0,
    `design_version` VARCHAR(20) NOT NULL DEFAULT '1.0',
    `schema_version` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `design_json` LONGTEXT NOT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_cid_company_doc` (`company_id`, `document_type`, `is_active`),
    CONSTRAINT `fk_cid_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
