-- MYSLIP.IN — Per-Row Purchase Barcode & Multi-Barcode Item Mapping (Cloud & Offline)
-- Enables automatic unique barcode generation per Purchase Entry row when
-- Global Settings -> Enable Barcode AND Allow Duplicate Barcodes are enabled.

CREATE TABLE IF NOT EXISTS `item_barcodes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `barcode` VARCHAR(100) NOT NULL,
    `purchase_id` INT UNSIGNED NULL DEFAULT NULL,
    `purchase_item_id` INT UNSIGNED NULL DEFAULT NULL,
    `purchase_rate` DECIMAL(15,2) NULL DEFAULT NULL,
    `selling_rate` DECIMAL(15,2) NULL DEFAULT NULL,
    `mrp` DECIMAL(15,2) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_ib_comp_barcode` (`company_id`, `barcode`),
    KEY `idx_ib_comp_item` (`company_id`, `item_id`),
    KEY `idx_ib_purchase` (`purchase_id`),
    CONSTRAINT `fk_ib_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ib_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
