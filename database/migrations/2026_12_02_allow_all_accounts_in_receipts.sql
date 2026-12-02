-- Allow Receipt Vouchers to reference any Ledger Account Head (not only Customers)
ALTER TABLE `receipts`
    MODIFY COLUMN `customer_id` INT UNSIGNED NULL DEFAULT NULL;

ALTER TABLE `receipts`
    ADD COLUMN `account_id` INT UNSIGNED NULL DEFAULT NULL AFTER `customer_id`,
    ADD INDEX `idx_rec_acc` (`account_id`);
