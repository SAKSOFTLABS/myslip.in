-- ============================================================================
-- MYSLIP.IN - Rollback Script for Razorpay Gateway Support
-- ============================================================================

ALTER TABLE `payment_gateway_transactions`
    DROP INDEX IF EXISTS `idx_pg_type_status`,
    DROP INDEX IF EXISTS `uk_pg_payment_id`,
    DROP INDEX IF EXISTS `uk_pg_order_id`,
    DROP COLUMN IF EXISTS `activated_subscription_id`,
    DROP COLUMN IF EXISTS `fulfilled_at`,
    DROP COLUMN IF EXISTS `item_name`,
    DROP COLUMN IF EXISTS `bill_template_id`,
    DROP COLUMN IF EXISTS `payment_type`;

ALTER TABLE `subscription_payment_settings`
    DROP COLUMN IF EXISTS `razorpay_webhook_secret`,
    DROP COLUMN IF EXISTS `razorpay_key_secret`,
    DROP COLUMN IF EXISTS `razorpay_key_id`,
    DROP COLUMN IF EXISTS `razorpay_mode`,
    DROP COLUMN IF EXISTS `razorpay_enabled`;
