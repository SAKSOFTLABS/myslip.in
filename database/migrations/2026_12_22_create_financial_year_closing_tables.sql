-- ==============================================================================
-- MYSLIP.IN — Financial Year Closing, Provisional Opening & Reconciliation Schema
-- Shared Migration for Cloud SaaS, Offline Standalone, and Offline LAN Editions
-- Indian Financial Year: April 1 to March 31
-- ==============================================================================

-- 1. Extend `financial_years` with lifecycle state, chain linkage, opening snapshot version & closing metadata
ALTER TABLE `financial_years`
    ADD COLUMN IF NOT EXISTS `previous_fy_id` INT UNSIGNED NULL DEFAULT NULL AFTER `company_id`,
    ADD COLUMN IF NOT EXISTS `status` ENUM('active', 'provisional_open', 'closing_in_progress', 'closed', 'reopened') NOT NULL DEFAULT 'active' AFTER `is_closed`,
    ADD COLUMN IF NOT EXISTS `opening_status` ENUM('initial', 'provisional', 'reconciliation_required', 'finalized') NOT NULL DEFAULT 'initial' AFTER `status`,
    ADD COLUMN IF NOT EXISTS `active_opening_version` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `opening_status`,
    ADD COLUMN IF NOT EXISTS `net_profit_loss` DECIMAL(15,2) NULL DEFAULT NULL AFTER `active_opening_version`,
    ADD COLUMN IF NOT EXISTS `profit_transfer_account_id` INT UNSIGNED NULL DEFAULT NULL AFTER `net_profit_loss`,
    ADD COLUMN IF NOT EXISTS `closing_journal_id` INT UNSIGNED NULL DEFAULT NULL AFTER `profit_transfer_account_id`,
    ADD COLUMN IF NOT EXISTS `closed_at` DATETIME NULL DEFAULT NULL AFTER `closing_journal_id`,
    ADD COLUMN IF NOT EXISTS `closed_by` INT UNSIGNED NULL DEFAULT NULL AFTER `closed_at`,
    ADD COLUMN IF NOT EXISTS `reopened_at` DATETIME NULL DEFAULT NULL AFTER `closed_by`,
    ADD COLUMN IF NOT EXISTS `reopened_by` INT UNSIGNED NULL DEFAULT NULL AFTER `reopened_at`,
    ADD COLUMN IF NOT EXISTS `reopen_reason` TEXT NULL AFTER `reopened_by`;

-- 2. Extend `stock_movements` for purchase-batch barcode & future warehouse traceability
ALTER TABLE `stock_movements`
    ADD COLUMN IF NOT EXISTS `item_barcode_id` INT UNSIGNED NULL DEFAULT NULL AFTER `item_id`,
    ADD COLUMN IF NOT EXISTS `barcode` VARCHAR(100) NULL DEFAULT NULL AFTER `item_barcode_id`,
    ADD COLUMN IF NOT EXISTS `warehouse_id` INT UNSIGNED NULL DEFAULT NULL AFTER `barcode`;

-- 3. Extend `ledger_entries.voucher_type` ENUM to support year-end closing entries
ALTER TABLE `ledger_entries`
    MODIFY COLUMN `voucher_type` ENUM('opening', 'sale', 'purchase', 'sales_return', 'purchase_return', 'receipt', 'payment', 'journal', 'fy_closing') NOT NULL;

-- 4. Extend `receipt_allocations` & `payment_allocations` with settlement FY cache
ALTER TABLE `receipt_allocations`
    ADD COLUMN IF NOT EXISTS `receipt_fy_id` INT UNSIGNED NULL DEFAULT NULL AFTER `receipt_id`;

ALTER TABLE `payment_allocations`
    ADD COLUMN IF NOT EXISTS `payment_fy_id` INT UNSIGNED NULL DEFAULT NULL AFTER `payment_id`;

-- 5. Extend `item_barcodes` with originating FY & initial batch quantity
ALTER TABLE `item_barcodes`
    ADD COLUMN IF NOT EXISTS `financial_year_id` INT UNSIGNED NULL DEFAULT NULL AFTER `company_id`,
    ADD COLUMN IF NOT EXISTS `initial_qty` DECIMAL(15,3) NULL DEFAULT NULL AFTER `mrp`;

-- 6. Versioned Opening Snapshot Header
CREATE TABLE IF NOT EXISTS `fy_opening_snapshots` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `financial_year_id` INT UNSIGNED NOT NULL,
    `source_fy_id` INT UNSIGNED NULL DEFAULT NULL,
    `version_no` INT UNSIGNED NOT NULL DEFAULT 1,
    `snapshot_type` ENUM('initial', 'provisional', 'reconciled', 'final') NOT NULL DEFAULT 'provisional',
    `status` ENUM('active', 'superseded') NOT NULL DEFAULT 'active',
    `total_opening_dr` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `total_opening_cr` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `total_receivable_opening` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `total_payable_opening` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `total_stock_qty` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
    `total_stock_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `source_profit_loss` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `trigger_reason` VARCHAR(255) NULL DEFAULT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_fy_snap_ver` (`company_id`, `financial_year_id`, `version_no`),
    INDEX `idx_fy_snap_active` (`company_id`, `financial_year_id`, `status`),
    CONSTRAINT `fk_fysnap_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fysnap_fy` FOREIGN KEY (`financial_year_id`) REFERENCES `financial_years` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Permanent Account Opening Balances per Snapshot Version
