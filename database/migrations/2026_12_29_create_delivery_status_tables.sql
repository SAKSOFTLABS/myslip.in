-- ==============================================================================
-- MYSLIP.IN — Delivery Status Update Module (Completed Sales & Pre-Orders)
-- Shared Additive Migration for Cloud, Offline Standalone, and Offline LAN Editions
-- Zero modifications to sales, sales_items, pre_orders, stock_movements, or ledgers.
-- ==============================================================================

CREATE TABLE IF NOT EXISTS `delivery_status_records` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `financial_year_id` INT UNSIGNED NULL DEFAULT NULL,
    `source_type` ENUM('sale', 'pre_order') NOT NULL,
    `source_id` INT UNSIGNED NOT NULL,
    `source_item_id` INT UNSIGNED NOT NULL,
    `allocation_id` INT UNSIGNED NULL DEFAULT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `customer_id` INT UNSIGNED NULL DEFAULT NULL,
    `unit_key` VARCHAR(80) NOT NULL,
    `unit_sequence` INT UNSIGNED NOT NULL DEFAULT 1,
    `barcode` VARCHAR(100) NULL DEFAULT NULL,
    `quantity` DECIMAL(15,3) NOT NULL DEFAULT 1.000,
    `delivery_status` ENUM('pending', 'delivered') NOT NULL DEFAULT 'pending',
    `delivered_at` DATETIME NULL DEFAULT NULL,
    `delivered_by` INT UNSIGNED NULL DEFAULT NULL,
    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
    `remarks` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_dsr_comp_unit` (`company_id`, `source_type`, `source_id`, `source_item_id`, `unit_key`),
    KEY `idx_dsr_comp_type_status` (`company_id`, `source_type`, `delivery_status`),
    KEY `idx_dsr_comp_fy` (`company_id`, `financial_year_id`),
    KEY `idx_dsr_comp_source` (`company_id`, `source_type`, `source_id`),
    KEY `idx_dsr_comp_barcode` (`company_id`, `barcode`),
    CONSTRAINT `fk_dsr_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `delivery_status_history` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `delivery_record_id` INT UNSIGNED NOT NULL,
    `source_type` ENUM('sale', 'pre_order') NOT NULL,
    `source_id` INT UNSIGNED NOT NULL,
    `source_item_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `barcode` VARCHAR(100) NULL DEFAULT NULL,
    `unit_key` VARCHAR(80) NOT NULL,
    `previous_status` ENUM('pending', 'delivered') NOT NULL,
    `new_status` ENUM('pending', 'delivered') NOT NULL,
    `delivered_at` DATETIME NULL DEFAULT NULL,
    `remarks` VARCHAR(255) NULL DEFAULT NULL,
    `changed_by` INT UNSIGNED NULL DEFAULT NULL,
    `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_dsh_comp_record` (`company_id`, `delivery_record_id`, `changed_at`),
    KEY `idx_dsh_comp_source` (`company_id`, `source_type`, `source_id`),
    CONSTRAINT `fk_dsh_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_dsh_record` FOREIGN KEY (`delivery_record_id`) REFERENCES `delivery_status_records` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed Delivery Status Update RBAC permissions idempotently
INSERT IGNORE INTO `permissions` (`perm_key`, `module`, `module_label`, `action`, `display_name`, `description`, `is_sensitive`, `sort_order`) VALUES
('delivery_status.view',   'delivery_status', 'Delivery Status Update', 'view',   'View Delivery Status Update', 'View Completed Sales and Pre-Order delivery tracking screen (read-only without update permission)', 0, 860),
('delivery_status.update', 'delivery_status', 'Delivery Status Update', 'update', 'Update Delivery Status',      'Mark individual Sales / Pre-Order items or barcodes as Delivered or Pending and record delivery audit history', 0, 861);

-- Grant Delivery Status permissions to protected Company Admin roles automatically
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p ON p.module = 'delivery_status'
WHERE r.slug = 'company_admin' OR r.is_protected = 1;
