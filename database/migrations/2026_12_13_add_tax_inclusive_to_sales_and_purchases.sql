-- MYSLIP.IN Migration: Persist tax_inclusive pricing basis on sales and purchases
-- Ensures historical invoices/bills retain their original pricing basis even if Global Settings are later toggled.
-- Safe & idempotent for both Cloud and Offline (Standalone / LAN) databases.

SET @db_name = DATABASE();

SET @col_sales = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @db_name
      AND TABLE_NAME = 'sales'
      AND COLUMN_NAME = 'tax_inclusive'
);
SET @sql_sales = IF(
    @col_sales = 0,
    'ALTER TABLE `sales` ADD COLUMN `tax_inclusive` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_interstate`',
    'SELECT 1'
);
PREPARE stmt_sales FROM @sql_sales;
EXECUTE stmt_sales;
DEALLOCATE PREPARE stmt_sales;

SET @col_purchases = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @db_name
      AND TABLE_NAME = 'purchases'
      AND COLUMN_NAME = 'tax_inclusive'
);
SET @sql_purchases = IF(
    @col_purchases = 0,
    'ALTER TABLE `purchases` ADD COLUMN `tax_inclusive` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_interstate`',
    'SELECT 1'
);
PREPARE stmt_purchases FROM @sql_purchases;
EXECUTE stmt_purchases;
DEALLOCATE PREPARE stmt_purchases;