CREATE TABLE IF NOT EXISTS `fy_opening_balances` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `financial_year_id` INT UNSIGNED NOT NULL,
    `snapshot_id` INT UNSIGNED NOT NULL,
    `account_id` INT UNSIGNED NOT NULL,
    `account_category` ENUM('assets', 'liabilities', 'capital', 'income', 'expenses') NOT NULL,
    `opening_debit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `opening_credit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `net_signed_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `source_closing_balance` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `delta_from_prev_version` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_fyob_snap_acc` (`snapshot_id`, `account_id`),
    INDEX `idx_fyob_comp_fy_acc` (`company_id`, `financial_year_id`, `account_id`),
    CONSTRAINT `fk_fyob_snap` FOREIGN KEY (`snapshot_id`) REFERENCES `fy_opening_snapshots` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fyob_acc` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Invoice-Wise Customer & Supplier Outstanding Carry-Forward per Snapshot Version
CREATE TABLE IF NOT EXISTS `fy_opening_outstandings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `financial_year_id` INT UNSIGNED NOT NULL,
    `snapshot_id` INT UNSIGNED NOT NULL,
    `party_type` ENUM('customer', 'vendor') NOT NULL,
    `party_id` INT UNSIGNED NOT NULL,
    `account_id` INT UNSIGNED NULL DEFAULT NULL,
    `reference_type` ENUM('sale', 'purchase', 'sales_return', 'purchase_return', 'party_opening', 'unallocated_advance') NOT NULL,
    `reference_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `origin_fy_id` INT UNSIGNED NULL DEFAULT NULL,
    `original_voucher_number` VARCHAR(80) NOT NULL DEFAULT '',
    `original_voucher_date` DATE NULL DEFAULT NULL,
    `due_date` DATE NULL DEFAULT NULL,
    `original_voucher_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `settled_before_fy_start` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `opening_outstanding_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `delta_from_prev_version` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_fyoo_snap_party` (`company_id`, `financial_year_id`, `snapshot_id`, `party_type`, `party_id`),
    INDEX `idx_fyoo_ref` (`company_id`, `reference_type`, `reference_id`),
    CONSTRAINT `fk_fyoo_snap` FOREIGN KEY (`snapshot_id`) REFERENCES `fy_opening_snapshots` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Batch & Barcode Stock Carry-Forward per Snapshot Version
CREATE TABLE IF NOT EXISTS `fy_opening_stock_batches` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `financial_year_id` INT UNSIGNED NOT NULL,
    `snapshot_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `item_barcode_id` INT UNSIGNED NULL DEFAULT NULL,
    `barcode` VARCHAR(100) NULL DEFAULT NULL,
    `origin_fy_id` INT UNSIGNED NULL DEFAULT NULL,
    `purchase_id` INT UNSIGNED NULL DEFAULT NULL,
    `purchase_item_id` INT UNSIGNED NULL DEFAULT NULL,
    `warehouse_id` INT UNSIGNED NULL DEFAULT NULL,
    `opening_qty` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
    `cost_rate` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `valuation_method` ENUM('batch_cost', 'wac') NOT NULL DEFAULT 'wac',
    `opening_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `selling_rate` DECIMAL(15,2) NULL DEFAULT NULL,
    `mrp` DECIMAL(15,2) NULL DEFAULT NULL,
    `delta_qty_from_prev_version` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
    `delta_val_from_prev_version` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_fyosb_snap_item` (`company_id`, `financial_year_id`, `snapshot_id`, `item_id`),
    INDEX `idx_fyosb_barcode` (`company_id`, `financial_year_id`, `barcode`),
    CONSTRAINT `fk_fyosb_snap` FOREIGN KEY (`snapshot_id`) REFERENCES `fy_opening_snapshots` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fyosb_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Prior-Year Reconciliation Adjustment Delta Log
CREATE TABLE IF NOT EXISTS `fy_reconciliation_adjustments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `source_fy_id` INT UNSIGNED NOT NULL,
    `target_fy_id` INT UNSIGNED NOT NULL,
    `from_snapshot_id` INT UNSIGNED NULL DEFAULT NULL,
    `to_snapshot_id` INT UNSIGNED NOT NULL,
    `domain` ENUM('ledger', 'receivable', 'payable', 'stock_batch', 'gst', 'profit_loss') NOT NULL,
    `entity_type` VARCHAR(50) NOT NULL,
    `entity_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `entity_label` VARCHAR(200) NOT NULL DEFAULT '',
    `source_voucher_type` VARCHAR(50) NULL DEFAULT NULL,
    `source_voucher_id` INT UNSIGNED NULL DEFAULT NULL,
    `previous_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `new_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `delta_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `previous_qty` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
    `new_qty` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
    `delta_qty` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
    `impact_severity` ENUM('info', 'warning', 'conflict') NOT NULL DEFAULT 'info',
    `impact_note` TEXT NULL,
    `resolved_status` ENUM('auto_applied', 'needs_review', 'resolved') NOT NULL DEFAULT 'auto_applied',
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_fyra_target_snap` (`company_id`, `target_fy_id`, `to_snapshot_id`),
    INDEX `idx_fyra_severity` (`company_id`, `target_fy_id`, `impact_severity`),
    CONSTRAINT `fk_fyra_to_snap` FOREIGN KEY (`to_snapshot_id`) REFERENCES `fy_opening_snapshots` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Immutable Financial Year Audit Trail
CREATE TABLE IF NOT EXISTS `fy_audit_events` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_id` INT UNSIGNED NOT NULL,
    `financial_year_id` INT UNSIGNED NOT NULL,
    `event_type` VARCHAR(60) NOT NULL,
    `actor_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `reason` TEXT NULL,
    `before_state_json` LONGTEXT NULL,
    `after_state_json` LONGTEXT NULL,
    `checksum_sha256` VARCHAR(64) NOT NULL,
    `ip_address` VARCHAR(50) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_fyae_comp_fy` (`company_id`, `financial_year_id`, `created_at`),
    CONSTRAINT `fk_fyae_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
