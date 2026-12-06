-- ============================================================================
-- MYSLIP.IN - Rollback Script for Dynamic UPI QR Subscription Payment Tables
-- WARNING: Drops only the two newly added UPI subscription tables.
--          Existing plans, subscriptions, and payment_gateway_transactions
--          remain completely intact.
-- ============================================================================

DROP TABLE IF EXISTS `subscription_payment_requests`;
DROP TABLE IF EXISTS `subscription_payment_settings`;
