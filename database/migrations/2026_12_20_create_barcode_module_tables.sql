-- ==============================================================================
-- MYSLIP.IN — Premium Barcode Management, Printer Config & Visual Label Designer
-- Shared Migration for Cloud, Offline Standalone, and Offline LAN Editions
-- ==============================================================================

CREATE TABLE IF NOT EXISTS `barcode_sequences` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `next_number` BIGINT UNSIGNED NOT NULL DEFAULT 1000,
    `last_generated` VARCHAR(100) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_barcode_seq_company` (`company_id`),
    CONSTRAINT `fk_barcode_seq_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `barcode_printer_configs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(100) NOT NULL DEFAULT 'Default Barcode Printer',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `printer_name` VARCHAR(180) NOT NULL DEFAULT '',
    `printing_style` VARCHAR(30) NOT NULL DEFAULT 'browser',
    `paper_type` VARCHAR(30) NOT NULL DEFAULT 'continuous_roll',
    `labels_per_row` TINYINT UNSIGNED NOT NULL DEFAULT 2,
    `rows_per_page` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `top_margin_mm` DECIMAL(8,3) NOT NULL DEFAULT 0.000,
    `left_margin_mm` DECIMAL(8,3) NOT NULL DEFAULT 0.000,
    `label_width_mm` DECIMAL(8,3) NOT NULL DEFAULT 38.000,
    `label_height_mm` DECIMAL(8,3) NOT NULL DEFAULT 25.000,
    `horizontal_gap_mm` DECIMAL(8,3) NOT NULL DEFAULT 2.000,
    `vertical_gap_mm` DECIMAL(8,3) NOT NULL DEFAULT 2.000,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_bpc_comp_active` (`company_id`, `is_active`),
    CONSTRAINT `fk_bpc_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `barcode_templates` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `is_default` TINYINT(1) NOT NULL DEFAULT 0,
    `label_width_mm` DECIMAL(8,3) NOT NULL DEFAULT 50.000,
    `label_height_mm` DECIMAL(8,3) NOT NULL DEFAULT 25.000,
    `schema_version` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `template_json` LONGTEXT NOT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_bt_comp_default` (`company_id`, `is_default`),
    CONSTRAINT `fk_bt_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed Barcode Module RBAC Permissions (idempotent)
INSERT IGNORE INTO `permissions` (`perm_key`, `module`, `module_label`, `action`, `display_name`, `description`, `is_sensitive`, `sort_order`) VALUES
('barcode.view_config',   'barcode', 'Barcode & Labels', 'view_config',   'View Barcode Configuration',   'View barcode numbering, prefix, and printer configuration', 0, 810),
('barcode.manage_config', 'barcode', 'Barcode & Labels', 'manage_config', 'Manage Barcode Configuration', 'Modify barcode sequence, prefix, duplicate policy, and printer setup', 1, 811),
('barcode.generate',      'barcode', 'Barcode & Labels', 'generate',      'Generate Barcode',             'Generate and assign new barcodes to items', 0, 812),
('barcode.edit',          'barcode', 'Barcode & Labels', 'edit',          'Edit Item Barcode',            'Edit or reassign existing item barcode values', 1, 813),
('barcode.print',         'barcode', 'Barcode & Labels', 'print',         'Print Barcode Labels',         'Print barcode stickers from Purchase, Opening Stock, and Item Master', 0, 814),
('barcode.design',        'barcode', 'Barcode & Labels', 'design',        'Use Barcode Label Designer',   'Create, edit, duplicate, and manage custom barcode label templates', 0, 815);

-- Grant new barcode permissions to Company Admin protected roles automatically
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p ON p.module = 'barcode'
WHERE r.slug = 'company_admin' OR r.is_protected = 1;
