-- ============================================================================
-- MYSLIP.IN — Bill Adjustments / Additional Charges Mechanism
-- Works identically in Cloud SaaS, Offline Standalone, and Offline LAN editions
-- Strictly additive & backward-compatible with all existing vouchers
-- ============================================================================

CREATE TABLE IF NOT EXISTS `bill_adjustment_masters` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `code` VARCHAR(40) NULL DEFAULT NULL,
    `nature` ENUM('addition', 'deduction') NOT NULL DEFAULT 'addition',
    `default_calc_method` ENUM('percent', 'amount') NOT NULL DEFAULT 'amount',
    `default_percent` DECIMAL(9,4) NOT NULL DEFAULT 0.0000,
    `calc_base` ENUM('item_subtotal', 'taxable_subtotal', 'voucher_total_before_adjustments') NOT NULL DEFAULT 'taxable_subtotal',
    `account_id` INT UNSIGNED NULL DEFAULT NULL,
    `gst_treatment` ENUM('reduce_taxable_proportional', 'taxable_pro_rata', 'non_taxable', 'exempt', 'post_supply_no_gst') NOT NULL DEFAULT 'non_taxable',
    `capitalize_to_inventory` TINYINT(1) NOT NULL DEFAULT 0,
    `applicable_voucher` ENUM('sales', 'purchase', 'both') NOT NULL DEFAULT 'both',
    `sort_order` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `is_system` TINYINT(1) NOT NULL DEFAULT 0,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_bam_company_active` (`company_id`, `is_active`, `applicable_voucher`),
    UNIQUE KEY `uk_bam_company_name` (`company_id`, `name`),
    CONSTRAINT `fk_bam_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `voucher_bill_adjustments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `financial_year_id` INT UNSIGNED NULL DEFAULT NULL,
    `voucher_type` ENUM('sale', 'purchase') NOT NULL,
    `voucher_id` INT UNSIGNED NOT NULL,
    `adjustment_master_id` INT UNSIGNED NULL DEFAULT NULL,
    `adjustment_name` VARCHAR(120) NOT NULL,
    `nature` ENUM('addition', 'deduction') NOT NULL,
    `calc_base` ENUM('item_subtotal', 'taxable_subtotal', 'voucher_total_before_adjustments') NOT NULL DEFAULT 'taxable_subtotal',
    `input_mode` ENUM('percent', 'amount') NOT NULL DEFAULT 'amount',
    `percentage` DECIMAL(9,4) NOT NULL DEFAULT 0.0000,
    `base_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `signed_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `gst_treatment` ENUM('reduce_taxable_proportional', 'taxable_pro_rata', 'non_taxable', 'exempt', 'post_supply_no_gst') NOT NULL DEFAULT 'non_taxable',
    `tax_impact_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `account_id` INT UNSIGNED NULL DEFAULT NULL,
    `capitalize_to_inventory` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_vba_comp_voucher` (`company_id`, `voucher_type`, `voucher_id`),
    KEY `idx_vba_comp_fy` (`company_id`, `financial_year_id`),
    KEY `idx_vba_master` (`adjustment_master_id`),
    CONSTRAINT `fk_vba_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed RBAC Permissions for Bill Adjustments Module
INSERT IGNORE INTO `permissions` (`perm_key`, `module`, `module_label`, `action`, `display_name`, `description`, `is_sensitive`, `sort_order`) VALUES
('adjustments.view',               'adjustments', 'Bill Adjustments', 'view',     'View Adjustment Master',          'View configurable bill adjustment particulars (discounts, freight, packing, charges)', 0, 870),
('adjustments.create',             'adjustments', 'Bill Adjustments', 'create',   'Create Adjustment Master',        'Create new bill adjustment particulars',                                                  0, 871),
('adjustments.edit',               'adjustments', 'Bill Adjustments', 'edit',     'Edit Adjustment Master',          'Modify existing bill adjustment particulars, ledger mappings, and GST treatments',        0, 872),
('adjustments.manage',             'adjustments', 'Bill Adjustments', 'manage',   'Manage Adjustment Master',        'Activate, deactivate, or delete bill adjustment particulars',                             0, 873),
('sales.use_bill_adjustments',     'sales',       'Sales Invoices',   'adjust',   'Use Bill Adjustments in Sales',   'Add, edit, and remove bill-level adjustments/charges on Sales invoices',                  0, 215),
('purchases.use_bill_adjustments', 'purchases',   'Purchase Bills',   'adjust',   'Use Bill Adjustments in Purchase','Add, edit, and remove bill-level adjustments/charges on Purchase bills',                  0, 315);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r
JOIN `permissions` p ON p.perm_key IN (
    'adjustments.view', 'adjustments.create', 'adjustments.edit', 'adjustments.manage',
    'sales.use_bill_adjustments', 'purchases.use_bill_adjustments'
)
WHERE r.slug = 'company_admin' OR r.is_protected = 1;
