-- Migration: Tenant Announcement & Feature Popups Module
-- Allows Super Admin to create dynamic popups targeted to All, Selected, GST, or Non-GST tenants
-- with schedule dates, frequency (One Time / Every Refresh), selected pages, and delay seconds.

CREATE TABLE IF NOT EXISTS `tenant_popups` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `show_brand_logo` TINYINT(1) NOT NULL DEFAULT 1,
    `badge_text` VARCHAR(100) NULL DEFAULT 'New Feature Available',
    `badge_icon` VARCHAR(60) NULL DEFAULT 'bi-megaphone',
    `title_prefix` VARCHAR(160) NOT NULL DEFAULT 'Try the New',
    `title_highlight` VARCHAR(160) NULL DEFAULT '',
    `description` TEXT NULL,
    `image_type` ENUM('preset', 'upload', 'url', 'none') NOT NULL DEFAULT 'preset',
    `image_preset` VARCHAR(50) NOT NULL DEFAULT 'laptop_receipt',
    `image_path` VARCHAR(255) NULL,
    `primary_btn_text` VARCHAR(80) NULL DEFAULT 'Explore Now',
    `primary_btn_url` VARCHAR(255) NULL DEFAULT '',
    `primary_btn_new_tab` TINYINT(1) NOT NULL DEFAULT 0,
    `secondary_btn_text` VARCHAR(80) NULL DEFAULT 'Maybe Later',
    `target_type` ENUM('all', 'selected', 'gst', 'non_gst') NOT NULL DEFAULT 'all',
    `start_date` DATE NULL,
    `end_date` DATE NULL,
    `display_frequency` ENUM('one_time', 'every_refresh') NOT NULL DEFAULT 'one_time',
    `page_scope` ENUM('all_pages', 'selected_pages') NOT NULL DEFAULT 'all_pages',
    `selected_pages` TEXT NULL,
    `delay_seconds` SMALLINT UNSIGNED NOT NULL DEFAULT 2,
    `priority` SMALLINT NOT NULL DEFAULT 10,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_tp_active_dates` (`is_active`, `start_date`, `end_date`),
    INDEX `idx_tp_target_type` (`target_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tenant_popup_targets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `popup_id` INT UNSIGNED NOT NULL,
    `company_id` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_popup_company` (`popup_id`, `company_id`),
    INDEX `idx_tpt_company` (`company_id`),
    CONSTRAINT `fk_tpt_popup` FOREIGN KEY (`popup_id`) REFERENCES `tenant_popups` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tpt_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tenant_popup_interactions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `popup_id` INT UNSIGNED NOT NULL,
    `company_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `view_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `dismissed` TINYINT(1) NOT NULL DEFAULT 0,
    `clicked` TINYINT(1) NOT NULL DEFAULT 0,
    `last_seen_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_tpi_popup_comp_user` (`popup_id`, `company_id`, `user_id`),
    INDEX `idx_tpi_popup` (`popup_id`),
    CONSTRAINT `fk_tpi_popup` FOREIGN KEY (`popup_id`) REFERENCES `tenant_popups` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
