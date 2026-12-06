-- ============================================================================
-- MYSLIP.IN - Advanced User & Permission Management Module Migration
-- Date: 2026-12-06
-- Backward-compatible, additive migration (MariaDB 10.4+ / MySQL 8.0+)
-- NOTE: For cross-version idempotent execution + full permission/role seeding,
--       run: php database/migrations/run_rbac_migration.php
-- ============================================================================

-- 1. Extend `users` with optional username and password policy metadata
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `username` VARCHAR(60) NULL DEFAULT NULL AFTER `full_name`,
    ADD COLUMN IF NOT EXISTS `must_change_password` TINYINT(1) NOT NULL DEFAULT 0 AFTER `password_hash`,
    ADD COLUMN IF NOT EXISTS `password_changed_at` DATETIME NULL DEFAULT NULL AFTER `must_change_password`;

CREATE UNIQUE INDEX IF NOT EXISTS `uk_users_username` ON `users` (`username`);

-- 2. Extend `roles` for custom roles, default templates, and protection flags
ALTER TABLE `roles`
    ADD COLUMN IF NOT EXISTS `slug` VARCHAR(60) NULL DEFAULT NULL AFTER `role_name`,
    ADD COLUMN IF NOT EXISTS `is_protected` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_system`,
    ADD COLUMN IF NOT EXISTS `parent_template_id` INT(10) UNSIGNED NULL DEFAULT NULL AFTER `is_protected`,
    ADD COLUMN IF NOT EXISTS `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`;

-- 3. Extend `permissions` for dynamic UI grouping, labels, sensitivity, and canonical keys
ALTER TABLE `permissions`
    ADD COLUMN IF NOT EXISTS `perm_key` VARCHAR(100) NULL DEFAULT NULL AFTER `id`,
    ADD COLUMN IF NOT EXISTS `module_label` VARCHAR(80) NULL DEFAULT NULL AFTER `module`,
    ADD COLUMN IF NOT EXISTS `display_name` VARCHAR(120) NULL DEFAULT NULL AFTER `action`,
    ADD COLUMN IF NOT EXISTS `is_sensitive` TINYINT(1) NOT NULL DEFAULT 0 AFTER `description`,
    ADD COLUMN IF NOT EXISTS `sort_order` INT(11) NOT NULL DEFAULT 0 AFTER `is_sensitive`;

UPDATE `permissions` SET `perm_key` = CONCAT(`module`, '.', `action`) WHERE `perm_key` IS NULL;
CREATE UNIQUE INDEX IF NOT EXISTS `uk_perm_key` ON `permissions` (`perm_key`);

-- 4. Extend `company_users` with primary admin protection & instant cache-busting version
ALTER TABLE `company_users`
    ADD COLUMN IF NOT EXISTS `is_primary_admin` TINYINT(1) NOT NULL DEFAULT 0 AFTER `role_id`,
    ADD COLUMN IF NOT EXISTS `permission_version` INT(10) UNSIGNED NOT NULL DEFAULT 1 AFTER `status`,
    ADD COLUMN IF NOT EXISTS `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`;

-- Mark existing company owners as protected Primary Company Admins
UPDATE `company_users` cu
JOIN `companies` c ON c.id = cu.company_id AND c.owner_user_id = cu.user_id
SET cu.is_primary_admin = 1;

-- 5. Multi-role assignments per user per company (preserves company_users.role_id as primary role)
CREATE TABLE IF NOT EXISTS `company_user_roles` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` INT(10) UNSIGNED NOT NULL,
    `user_id` INT(10) UNSIGNED NOT NULL,
    `role_id` INT(10) UNSIGNED NOT NULL,
    `assigned_by` INT(10) UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_cur_comp_user_role` (`company_id`, `user_id`, `role_id`),
    KEY `idx_cur_user` (`user_id`),
    KEY `idx_cur_role` (`role_id`),
    CONSTRAINT `fk_cur_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cur_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cur_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill existing single-role memberships into multi-role table
INSERT IGNORE INTO `company_user_roles` (`company_id`, `user_id`, `role_id`)
SELECT `company_id`, `user_id`, `role_id` FROM `company_users`;

-- 6. Individual user-level permission overrides (explicit allow / explicit deny)
CREATE TABLE IF NOT EXISTS `user_permission_overrides` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` INT(10) UNSIGNED NOT NULL,
    `user_id` INT(10) UNSIGNED NOT NULL,
    `permission_id` INT(10) UNSIGNED NOT NULL,
    `effect` ENUM('allow','deny') NOT NULL,
    `updated_by` INT(10) UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_upo_comp_user_perm` (`company_id`, `user_id`, `permission_id`),
    KEY `idx_upo_user` (`user_id`),
    KEY `idx_upo_perm` (`permission_id`),
    CONSTRAINT `fk_upo_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_upo_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_upo_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Additional user access restrictions (Phase 8: scope, limits, FY, customers, reports, future branch/warehouse)
CREATE TABLE IF NOT EXISTS `user_access_restrictions` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` INT(10) UNSIGNED NOT NULL,
    `user_id` INT(10) UNSIGNED NOT NULL,
    `record_scope` ENUM('all','own') NOT NULL DEFAULT 'all',
    `max_invoice_amount` DECIMAL(15,2) NULL DEFAULT NULL,
    `max_discount_percent` DECIMAL(5,2) NULL DEFAULT NULL,
    `allowed_financial_year_ids` TEXT NULL DEFAULT NULL,
    `allowed_customer_ids` TEXT NULL DEFAULT NULL,
    `allowed_report_keys` TEXT NULL DEFAULT NULL,
    `allowed_branch_ids` TEXT NULL DEFAULT NULL,
    `allowed_warehouse_ids` TEXT NULL DEFAULT NULL,
    `updated_by` INT(10) UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uar_comp_user` (`company_id`, `user_id`),
    KEY `idx_uar_user` (`user_id`),
    CONSTRAINT `fk_uar_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_uar_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. DB-backed active session registry (supports active session listing & remote revocation)
CREATE TABLE IF NOT EXISTS `user_sessions` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id` VARCHAR(128) NOT NULL,
    `user_id` INT(10) UNSIGNED NOT NULL,
    `company_id` INT(10) UNSIGNED NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `logged_in_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_activity_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `revoked_at` DATETIME NULL DEFAULT NULL,
    `revoked_by` INT(10) UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_us_session_id` (`session_id`),
    KEY `idx_us_user` (`user_id`),
    KEY `idx_us_company` (`company_id`),
    KEY `idx_us_revoked` (`revoked_at`),
    CONSTRAINT `fk_us_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Login history audit table
CREATE TABLE IF NOT EXISTS `user_login_history` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT(10) UNSIGNED NULL DEFAULT NULL,
    `company_id` INT(10) UNSIGNED NULL DEFAULT NULL,
    `login_identifier` VARCHAR(150) NOT NULL,
    `status` ENUM('success','failed','blocked') NOT NULL DEFAULT 'success',
    `failure_reason` VARCHAR(120) NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ulh_user` (`user_id`),
    KEY `idx_ulh_company` (`company_id`),
    KEY `idx_ulh_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
