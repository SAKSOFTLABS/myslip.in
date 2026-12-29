-- ==============================================================================
-- MYSLIP.IN — Barcode-wise Item Picture Capture During Purchase Entry
-- Shared Migration for Cloud, Offline Standalone, and Offline LAN Editions
-- Preserves all existing `item_barcodes` and `purchase_items` records intact.
-- ==============================================================================

CREATE TABLE IF NOT EXISTS `barcode_item_pictures` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `purchase_id` INT UNSIGNED NOT NULL,
    `purchase_item_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `item_barcode_id` INT UNSIGNED NULL DEFAULT NULL,
    `barcode` VARCHAR(100) NOT NULL,
    `unit_sequence` INT UNSIGNED NOT NULL DEFAULT 1,
    `storage_driver` VARCHAR(30) NOT NULL DEFAULT 'offline_local',
    `storage_ref` VARCHAR(255) NOT NULL,
    `original_filename` VARCHAR(180) NULL DEFAULT NULL,
    `mime_type` VARCHAR(60) NOT NULL DEFAULT 'image/jpeg',
    `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
    `device_label` VARCHAR(120) NULL DEFAULT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_bip_comp_pi_barcode` (`company_id`, `purchase_item_id`, `barcode`),
    KEY `idx_bip_comp_purchase` (`company_id`, `purchase_id`),
    KEY `idx_bip_comp_item` (`company_id`, `item_id`),
    KEY `idx_bip_barcode_id` (`item_barcode_id`),
    KEY `idx_bip_comp_barcode_val` (`company_id`, `barcode`),
    CONSTRAINT `fk_bip_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bip_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bip_purchase_item` FOREIGN KEY (`purchase_item_id`) REFERENCES `purchase_items` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bip_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bip_item_barcode` FOREIGN KEY (`item_barcode_id`) REFERENCES `item_barcodes` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
