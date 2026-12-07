-- ============================================================================
-- MYSLIP.IN - Razorpay Payment Gateway Integration Migration
-- Supports: Subscription Upgrades, Plan Renewals, and Paid Bill Design Purchases
-- Date: 2026-12-07 (Additive, non-destructive)
-- ============================================================================

-- 1. Extend global `subscription_payment_settings` with Razorpay configuration
ALTER TABLE `subscription_payment_settings`
    ADD COLUMN IF NOT EXISTS `razorpay_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `support_whatsapp`,
    ADD COLUMN IF NOT EXISTS `razorpay_mode` ENUM('live','test') NOT NULL DEFAULT 'live' AFTER `razorpay_enabled`,
    ADD COLUMN IF NOT EXISTS `razorpay_key_id` VARCHAR(120) NOT NULL DEFAULT '' AFTER `razorpay_mode`,
    ADD COLUMN IF NOT EXISTS `razorpay_key_secret` VARCHAR(255) NOT NULL DEFAULT '' AFTER `razorpay_key_id`,
    ADD COLUMN IF NOT EXISTS `razorpay_webhook_secret` VARCHAR(255) DEFAULT NULL AFTER `razorpay_key_secret`;

-- 2. Extend existing `payment_gateway_transactions` to support both Subscriptions and Bill Design Purchases
ALTER TABLE `payment_gateway_transactions`
    MODIFY COLUMN `plan_id` INT(10) UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `payment_type` ENUM('subscription','bill_design') NOT NULL DEFAULT 'subscription' AFTER `user_id`,
    ADD COLUMN IF NOT EXISTS `bill_template_id` INT(10) UNSIGNED NULL DEFAULT NULL AFTER `plan_id`,
    ADD COLUMN IF NOT EXISTS `item_name` VARCHAR(150) NULL DEFAULT NULL AFTER `bill_template_id`,
    ADD COLUMN IF NOT EXISTS `fulfilled_at` DATETIME NULL DEFAULT NULL AFTER `status`,
    ADD COLUMN IF NOT EXISTS `activated_subscription_id` INT(10) UNSIGNED NULL DEFAULT NULL AFTER `fulfilled_at`;

CREATE UNIQUE INDEX IF NOT EXISTS `uk_pg_order_id` ON `payment_gateway_transactions` (`order_id`);
CREATE UNIQUE INDEX IF NOT EXISTS `uk_pg_payment_id` ON `payment_gateway_transactions` (`payment_id`);
CREATE INDEX IF NOT EXISTS `idx_pg_type_status` ON `payment_gateway_transactions` (`payment_type`, `status`);
