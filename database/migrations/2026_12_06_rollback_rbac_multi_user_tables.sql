-- ============================================================================
-- MYSLIP.IN - Rollback Script for Advanced User & Permission Management Module
-- WARNING: Only run if rolling back the RBAC multi-user deployment.
--          Existing users, companies, company_users, roles (1..4), and
--          original 43 permissions remain intact.
-- ============================================================================

DROP TABLE IF EXISTS `user_login_history`;
DROP TABLE IF EXISTS `user_sessions`;
DROP TABLE IF EXISTS `user_access_restrictions`;
DROP TABLE IF EXISTS `user_permission_overrides`;
DROP TABLE IF EXISTS `company_user_roles`;

ALTER TABLE `company_users`
    DROP COLUMN IF EXISTS `updated_at`,
    DROP COLUMN IF EXISTS `permission_version`,
    DROP COLUMN IF EXISTS `is_primary_admin`;

ALTER TABLE `permissions`
    DROP INDEX IF EXISTS `uk_perm_key`,
    DROP COLUMN IF EXISTS `sort_order`,
    DROP COLUMN IF EXISTS `is_sensitive`,
    DROP COLUMN IF EXISTS `display_name`,
    DROP COLUMN IF EXISTS `module_label`,
    DROP COLUMN IF EXISTS `perm_key`;

ALTER TABLE `roles`
    DROP COLUMN IF EXISTS `updated_at`,
    DROP COLUMN IF EXISTS `parent_template_id`,
    DROP COLUMN IF EXISTS `is_protected`,
    DROP COLUMN IF EXISTS `slug`;

ALTER TABLE `users`
    DROP INDEX IF EXISTS `uk_users_username`,
    DROP COLUMN IF EXISTS `password_changed_at`,
    DROP COLUMN IF EXISTS `must_change_password`,
    DROP COLUMN IF EXISTS `username`;
