<?php
namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\Receipt;
use Exception;
use InvalidArgumentException;

/**
 * MYSLIP.IN — Unified Pre-Order Management Engine (Cloud & Offline Editions)
 *
 * Integrates natively with existing:
 *  - GlobalSettingsService (Enable Pre-Order toggle)
 *  - NumberingEngine ('pre_order', 'receipt', 'sale')
 *  - StockEngine (stock_movements truth + reservation protection)
 *  - AccountingEngine + receipts table (Customer Advances liability — zero premature revenue/GST)
 *  - GstEngine (tax calculation on Sales Draft & finalisation)
 *  - Purchase Batch Barcode System (purchase_items.barcode / item_barcodes — never per-unit serials)
 */
class PreOrderService
{
    public const ADVANCE_ACCOUNT_NAME = 'Customer Advances (Pre-Order)';
    public const PAYMENT_MODES = [
        'cash' => 'Cash',
        'bank' => 'Bank Transfer',
        'upi' => 'UPI',
        'cheque' => 'Cheque',
    ];

    public const BOOKING_STATUSES = [
        'open' => 'Open',
        'partially_allocated' => 'Partially Allocated',
        'fully_allocated' => 'Fully Allocated',
        'partially_converted' => 'Partially Converted',
        'converted' => 'Converted',
        'cancelled' => 'Cancelled',
    ];

    public const ALLOCATION_STATUSES = [
        'not_allocated' => 'Not Allocated',
        'partially_allocated' => 'Partially Allocated',
        'fully_allocated' => 'Fully Allocated',
    ];

    public const PAYMENT_STATUS_LABELS = [
        'unpaid' => 'Pending',
        'partial' => 'Partially Paid',
        'paid' => 'Paid',
    ];

    private static bool $schemaChecked = false;

    /**
     * Idempotently ensure Pre-Order tables and RBAC permissions exist.
     * Never runs DDL inside an active transaction.
     */
    public static function ensureSchemaAndPermissions(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        try {
            $db = Database::getInstance();
            if ($db->getConnection()->inTransaction()) {
                return;
            }

            GlobalSettingsService::ensureTable();
            GlobalSettingsService::ensureNumberingSeriesSchema();
            BarcodeService::ensureSchemaAndPermissions();

            $sqlFile = dirname(__DIR__, 2) . '/database/migrations/2026_12_20_create_pre_order_module_tables.sql';
            if (file_exists($sqlFile)) {
                $sql = (string)file_get_contents($sqlFile);
                $sql = (string)preg_replace('/^\s*--.*$/m', '', $sql);
                foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
                    if ($stmt === '') {
                        continue;
                    }
                    $db->execute($stmt);
                }
            }

            // Seed fine-grained Pre-Order RBAC permissions idempotently
            $perms = [
                ['pre_order.view',           'view',           'View Pre-Orders',             'View Pre-Order list, details, and dashboard', 0, 830],
                ['pre_order.create',         'create',         'Create Pre-Orders',           'Create new Pre-Order vouchers', 0, 831],
                ['pre_order.edit',           'edit',           'Edit Pre-Orders',             'Modify Pre-Order vouchers', 0, 832],
                ['pre_order.cancel',         'cancel',         'Cancel Pre-Orders',           'Cancel Pre-Order vouchers when eligible', 1, 833],
                ['pre_order.add_booking',    'add_booking',    'Manage Customer Bookings',    'Add or edit customer bookings inside a Pre-Order', 0, 834],
                ['pre_order.cancel_booking', 'cancel_booking', 'Cancel Customer Bookings',    'Cancel customer bookings with allocation safeguards', 1, 835],
                ['pre_order.record_payment', 'record_payment', 'Record Pre-Order Payments',   'Record and reverse customer advance payments', 0, 836],
                ['pre_order.view_payments',  'view_payments',  'View Pre-Order Payments',     'View payment history and receipts', 0, 837],
                ['pre_order.allocate_stock', 'allocate_stock', 'Allocate Pre-Order Stock',    'View and allocate purchase batch stock to bookings', 0, 838],
                ['pre_order.generate_draft', 'generate_draft', 'Generate Sales Drafts',       'Generate customer Sales Invoice drafts from allocated stock', 0, 839],
                ['pre_order.view_reports',   'view_reports',   'View Pre-Order Reports',      'Access Pre-Order register and analytical reports', 0, 840],
                ['pre_order.delete',         'delete',         'Delete Pre-Orders',           'Permanently delete Pre-Order vouchers and all related transactions', 1, 841],
            ];

            $hasPermTable = !empty($db->fetchAll("SHOW TABLES LIKE 'permissions'"));
            if ($hasPermTable) {
                $before = (int)$db->fetchValue("SELECT COUNT(*) FROM `permissions` WHERE `module` = 'pre_order'");
                foreach ($perms as $p) {
                    $db->execute(
                        "INSERT IGNORE INTO `permissions` (`perm_key`, `module`, `module_label`, `action`, `display_name`, `description`, `is_sensitive`, `sort_order`)
                         VALUES (:pkey, 'pre_order', 'Pre-Orders', :act, :dname, :descr, :sens, :ord)",
                        ['pkey' => $p[0], 'act' => $p[1], 'dname' => $p[2], 'descr' => $p[3], 'sens' => $p[4], 'ord' => $p[5]]
                    );
                }
                $db->execute(
                    "INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
                     SELECT r.id, p.id FROM `roles` r
                     JOIN `permissions` p ON p.module = 'pre_order'
                     WHERE r.slug = 'company_admin' OR r.is_protected = 1"
                );
                $after = (int)$db->fetchValue("SELECT COUNT(*) FROM `permissions` WHERE `module` = 'pre_order'");
                if ($after > $before) {
                    $db->execute("UPDATE `company_users` SET `permission_version` = `permission_version` + 1");
                    PermissionService::clearCache();
                } elseif (
                    !empty($_SESSION['_rbac_cache']['context']['is_company_admin']) &&
                    (empty($_SESSION['_rbac_cache']['context']['permissions']['pre_order.view']) ||
                     empty($_SESSION['_rbac_cache']['context']['permissions']['pre_order.delete']))
                ) {
                    PermissionService::clearCache();
                }
            }

            self::$schemaChecked = true;
        } catch (\Throwable $e) {
            error_log('PreOrderService::ensureSchemaAndPermissions warning: ' . $e->getMessage());
        }
    }

    /**
     * Get or create the Current Liabilities account for Pre-Order customer advances.
     */
    public static function getCustomerAdvanceAccountId(int $companyId): int
    {
        return AccountingEngine::getOrCreateAccount($companyId, self::ADVANCE_ACCOUNT_NAME, 'liabilities', 10);
    }

    /**
     * Resolve deposit Cash/Bank account for a payment mode (reuses existing Accounts & Sales/Receipt conventions).
     */
    public static function resolveDepositAccountId(int $companyId, string $paymentMode, ?int $preferredAccountId = null): int
    {
        $db = Database::getInstance();
        if ($preferredAccountId !== null && $preferredAccountId > 0) {
            $acc = $db->fetchOne(
                "SELECT `id` FROM `accounts` WHERE `id` = :id AND `company_id` = :cid AND `is_deleted` = 0 AND (`is_cash` = 1 OR `is_bank` = 1) LIMIT 1",
                ['id' => $preferredAccountId, 'cid' => $companyId]
            );
            if ($acc) {
                return (int)$acc['id'];
            }
        }
        $mode = strtolower(trim($paymentMode));
        if ($mode === 'cash') {
            return AccountingEngine::getPrimaryCashAccountId($companyId);
        }
        return AccountingEngine::getPrimaryBankAccountId($companyId);
    }

    /**
     * Log an activity event on a Pre-Order / customer booking timeline.
     */
    public static function logActivity(int $companyId, int $preOrderId, ?int $bookingId, string $eventType, string $title, string $details = '', int $actorId = 0): void
    {
        try {
            $db = Database::getInstance();
            $db->execute(
                "INSERT INTO `pre_order_activities` (`company_id`, `pre_order_id`, `booking_id`, `event_type`, `title`, `details`, `actor_id`, `created_at`)
                 VALUES (:cid, :poid, :bid, :etype, :title, :details, :uid, NOW())",
                [
                    'cid' => $companyId,
                    'poid' => $preOrderId,
                    'bid' => $bookingId,
                    'etype' => $eventType,
                    'title' => mb_substr($title, 0, 155),
                    'details' => $details !== '' ? $details : null,
                    'uid' => $actorId > 0 ? $actorId : null,
                ]
            );
        } catch (\Throwable $e) {
            error_log('PreOrderService::logActivity warning: ' . $e->getMessage());
        }
    }

    /* =========================================================================
     * 1. PRE-ORDER VOUCHER CRUD
     * ========================================================================= */

    public static function createPreOrder(int $companyId, int $fyId, int $userId, array $input): array
    {
        self::ensureSchemaAndPermissions();
        $itemId = (int)($input['item_id'] ?? 0);
        $maxQty = round((float)($input['max_quantity'] ?? 0), 3);
        $defaultRate = round(max(0.0, (float)($input['default_rate'] ?? 0)), 2);
        $preOrderDate = (function_exists('parseDateToDb') ? parseDateToDb((string)($input['pre_order_date'] ?? '')) : null) ?: date('Y-m-d');
        $deliveryDate = function_exists('parseDateToDb') ? parseDateToDb((string)($input['delivery_date'] ?? '')) : null;
        $remarks = trim((string)($input['remarks'] ?? ''));

        if ($itemId <= 0) {
            throw new InvalidArgumentException('Please select a valid item from Item Master.');
        }
        if ($maxQty <= 0) {
            throw new InvalidArgumentException('Maximum Pre-Order Quantity must be greater than zero.');
        }

        $db = Database::getInstance();
        $item = $db->fetchOne(
            "SELECT i.*, COALESCE(u.short_name, 'PCS') AS unit_name
             FROM `items` i LEFT JOIN `units` u ON u.id = i.unit_id
             WHERE i.id = :id AND i.company_id = :cid AND i.is_deleted = 0 LIMIT 1",
            ['id' => $itemId, 'cid' => $companyId]
        );
        if (!$item) {
            throw new InvalidArgumentException('Selected item does not exist in this company.');
        }

        if ($defaultRate <= 0) {
            $defaultRate = round((float)($item['selling_rate'] ?? 0), 2);
        }

        $initialBookings = is_array($input['bookings'] ?? null) ? $input['bookings'] : [];

        $preOrderId = $db->transaction(function (Database $db) use (
            $companyId, $fyId, $userId, $item, $maxQty, $defaultRate, $preOrderDate, $deliveryDate, $remarks, $initialBookings
        ): int {
            $voucherNo = NumberingEngine::getNextNumber($companyId, $fyId, 'pre_order');

            $db->execute(
                "INSERT INTO `pre_orders`
                 (`company_id`, `financial_year_id`, `voucher_number`, `pre_order_date`, `item_id`, `item_code`, `item_name`, `unit_name`, `max_quantity`, `default_rate`, `gst_rate`, `delivery_date`, `remarks`, `status`, `allocation_status`, `created_by`, `updated_by`, `created_at`, `updated_at`)
                 VALUES
                 (:cid, :fyid, :vnum, :pdate, :iid, :icode, :iname, :uname, :mqty, :rate, :gst, :ddate, :rem, 'open', 'not_allocated', :cby, :uby, NOW(), NOW())",
                [
                    'cid' => $companyId,
                    'fyid' => $fyId,
                    'vnum' => $voucherNo,
                    'pdate' => $preOrderDate,
                    'iid' => (int)$item['id'],
                    'icode' => $item['code'] ?: null,
                    'iname' => (string)$item['name'],
                    'uname' => (string)($item['unit_name'] ?: 'PCS'),
                    'mqty' => $maxQty,
                    'rate' => $defaultRate,
                    'gst' => (float)($item['gst_rate'] ?? 0),
                    'ddate' => $deliveryDate ?: null,
                    'rem' => $remarks !== '' ? $remarks : null,
                    'cby' => $userId ?: null,
                    'uby' => $userId ?: null,
                ]
            );
            $poId = (int)$db->lastInsertId();

            self::logActivity($companyId, $poId, null, 'pre_order_created', "Pre-Order {$voucherNo} Created", "Item: {$item['name']} · Max Qty: {$maxQty}", $userId);
            AuditLog::log('Pre-Order Created', 'PreOrders', $poId, ['voucher_number' => $voucherNo, 'item_id' => (int)$item['id'], 'max_quantity' => $maxQty]);

            foreach ($initialBookings as $bRow) {
                if (!is_array($bRow)) continue;
                $cId = (int)($bRow['customer_id'] ?? 0);
                $bQty = round((float)($bRow['quantity'] ?? 0), 3);
                if ($cId <= 0 || $bQty <= 0) continue;
                self::addBookingInternal($db, $companyId, $fyId, $poId, $userId, $bRow);
            }

            self::recalculatePreOrderStatuses($db, $companyId, $poId);
            return $poId;
        });

        return self::getPreOrderWithDetails($companyId, $preOrderId);
    }

    public static function updatePreOrder(int $companyId, int $preOrderId, int $userId, array $input): array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $db->transaction(function (Database $db) use ($companyId, $preOrderId, $userId, $input) {
            $po = $db->fetchOne(
                "SELECT * FROM `pre_orders` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => $preOrderId, 'cid' => $companyId]
            );
            if (!$po) {
                throw new InvalidArgumentException('Pre-Order voucher not found.');
            }
            if ($po['status'] === 'cancelled') {
                throw new InvalidArgumentException('Cancelled Pre-Order vouchers cannot be edited.');
            }

            $bookedQty = (float)$db->fetchValue(
                "SELECT COALESCE(SUM(`quantity`), 0) FROM `pre_order_bookings`
                 WHERE `company_id` = :cid AND `pre_order_id` = :poid AND `booking_status` != 'cancelled'",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );
            $bookingCount = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `pre_order_bookings` WHERE `company_id` = :cid AND `pre_order_id` = :poid AND `booking_status` != 'cancelled'",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );

            $newItemId = (int)($input['item_id'] ?? $po['item_id']);
            if ($newItemId !== (int)$po['item_id'] && $bookingCount > 0) {
                throw new InvalidArgumentException('Cannot change the Pre-Order item because active customer bookings already exist.');
            }

            $newMaxQty = round((float)($input['max_quantity'] ?? $po['max_quantity']), 3);
            if ($newMaxQty <= 0) {
                throw new InvalidArgumentException('Maximum Pre-Order Quantity must be greater than zero.');
            }
            if ($newMaxQty + 0.0001 < $bookedQty) {
                throw new InvalidArgumentException("Cannot reduce Maximum Quantity ({$newMaxQty}) below current Total Booked Quantity ({$bookedQty}). Cancel excess bookings first.");
            }

            $item = $db->fetchOne(
                "SELECT i.*, COALESCE(u.short_name, 'PCS') AS unit_name
                 FROM `items` i LEFT JOIN `units` u ON u.id = i.unit_id
                 WHERE i.id = :id AND i.company_id = :cid AND i.is_deleted = 0 LIMIT 1",
                ['id' => $newItemId, 'cid' => $companyId]
            );
            if (!$item) {
                throw new InvalidArgumentException('Selected item does not exist.');
            }

            $preOrderDate = (function_exists('parseDateToDb') ? parseDateToDb((string)($input['pre_order_date'] ?? '')) : null) ?: $po['pre_order_date'];
            $deliveryDate = array_key_exists('delivery_date', $input)
                ? (function_exists('parseDateToDb') ? parseDateToDb((string)$input['delivery_date']) : null)
                : $po['delivery_date'];
            $defaultRate = round(max(0.0, (float)($input['default_rate'] ?? $po['default_rate'])), 2);
            $remarks = trim((string)($input['remarks'] ?? $po['remarks'] ?? ''));

            $db->execute(
                "UPDATE `pre_orders`
                 SET `pre_order_date` = :pdate, `item_id` = :iid, `item_code` = :icode, `item_name` = :iname,
                     `unit_name` = :uname, `max_quantity` = :mqty, `default_rate` = :rate, `gst_rate` = :gst,
                     `delivery_date` = :ddate, `remarks` = :rem, `updated_by` = :uby, `updated_at` = NOW()
                 WHERE `id` = :id AND `company_id` = :cid",
                [
                    'pdate' => $preOrderDate,
                    'iid' => (int)$item['id'],
                    'icode' => $item['code'] ?: null,
                    'iname' => (string)$item['name'],
                    'uname' => (string)($item['unit_name'] ?: 'PCS'),
                    'mqty' => $newMaxQty,
                    'rate' => $defaultRate,
                    'gst' => (float)($item['gst_rate'] ?? 0),
                    'ddate' => $deliveryDate ?: null,
                    'rem' => $remarks !== '' ? $remarks : null,
                    'uby' => $userId ?: null,
                    'id' => $preOrderId,
                    'cid' => $companyId,
                ]
            );

            self::recalculatePreOrderStatuses($db, $companyId, $preOrderId);
            self::logActivity($companyId, $preOrderId, null, 'pre_order_updated', 'Pre-Order Updated', "Max Qty: {$newMaxQty} · Rate: {$defaultRate}", $userId);
            AuditLog::log('Pre-Order Updated', 'PreOrders', $preOrderId, ['max_quantity' => $newMaxQty, 'default_rate' => $defaultRate]);
        });

        return self::getPreOrderWithDetails($companyId, $preOrderId);
    }

    public static function cancelPreOrder(int $companyId, int $preOrderId, int $userId, string $reason = ''): void
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $db->transaction(function (Database $db) use ($companyId, $preOrderId, $userId, $reason) {
            $po = $db->fetchOne(
                "SELECT * FROM `pre_orders` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => $preOrderId, 'cid' => $companyId]
            );
            if (!$po) {
                throw new InvalidArgumentException('Pre-Order not found.');
            }
            if ($po['status'] === 'cancelled') {
                throw new InvalidArgumentException('Pre-Order is already cancelled.');
            }

            $convertedCnt = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `pre_order_bookings` WHERE `company_id` = :cid AND `pre_order_id` = :poid AND `invoiced_qty` > 0",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );
            if ($convertedCnt > 0) {
                throw new InvalidArgumentException('Cannot cancel Pre-Order because one or more bookings have already been converted to finalised Sales Invoices.');
            }

            $activePayments = (float)$db->fetchValue(
                "SELECT COALESCE(SUM(`amount`), 0) FROM `pre_order_payments` WHERE `company_id` = :cid AND `pre_order_id` = :poid AND `status` = 'active'",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );
            if ($activePayments > 0.009) {
                throw new InvalidArgumentException('Cannot cancel Pre-Order while active customer advance payments exist. Reverse/refund payments first.');
            }

            $openDrafts = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `pre_order_sales_draft_items` di
                 JOIN `pre_order_sales_drafts` d ON d.id = di.draft_id
                 WHERE di.company_id = :cid AND di.pre_order_id = :poid AND d.status = 'draft'",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );
            if ($openDrafts > 0) {
                throw new InvalidArgumentException('Cannot cancel Pre-Order while open Sales Drafts exist. Cancel open drafts first.');
            }

            // Release all unconverted stock reservations
            $db->execute(
                "UPDATE `pre_order_allocations` SET `status` = 'released', `updated_at` = NOW()
                 WHERE `company_id` = :cid AND `pre_order_id` = :poid AND `status` IN ('reserved','draft_created') AND `converted_qty` <= 0",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );

            $cleanReason = trim($reason) !== '' ? trim($reason) : 'Cancelled by user';
            $db->execute(
                "UPDATE `pre_order_bookings`
                 SET `booking_status` = 'cancelled', `allocation_status` = 'not_allocated', `allocated_qty` = 0,
                     `cancelled_reason` = :r, `cancelled_by` = :uid, `cancelled_at` = NOW(), `updated_at` = NOW()
                 WHERE `company_id` = :cid AND `pre_order_id` = :poid AND `booking_status` != 'cancelled'",
                ['r' => $cleanReason, 'uid' => $userId ?: null, 'cid' => $companyId, 'poid' => $preOrderId]
            );

            $db->execute(
                "UPDATE `pre_orders`
                 SET `status` = 'cancelled', `allocation_status` = 'not_allocated',
                     `cancelled_reason` = :r, `cancelled_by` = :uid, `cancelled_at` = NOW(), `updated_by` = :uby, `updated_at` = NOW()
                 WHERE `id` = :id AND `company_id` = :cid",
                ['r' => $cleanReason, 'uid' => $userId ?: null, 'uby' => $userId ?: null, 'id' => $preOrderId, 'cid' => $companyId]
            );

            self::logActivity($companyId, $preOrderId, null, 'pre_order_cancelled', 'Pre-Order Cancelled', $cleanReason, $userId);
            AuditLog::log('Pre-Order Cancelled', 'PreOrders', $preOrderId, ['reason' => $cleanReason]);
        });
    }

    /**
     * Permanently delete a Pre-Order and ALL related transactions atomically:
     *  - Exclusive finalised Sales Invoices (sales, sales_items, stock_movements, ledger_entries,
     *    receipt_allocations, voucher_settlements, voucher_bill_adjustments, delivery_status_records)
     *  - Sales Drafts & Draft Items (exclusive drafts deleted; shared open drafts recalculated)
     *  - Customer Advance Payments, Receipts, Receipt Allocations & Receipt Ledger Entries
     *  - Stock Allocations (releases all reserved purchase batch quantities)
     *  - Pre-Order Delivery Status Records & History
     *  - Pre-Order Activities, Customer Bookings & Pre-Order Header
     */
    public static function deletePreOrder(int $companyId, int $preOrderId, int $userId): array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        return $db->transaction(function (Database $db) use ($companyId, $preOrderId, $userId): array {
            $po = $db->fetchOne(
                "SELECT * FROM `pre_orders` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => $preOrderId, 'cid' => $companyId]
            );
            if (!$po) {
                throw new InvalidArgumentException('Pre-Order not found.');
            }

            $tableExists = static function (string $table) use ($db): bool {
                static $cache = [];
                if (!array_key_exists($table, $cache)) {
                    $cache[$table] = !empty($db->fetchAll("SHOW TABLES LIKE '{$table}'"));
                }
                return $cache[$table];
            };

            $hasSalesReturns = $tableExists('sales_returns');
            $hasReceiptAlloc = $tableExists('receipt_allocations');
            $hasSettlements = $tableExists('voucher_settlements');
            $hasBillAdj = $tableExists('voucher_bill_adjustments');
            $hasDelivery = $tableExists('delivery_status_records');

            // 1. Collect all linked bookings, allocations, payments/receipts, and sales drafts
            $bookings = $db->fetchAll(
                "SELECT `id`, `customer_id` FROM `pre_order_bookings` WHERE `company_id` = :cid AND `pre_order_id` = :poid",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );
            $bookingIds = array_map(static fn($r) => (int)$r['id'], $bookings);
            $touchedCustomerIds = [];
            foreach ($bookings as $b) {
                if (!empty($b['customer_id'])) {
                    $touchedCustomerIds[(int)$b['customer_id']] = true;
                }
            }

            $allocations = $db->fetchAll(
                "SELECT `id` FROM `pre_order_allocations` WHERE `company_id` = :cid AND `pre_order_id` = :poid",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );
            $allocationIds = array_map(static fn($r) => (int)$r['id'], $allocations);

            $payments = $db->fetchAll(
                "SELECT `id`, `receipt_id` FROM `pre_order_payments` WHERE `company_id` = :cid AND `pre_order_id` = :poid",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );
            $receiptIds = [];
            foreach ($payments as $p) {
                if (!empty($p['receipt_id'])) {
                    $receiptIds[(int)$p['receipt_id']] = (int)$p['receipt_id'];
                }
            }

            $draftItemRows = $db->fetchAll(
                "SELECT DISTINCT `draft_id` FROM `pre_order_sales_draft_items` WHERE `company_id` = :cid AND `pre_order_id` = :poid",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );
            $exclusiveDraftIds = [];
            $sharedOpenDraftIds = [];
            $exclusiveSaleIds = [];

            foreach ($draftItemRows as $dr) {
                $draftId = (int)$dr['draft_id'];
                $draft = $db->fetchOne(
                    "SELECT * FROM `pre_order_sales_drafts` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                    ['id' => $draftId, 'cid' => $companyId]
                );
                if (!$draft) {
                    continue;
                }
                if (!empty($draft['customer_id'])) {
                    $touchedCustomerIds[(int)$draft['customer_id']] = true;
                }
                $otherCount = (int)$db->fetchValue(
                    "SELECT COUNT(*) FROM `pre_order_sales_draft_items`
                     WHERE `company_id` = :cid AND `draft_id` = :did AND `pre_order_id` != :poid",
                    ['cid' => $companyId, 'did' => $draftId, 'poid' => $preOrderId]
                );
                if ($otherCount === 0) {
                    $exclusiveDraftIds[] = $draftId;
                    if (!empty($draft['sale_id'])) {
                        $exclusiveSaleIds[(int)$draft['sale_id']] = (int)$draft['sale_id'];
                    }
                } else {
                    if (!empty($draft['sale_id'])) {
                        $invNo = $draft['invoice_number'] ?: ('#' . $draft['sale_id']);
                        throw new InvalidArgumentException(
                            "Cannot delete Pre-Order {$po['voucher_number']} because finalised Sales Invoice {$invNo} combines items from multiple Pre-Orders. Cancel that invoice first."
                        );
                    }
                    $sharedOpenDraftIds[] = $draftId;
                }
            }

            // 2. Delete exclusive finalised Sales Invoices & all their accounting / stock / delivery links
            foreach ($exclusiveSaleIds as $saleId) {
                if ($hasSalesReturns) {
                    $retRow = $db->fetchOne(
                        "SELECT `return_number` FROM `sales_returns` WHERE `company_id` = :cid AND `original_sale_id` = :sid AND `status` != 'cancelled' LIMIT 1",
                        ['cid' => $companyId, 'sid' => $saleId]
                    );
                    if ($retRow) {
                        $retNo = $retRow['return_number'] ?? 'Return';
                        throw new InvalidArgumentException(
                            "Cannot delete Pre-Order {$po['voucher_number']} because Sales Return [{$retNo}] references its finalised invoice. Delete/cancel that return first."
                        );
                    }
                }

                $saleRow = $db->fetchOne(
                    "SELECT `customer_id` FROM `sales` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
                    ['id' => $saleId, 'cid' => $companyId]
                );
                if ($saleRow && !empty($saleRow['customer_id'])) {
                    $touchedCustomerIds[(int)$saleRow['customer_id']] = true;
                }

                if ($hasDelivery) {
                    $db->execute(
                        "DELETE FROM `delivery_status_records` WHERE `company_id` = :cid AND `source_type` = 'sale' AND `source_id` = :sid",
                        ['cid' => $companyId, 'sid' => $saleId]
                    );
                }
                if ($hasReceiptAlloc) {
                    $db->execute(
                        "DELETE FROM `receipt_allocations` WHERE `company_id` = :cid AND `sale_id` = :sid",
                        ['cid' => $companyId, 'sid' => $saleId]
                    );
                }
                if ($hasSettlements) {
                    $db->execute(
                        "DELETE FROM `voucher_settlements` WHERE `company_id` = :cid AND `voucher_type` = 'sale' AND `voucher_id` = :sid",
                        ['cid' => $companyId, 'sid' => $saleId]
                    );
                }
                if ($hasBillAdj) {
                    $db->execute(
                        "DELETE FROM `voucher_bill_adjustments` WHERE `company_id` = :cid AND `voucher_type` = 'sale' AND `voucher_id` = :sid",
                        ['cid' => $companyId, 'sid' => $saleId]
                    );
                }
                $db->execute(
                    "DELETE FROM `stock_movements` WHERE `company_id` = :cid AND `transaction_type` = 'sale' AND `transaction_id` = :sid",
                    ['cid' => $companyId, 'sid' => $saleId]
                );
                $db->execute(
                    "DELETE FROM `ledger_entries` WHERE `company_id` = :cid AND `voucher_type` = 'sale' AND `voucher_id` = :sid",
                    ['cid' => $companyId, 'sid' => $saleId]
                );
                $db->execute(
                    "DELETE FROM `sales_items` WHERE `company_id` = :cid AND `sale_id` = :sid",
                    ['cid' => $companyId, 'sid' => $saleId]
                );
                $db->execute(
                    "DELETE FROM `sales` WHERE `company_id` = :cid AND `id` = :sid",
                    ['cid' => $companyId, 'sid' => $saleId]
                );
            }

            // 3. Delete Sales Draft items for this Pre-Order, remove exclusive drafts, recompute shared drafts
            $db->execute(
                "DELETE FROM `pre_order_sales_draft_items` WHERE `company_id` = :cid AND `pre_order_id` = :poid",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );
            foreach ($exclusiveDraftIds as $draftId) {
                $db->execute(
                    "DELETE FROM `pre_order_sales_drafts` WHERE `company_id` = :cid AND `id` = :did",
                    ['cid' => $companyId, 'did' => $draftId]
                );
            }
            foreach ($sharedOpenDraftIds as $draftId) {
                $sums = $db->fetchOne(
                    "SELECT COALESCE(SUM(`quantity` * `rate`), 0) AS gross_amt,
                            COALESCE(SUM(`taxable_amount`), 0) AS taxable_amt,
                            COALESCE(SUM(`cgst_amount`), 0) AS cgst_amt,
                            COALESCE(SUM(`sgst_amount`), 0) AS sgst_amt,
                            COALESCE(SUM(`igst_amount`), 0) AS igst_amt,
                            COALESCE(SUM(`cgst_amount` + `sgst_amount` + `igst_amount`), 0) AS tax_amt
                     FROM `pre_order_sales_draft_items`
                     WHERE `company_id` = :cid AND `draft_id` = :did",
                    ['cid' => $companyId, 'did' => $draftId]
                );
                $preRound = round((float)($sums['taxable_amt'] ?? 0) + (float)($sums['tax_amt'] ?? 0), 2);
                $grand = round($preRound);
                $roff = round($grand - $preRound, 2);
                $db->execute(
                    "UPDATE `pre_order_sales_drafts`
                     SET `gross_amount` = :gross, `taxable_amount` = :taxable,
                         `cgst_amount` = :cgst, `sgst_amount` = :sgst, `igst_amount` = :igst,
                         `total_tax_amount` = :ttax, `round_off` = :roff, `grand_total` = :grand,
                         `advance_applied` = LEAST(`advance_applied`, :grand2),
                         `updated_at` = NOW()
                     WHERE `id` = :did AND `company_id` = :cid",
                    [
                        'gross' => round((float)($sums['gross_amt'] ?? 0), 2),
                        'taxable' => round((float)($sums['taxable_amt'] ?? 0), 2),
                        'cgst' => round((float)($sums['cgst_amt'] ?? 0), 2),
                        'sgst' => round((float)($sums['sgst_amt'] ?? 0), 2),
                        'igst' => round((float)($sums['igst_amt'] ?? 0), 2),
                        'ttax' => round((float)($sums['tax_amt'] ?? 0), 2),
                        'roff' => $roff,
                        'grand' => $grand,
                        'grand2' => $grand,
                        'did' => $draftId,
                        'cid' => $companyId,
                    ]
                );
            }

            // 4. Delete linked advance Receipt vouchers & their ledger entries
            foreach ($receiptIds as $receiptId) {
                if ($hasReceiptAlloc) {
                    $db->execute(
                        "DELETE FROM `receipt_allocations` WHERE `company_id` = :cid AND `receipt_id` = :rid",
                        ['cid' => $companyId, 'rid' => $receiptId]
                    );
                }
                $db->execute(
                    "DELETE FROM `ledger_entries` WHERE `company_id` = :cid AND `voucher_type` = 'receipt' AND `voucher_id` = :rid",
                    ['cid' => $companyId, 'rid' => $receiptId]
                );
                $db->execute(
                    "DELETE FROM `receipts` WHERE `company_id` = :cid AND `id` = :rid",
                    ['cid' => $companyId, 'rid' => $receiptId]
                );
            }
            $db->execute(
                "DELETE FROM `pre_order_payments` WHERE `company_id` = :cid AND `pre_order_id` = :poid",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );

            // 5. Delete Delivery Status records linked to this Pre-Order (history cascades via FK)
            if ($hasDelivery) {
                $db->execute(
                    "DELETE FROM `delivery_status_records` WHERE `company_id` = :cid AND `source_type` = 'pre_order' AND `source_id` = :poid",
                    ['cid' => $companyId, 'poid' => $preOrderId]
                );
                if (!empty($allocationIds)) {
                    $inPlaceholders = implode(',', array_map('intval', $allocationIds));
                    $db->execute(
                        "DELETE FROM `delivery_status_records` WHERE `company_id` = :cid AND `source_type` = 'pre_order' AND `allocation_id` IN ({$inPlaceholders})",
                        ['cid' => $companyId]
                    );
                }
                if (!empty($bookingIds)) {
                    $inBookings = implode(',', array_map('intval', $bookingIds));
                    $db->execute(
                        "DELETE FROM `delivery_status_records` WHERE `company_id` = :cid AND `source_type` = 'pre_order' AND `source_item_id` IN ({$inBookings})",
                        ['cid' => $companyId]
                    );
                }
            }

            // 6. Delete Allocations, Activities, Bookings, and Pre-Order header
            $db->execute(
                "DELETE FROM `pre_order_allocations` WHERE `company_id` = :cid AND `pre_order_id` = :poid",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );
            $db->execute(
                "DELETE FROM `pre_order_activities` WHERE `company_id` = :cid AND `pre_order_id` = :poid",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );
            $db->execute(
                "DELETE FROM `pre_order_bookings` WHERE `company_id` = :cid AND `pre_order_id` = :poid",
                ['cid' => $companyId, 'poid' => $preOrderId]
            );
            $db->execute(
                "DELETE FROM `pre_orders` WHERE `id` = :id AND `company_id` = :cid",
                ['id' => $preOrderId, 'cid' => $companyId]
            );

            // 7. Reconcile affected customer receivable balances
            if (!empty($touchedCustomerIds) && class_exists(SettlementEngine::class)) {
                foreach (array_keys($touchedCustomerIds) as $custId) {
                    try {
                        SettlementEngine::reconcileCustomerReceivables($companyId, (int)$custId, $db);
                    } catch (\Throwable $e) {
                        // Best-effort sync
                    }
                }
            }

            $summary = [
                'voucher_number' => (string)$po['voucher_number'],
                'item_name' => (string)$po['item_name'],
                'bookings_deleted' => count($bookingIds),
                'payments_deleted' => count($payments),
                'receipts_deleted' => count($receiptIds),
                'allocations_deleted' => count($allocationIds),
                'drafts_deleted' => count($exclusiveDraftIds),
                'sales_deleted' => count($exclusiveSaleIds),
                'shared_drafts_updated' => count($sharedOpenDraftIds),
            ];

            AuditLog::log('Pre-Order Permanently Deleted', 'PreOrders', $preOrderId, $summary + ['deleted_by' => $userId ?: null]);
            return $summary;
        });
    }

    /* =========================================================================
     * 2. CUSTOMER BOOKING MANAGEMENT (CONCURRENCY-SAFE CAPACITY LOCKING)
     * ========================================================================= */

    public static function addBooking(int $companyId, int $fyId, int $preOrderId, int $userId, array $input): array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $bookingId = $db->transaction(function (Database $db) use ($companyId, $fyId, $preOrderId, $userId, $input): int {
            $bid = self::addBookingInternal($db, $companyId, $fyId, $preOrderId, $userId, $input);
            self::recalculatePreOrderStatuses($db, $companyId, $preOrderId);
            return $bid;
        });

        return self::getBookingDetails($companyId, $bookingId);
    }

    private static function addBookingInternal(Database $db, int $companyId, int $fyId, int $preOrderId, int $userId, array $input): int
    {
        // Lock parent Pre-Order row to prevent concurrent overbooking!
        $po = $db->fetchOne(
            "SELECT * FROM `pre_orders` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
            ['id' => $preOrderId, 'cid' => $companyId]
        );
        if (!$po) {
            throw new InvalidArgumentException('Pre-Order voucher not found.');
        }
        if ($po['status'] === 'cancelled') {
            throw new InvalidArgumentException('Cannot add bookings to a cancelled Pre-Order.');
        }

        $customerId = (int)($input['customer_id'] ?? 0);
        $qty = round((float)($input['quantity'] ?? 0), 3);
        if ($customerId <= 0) {
            throw new InvalidArgumentException('Please select a valid customer.');
        }
        if ($qty <= 0) {
            throw new InvalidArgumentException('Booking quantity must be greater than zero.');
        }

        $customer = $db->fetchOne(
            "SELECT * FROM `customers` WHERE `id` = :id AND `company_id` = :cid AND `is_deleted` = 0 LIMIT 1",
            ['id' => $customerId, 'cid' => $companyId]
        );
        if (!$customer) {
            throw new InvalidArgumentException('Selected customer does not exist in this company.');
        }

        $currentBooked = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(`quantity`), 0) FROM `pre_order_bookings`
             WHERE `company_id` = :cid AND `pre_order_id` = :poid AND `booking_status` != 'cancelled'",
            ['cid' => $companyId, 'poid' => $preOrderId]
        );
        $maxQty = (float)$po['max_quantity'];
        $remaining = round($maxQty - $currentBooked, 3);
        if ($qty > $remaining + 0.0001) {
            throw new InvalidArgumentException("Overbooking prevented: requested quantity ({$qty}) exceeds remaining Pre-Order capacity ({$remaining} of {$maxQty}).");
        }

        $rate = isset($input['rate']) && is_numeric($input['rate']) && (float)$input['rate'] >= 0
            ? round((float)$input['rate'], 2)
            : round((float)$po['default_rate'], 2);
        $totalAmount = round($qty * $rate, 2);
        $bookingDate = (function_exists('parseDateToDb') ? parseDateToDb((string)($input['booking_date'] ?? '')) : null) ?: date('Y-m-d');
        $remarks = trim((string)($input['remarks'] ?? ''));

        $db->execute(
            "INSERT INTO `pre_order_bookings`
             (`company_id`, `pre_order_id`, `customer_id`, `customer_name`, `customer_mobile`, `booking_date`, `quantity`, `rate`, `total_amount`, `paid_amount`, `balance_amount`, `payment_status`, `allocated_qty`, `invoiced_qty`, `booking_status`, `allocation_status`, `remarks`, `created_by`, `updated_by`, `created_at`, `updated_at`)
             VALUES
             (:cid, :poid, :cust_id, :cname, :cmob, :bdate, :qty, :rate, :tot, 0.00, :bal, 'unpaid', 0.000, 0.000, 'open', 'not_allocated', :rem, :cby, :uby, NOW(), NOW())",
            [
                'cid' => $companyId,
                'poid' => $preOrderId,
                'cust_id' => $customerId,
                'cname' => (string)$customer['name'],
                'cmob' => $customer['mobile'] ?: null,
                'bdate' => $bookingDate,
                'qty' => $qty,
                'rate' => $rate,
                'tot' => $totalAmount,
                'bal' => $totalAmount,
                'rem' => $remarks !== '' ? $remarks : null,
                'cby' => $userId ?: null,
                'uby' => $userId ?: null,
            ]
        );
        $bookingId = (int)$db->lastInsertId();

        self::logActivity(
            $companyId,
            $preOrderId,
            $bookingId,
            'booking_created',
            "Booking Added — {$customer['name']}",
            "Qty: {$qty} {$po['unit_name']} @ ₹" . number_format($rate, 2) . " (Total: ₹" . number_format($totalAmount, 2) . ")",
            $userId
        );

        // Payment mode rule:
        //   - Cash, UPI, Bank Transfer, Cheque => Paid in full immediately
        //   - Credit => Pending (0 paid by default, or optional partial advance if explicitly entered)
        $payMode = strtolower(trim((string)($input['payment_mode'] ?? 'credit')));
        $rawPaid = round(max(0.0, (float)($input['paid_amount'] ?? 0)), 2);
        $depositAccId = !empty($input['deposit_account_id']) ? (int)$input['deposit_account_id'] : null;

        if (array_key_exists($payMode, self::PAYMENT_MODES)) {
            $initialPaid = $totalAmount;
            if ($initialPaid > 0) {
                self::recordPaymentInternal($db, $companyId, $fyId, $bookingId, $userId, [
                    'amount' => $initialPaid,
                    'payment_mode' => $payMode,
                    'payment_date' => $bookingDate,
                    'deposit_account_id' => $depositAccId,
                    'reference_no' => trim((string)($input['payment_reference'] ?? '')),
                    'remarks' => trim((string)($input['payment_remarks'] ?? 'Pre-Order Booking Payment')),
                ]);
            }
        } else {
            // Credit (Pending): unpaid unless an explicit partial advance (> 0) was entered
            $initialPaid = min($totalAmount, $rawPaid);
            if ($initialPaid > 0) {
                self::recordPaymentInternal($db, $companyId, $fyId, $bookingId, $userId, [
                    'amount' => $initialPaid,
                    'payment_mode' => 'cash',
                    'payment_date' => $bookingDate,
                    'deposit_account_id' => $depositAccId,
                    'reference_no' => trim((string)($input['payment_reference'] ?? '')),
                    'remarks' => trim((string)($input['payment_remarks'] ?? 'Initial Pre-Order Advance (Credit Booking)')),
                ]);
            }
        }

        return $bookingId;
    }

    public static function updateBooking(int $companyId, int $bookingId, int $userId, array $input): array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $db->transaction(function (Database $db) use ($companyId, $bookingId, $userId, $input) {
            $booking = $db->fetchOne(
                "SELECT * FROM `pre_order_bookings` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => $bookingId, 'cid' => $companyId]
            );
            if (!$booking) {
                throw new InvalidArgumentException('Customer booking not found.');
            }
            if ($booking['booking_status'] === 'cancelled') {
                throw new InvalidArgumentException('Cancelled booking cannot be edited.');
            }

            $poId = (int)$booking['pre_order_id'];
            $po = $db->fetchOne(
                "SELECT * FROM `pre_orders` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => $poId, 'cid' => $companyId]
            );

            $newQty = round((float)($input['quantity'] ?? $booking['quantity']), 3);
            if ($newQty <= 0) {
                throw new InvalidArgumentException('Booking quantity must be greater than zero.');
            }
            $minAllowedQty = max((float)$booking['allocated_qty'], (float)$booking['invoiced_qty']);
            if ($newQty + 0.0001 < $minAllowedQty) {
                throw new InvalidArgumentException("Quantity cannot be reduced below already allocated/invoiced quantity ({$minAllowedQty}).");
            }

            $otherBooked = (float)$db->fetchValue(
                "SELECT COALESCE(SUM(`quantity`), 0) FROM `pre_order_bookings`
                 WHERE `company_id` = :cid AND `pre_order_id` = :poid AND `id` != :bid AND `booking_status` != 'cancelled'",
                ['cid' => $companyId, 'poid' => $poId, 'bid' => $bookingId]
            );
            $remaining = round((float)$po['max_quantity'] - $otherBooked, 3);
            if ($newQty > $remaining + 0.0001) {
                throw new InvalidArgumentException("Overbooking prevented: maximum available quantity for this booking is {$remaining}.");
            }

            $newRate = isset($input['rate']) && is_numeric($input['rate']) && (float)$input['rate'] >= 0
                ? round((float)$input['rate'], 2)
                : round((float)$booking['rate'], 2);
            $newTotal = round($newQty * $newRate, 2);
            $paid = (float)$booking['paid_amount'];
            $newBal = max(0.0, round($newTotal - $paid, 2));
            $payStatus = self::computePaymentStatus($newTotal, $paid);
            $remarks = array_key_exists('remarks', $input) ? trim((string)$input['remarks']) : (string)($booking['remarks'] ?? '');

            $db->execute(
                "UPDATE `pre_order_bookings`
                 SET `quantity` = :qty, `rate` = :rate, `total_amount` = :tot, `balance_amount` = :bal,
                     `payment_status` = :pstat, `remarks` = :rem, `updated_by` = :uby, `updated_at` = NOW()
                 WHERE `id` = :id AND `company_id` = :cid",
                [
                    'qty' => $newQty,
                    'rate' => $newRate,
                    'tot' => $newTotal,
                    'bal' => $newBal,
                    'pstat' => $payStatus,
                    'rem' => $remarks !== '' ? $remarks : null,
                    'uby' => $userId ?: null,
                    'id' => $bookingId,
                    'cid' => $companyId,
                ]
            );

            self::recalculateBookingStatuses($db, $companyId, $bookingId);
            self::recalculatePreOrderStatuses($db, $companyId, $poId);
            self::logActivity($companyId, $poId, $bookingId, 'booking_updated', "Booking Updated — {$booking['customer_name']}", "Qty: {$newQty} @ ₹{$newRate}", $userId);
        });

        return self::getBookingDetails($companyId, $bookingId);
    }

    public static function cancelBooking(int $companyId, int $bookingId, int $userId, string $reason = ''): void
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $db->transaction(function (Database $db) use ($companyId, $bookingId, $userId, $reason) {
            $booking = $db->fetchOne(
                "SELECT * FROM `pre_order_bookings` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => $bookingId, 'cid' => $companyId]
            );
            if (!$booking) {
                throw new InvalidArgumentException('Customer booking not found.');
            }
            if ($booking['booking_status'] === 'cancelled') {
                throw new InvalidArgumentException('Booking is already cancelled.');
            }
            if ((float)$booking['invoiced_qty'] > 0) {
                throw new InvalidArgumentException('Cannot cancel a booking that already has finalised Sales Invoices.');
            }

            $activePay = (float)$db->fetchValue(
                "SELECT COALESCE(SUM(`amount`), 0) FROM `pre_order_payments` WHERE `company_id` = :cid AND `booking_id` = :bid AND `status` = 'active'",
                ['cid' => $companyId, 'bid' => $bookingId]
            );
            if ($activePay > 0.009) {
                throw new InvalidArgumentException('Cannot cancel booking while active advance payments exist. Reverse/refund payments first.');
            }

            $openDraftCnt = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `pre_order_sales_draft_items` di
                 JOIN `pre_order_sales_drafts` d ON d.id = di.draft_id
                 WHERE di.company_id = :cid AND di.booking_id = :bid AND d.status = 'draft'",
                ['cid' => $companyId, 'bid' => $bookingId]
            );
            if ($openDraftCnt > 0) {
                throw new InvalidArgumentException('Cannot cancel booking while an open Sales Draft references it. Cancel the Sales Draft first.');
            }

            // Release any unconverted reserved allocations for this booking
            $db->execute(
                "UPDATE `pre_order_allocations` SET `status` = 'released', `updated_at` = NOW()
                 WHERE `company_id` = :cid AND `booking_id` = :bid AND `status` = 'reserved' AND `converted_qty` <= 0",
                ['cid' => $companyId, 'bid' => $bookingId]
            );

            $cleanReason = trim($reason) !== '' ? trim($reason) : 'Cancelled by user';
            $db->execute(
                "UPDATE `pre_order_bookings`
                 SET `booking_status` = 'cancelled', `allocation_status` = 'not_allocated', `allocated_qty` = 0,
                     `cancelled_reason` = :r, `cancelled_by` = :uid, `cancelled_at` = NOW(), `updated_by` = :uby, `updated_at` = NOW()
                 WHERE `id` = :id AND `company_id` = :cid",
                ['r' => $cleanReason, 'uid' => $userId ?: null, 'uby' => $userId ?: null, 'id' => $bookingId, 'cid' => $companyId]
            );

            self::recalculatePreOrderStatuses($db, $companyId, (int)$booking['pre_order_id']);
            self::logActivity($companyId, (int)$booking['pre_order_id'], $bookingId, 'booking_cancelled', "Booking Cancelled — {$booking['customer_name']}", $cleanReason, $userId);
            AuditLog::log('Pre-Order Booking Cancelled', 'PreOrders', $bookingId, ['customer' => $booking['customer_name'], 'reason' => $cleanReason]);
        });
    }

    /* =========================================================================
     * 3. PAYMENT MANAGEMENT (REUSES EXISTING `receipts` + `AccountingEngine`)
     * ========================================================================= */

    public static function recordBookingPayment(int $companyId, int $fyId, int $bookingId, int $userId, array $input): array
    {
        self::ensureSchemaAndPermissions();
        (new Receipt())->ensureSchema();
        $db = Database::getInstance();

        return $db->transaction(function (Database $db) use ($companyId, $fyId, $bookingId, $userId, $input): array {
            return self::recordPaymentInternal($db, $companyId, $fyId, $bookingId, $userId, $input);
        });
    }

    private static function recordPaymentInternal(Database $db, int $companyId, int $fyId, int $bookingId, int $userId, array $input): array
    {
        $booking = $db->fetchOne(
            "SELECT b.*, po.voucher_number, po.item_name
             FROM `pre_order_bookings` b
             JOIN `pre_orders` po ON po.id = b.pre_order_id
             WHERE b.id = :id AND b.company_id = :cid FOR UPDATE",
            ['id' => $bookingId, 'cid' => $companyId]
        );
        if (!$booking) {
            throw new InvalidArgumentException('Customer booking not found.');
        }
        if ($booking['booking_status'] === 'cancelled') {
            throw new InvalidArgumentException('Cannot record payment against a cancelled booking.');
        }

        $amount = round((float)($input['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }
        $balance = round(max(0.0, (float)$booking['total_amount'] - (float)$booking['paid_amount']), 2);
        if ($amount > $balance + 0.01) {
            throw new InvalidArgumentException("Payment amount (₹{$amount}) exceeds booking balance (₹{$balance}).");
        }

        $payMode = strtolower(trim((string)($input['payment_mode'] ?? 'cash')));
        if (!array_key_exists($payMode, self::PAYMENT_MODES)) {
            $payMode = 'cash';
        }
        $payDate = (function_exists('parseDateToDb') ? parseDateToDb((string)($input['payment_date'] ?? '')) : null) ?: date('Y-m-d');
        $refNo = trim((string)($input['reference_no'] ?? ''));
        $remarks = trim((string)($input['remarks'] ?? ''));
        $depositAccountId = self::resolveDepositAccountId($companyId, $payMode, !empty($input['deposit_account_id']) ? (int)$input['deposit_account_id'] : null);
        $advanceAccountId = self::getCustomerAdvanceAccountId($companyId);

        // Create genuine MYSLIP Receipt Voucher so existing Receipt Printing & Reports include it natively!
        $receiptNumber = NumberingEngine::getNextNumber($companyId, $fyId, 'receipt');
        $receiptNote = trim("Pre-Order {$booking['voucher_number']} Advance ({$booking['item_name']})" . ($remarks !== '' ? " — {$remarks}" : ''));
        $chequeNo = $payMode === 'cheque' ? ($refNo ?: null) : null;
        $utrNo = in_array($payMode, ['bank', 'upi'], true) ? ($refNo ?: null) : null;

        $db->execute(
            "INSERT INTO `receipts`
             (`company_id`, `financial_year_id`, `receipt_number`, `receipt_date`, `customer_id`, `account_id`, `deposit_account_id`, `amount`, `payment_mode`, `cheque_no`, `utr_no`, `notes`, `status`, `created_by`)
             VALUES
             (:cid, :fyid, :rnum, :rdate, :cust_id, :acc_id, :dep_id, :amt, :pmode, :chq, :utr, :notes, 'active', :uid)",
            [
                'cid' => $companyId,
                'fyid' => $fyId,
                'rnum' => $receiptNumber,
                'rdate' => $payDate,
                'cust_id' => (int)$booking['customer_id'],
                'acc_id' => $advanceAccountId,
                'dep_id' => $depositAccountId,
                'amt' => $amount,
                'pmode' => $payMode,
                'chq' => $chequeNo,
                'utr' => $utrNo,
                'notes' => $receiptNote,
                'uid' => $userId ?: null,
            ]
        );
        $receiptId = (int)$db->lastInsertId();

        // Double-Entry Advance Accounting: Debit Cash/Bank, Credit Customer Advances (Liability — NOT Sales Revenue or GST!)
        AccountingEngine::postVoucher($companyId, $fyId, 'receipt', $receiptId, $receiptNumber, $payDate, [
            ['account_id' => $depositAccountId, 'debit' => $amount, 'credit' => 0.00, 'narration' => "Pre-Order Advance {$receiptNumber} from {$booking['customer_name']} ({$booking['voucher_number']})"],
            ['account_id' => $advanceAccountId, 'debit' => 0.00, 'credit' => $amount, 'narration' => "Pre-Order Advance {$receiptNumber} — {$booking['customer_name']} ({$booking['voucher_number']})"],
        ]);

        // Link payment record to the Pre-Order booking
        $db->execute(
            "INSERT INTO `pre_order_payments`
             (`company_id`, `pre_order_id`, `booking_id`, `receipt_id`, `receipt_number`, `payment_date`, `payment_mode`, `deposit_account_id`, `amount`, `reference_no`, `remarks`, `status`, `received_by`, `created_at`)
             VALUES
             (:cid, :poid, :bid, :rid, :rnum, :pdate, :pmode, :dep_id, :amt, :ref, :rem, 'active', :uid, NOW())",
            [
                'cid' => $companyId,
                'poid' => (int)$booking['pre_order_id'],
                'bid' => $bookingId,
                'rid' => $receiptId,
                'rnum' => $receiptNumber,
                'pdate' => $payDate,
                'pmode' => $payMode,
                'dep_id' => $depositAccountId,
                'amt' => $amount,
                'ref' => $refNo !== '' ? $refNo : null,
                'rem' => $remarks !== '' ? $remarks : null,
                'uid' => $userId ?: null,
            ]
        );
        $paymentId = (int)$db->lastInsertId();

        self::recalculateBookingPaymentTotals($db, $companyId, $bookingId, $payMode);

        self::logActivity(
            $companyId,
            (int)$booking['pre_order_id'],
            $bookingId,
            'payment_received',
            "Payment Received ({$receiptNumber}) — ₹" . number_format($amount, 2),
            strtoupper($payMode) . ($refNo !== '' ? " · Ref: {$refNo}" : '') . ($remarks !== '' ? " · {$remarks}" : ''),
            $userId
        );
        AuditLog::log('Pre-Order Payment Recorded', 'PreOrders', $bookingId, ['receipt_id' => $receiptId, 'receipt_number' => $receiptNumber, 'amount' => $amount, 'mode' => $payMode]);

        return [
            'id' => $paymentId,
            'receipt_id' => $receiptId,
            'receipt_number' => $receiptNumber,
            'amount' => $amount,
            'payment_mode' => $payMode,
        ];
    }

    public static function reverseBookingPayment(int $companyId, int $paymentId, int $userId): void
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $db->transaction(function (Database $db) use ($companyId, $paymentId, $userId) {
            $pay = $db->fetchOne(
                "SELECT * FROM `pre_order_payments` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => $paymentId, 'cid' => $companyId]
            );
            if (!$pay || $pay['status'] !== 'active') {
                throw new InvalidArgumentException('Active Pre-Order payment record not found.');
            }

            $booking = $db->fetchOne(
                "SELECT * FROM `pre_order_bookings` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => (int)$pay['booking_id'], 'cid' => $companyId]
            );
            if ($booking && (float)$booking['invoiced_qty'] > 0) {
                throw new InvalidArgumentException('Cannot reverse advance payment after booking has already been converted into a finalised Sales Invoice.');
            }

            // Reverse the underlying receipt voucher & ledger entry via existing AccountingEngine
            if (!empty($pay['receipt_id'])) {
                $db->execute(
                    "UPDATE `receipts` SET `status` = 'cancelled' WHERE `id` = :rid AND `company_id` = :cid",
                    ['rid' => (int)$pay['receipt_id'], 'cid' => $companyId]
                );
                AccountingEngine::cancelVoucher($companyId, 'receipt', (int)$pay['receipt_id']);
            }

            $db->execute(
                "UPDATE `pre_order_payments` SET `status` = 'reversed', `reversed_at` = NOW(), `reversed_by` = :uid WHERE `id` = :id AND `company_id` = :cid",
                ['uid' => $userId ?: null, 'id' => $paymentId, 'cid' => $companyId]
            );

            self::recalculateBookingPaymentTotals($db, $companyId, (int)$pay['booking_id']);
            self::logActivity($companyId, (int)$pay['pre_order_id'], (int)$pay['booking_id'], 'payment_reversed', "Payment Reversed ({$pay['receipt_number']}) — ₹" . number_format((float)$pay['amount'], 2), '', $userId);
            AuditLog::log('Pre-Order Payment Reversed', 'PreOrders', $paymentId, ['receipt_number' => $pay['receipt_number'], 'amount' => (float)$pay['amount']]);
        });
    }

    private static function recalculateBookingPaymentTotals(Database $db, int $companyId, int $bookingId, ?string $latestMode = null): void
    {
        $booking = $db->fetchOne(
            "SELECT `total_amount` FROM `pre_order_bookings` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
            ['id' => $bookingId, 'cid' => $companyId]
        );
        if (!$booking) return;

        $total = (float)$booking['total_amount'];
        $paid = round((float)$db->fetchValue(
            "SELECT COALESCE(SUM(`amount`), 0) FROM `pre_order_payments` WHERE `company_id` = :cid AND `booking_id` = :bid AND `status` = 'active'",
            ['cid' => $companyId, 'bid' => $bookingId]
        ), 2);
        $bal = max(0.0, round($total - $paid, 2));
        $pstat = self::computePaymentStatus($total, $paid);

        if ($latestMode === null) {
            $last = $db->fetchOne(
                "SELECT `payment_mode` FROM `pre_order_payments` WHERE `company_id` = :cid AND `booking_id` = :bid AND `status` = 'active' ORDER BY `id` DESC LIMIT 1",
                ['cid' => $companyId, 'bid' => $bookingId]
            );
            $latestMode = $last ? (string)$last['payment_mode'] : null;
        }

        $db->execute(
            "UPDATE `pre_order_bookings`
             SET `paid_amount` = :paid, `balance_amount` = :bal, `payment_status` = :pstat, `last_payment_mode` = :lmode, `updated_at` = NOW()
             WHERE `id` = :id AND `company_id` = :cid",
            ['paid' => $paid, 'bal' => $bal, 'pstat' => $pstat, 'lmode' => $latestMode, 'id' => $bookingId, 'cid' => $companyId]
        );
    }

    public static function computePaymentStatus(float $totalAmount, float $paidAmount): string
    {
        if ($totalAmount <= 0 || $paidAmount <= 0.009) {
            return 'unpaid';
        }
        if ($paidAmount + 0.009 >= $totalAmount) {
            return 'paid';
        }
        return 'partial';
    }

    /* =========================================================================
     * 4. PURCHASE BATCH BARCODE STOCK ALLOCATION & RESERVATION PROTECTION
     * ========================================================================= */

    /**
     * Total active reserved (unconverted) quantity across all Pre-Orders for an item.
     */
    public static function getReservedQtyForItem(int $companyId, int $itemId): float
    {
        if ($companyId <= 0 || $itemId <= 0) {
            return 0.0;
        }
        try {
            $db = Database::getInstance();
            $val = $db->fetchValue(
                "SELECT COALESCE(SUM(GREATEST(0, `allocated_qty` - `converted_qty`)), 0)
                 FROM `pre_order_allocations`
                 WHERE `company_id` = :cid AND `item_id` = :iid AND `status` IN ('reserved', 'draft_created')",
                ['cid' => $companyId, 'iid' => $itemId]
            );
            return round(max(0.0, (float)$val), 3);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * Reserved quantity for a specific purchase batch barcode.
     */
    public static function getReservedQtyForBarcode(int $companyId, int $itemId, string $barcode): float
    {
        $bc = trim($barcode);
        if ($companyId <= 0 || $itemId <= 0 || $bc === '') {
            return 0.0;
        }
        try {
            $db = Database::getInstance();
            $val = $db->fetchValue(
                "SELECT COALESCE(SUM(GREATEST(0, `allocated_qty` - `converted_qty`)), 0)
                 FROM `pre_order_allocations`
                 WHERE `company_id` = :cid AND `item_id` = :iid AND LOWER(TRIM(`barcode`)) = LOWER(:bc)
                   AND `status` IN ('reserved', 'draft_created')",
                ['cid' => $companyId, 'iid' => $itemId, 'bc' => $bc]
            );
            return round(max(0.0, (float)$val), 3);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * Enforce that ordinary Sales Entry cannot sell stock reserved for Pre-Orders!
     * Called inside SalesController::store() and update().
     */
    public static function validateOrdinarySaleStockAvailability(int $companyId, array $processedItems, ?int $excludeSaleId = null): void
    {
        if ($companyId <= 0 || !GlobalSettingsService::isPreOrderEnabled($companyId) || empty($processedItems)) {
            return;
        }

        $db = Database::getInstance();
        $qtyByItem = [];
        $nameByItem = [];
        $qtyByItemBarcode = [];

        foreach ($processedItems as $it) {
            $iid = (int)($it['item_id'] ?? 0);
            $q = (float)($it['quantity'] ?? 0);
            if ($iid <= 0 || $q <= 0) continue;
            $qtyByItem[$iid] = ($qtyByItem[$iid] ?? 0.0) + $q;
            $nameByItem[$iid] = (string)($it['item_name'] ?? 'Item');
            $bc = trim((string)($it['barcode'] ?? ''));
            if ($bc !== '') {
                $k = $iid . '::' . strtolower($bc);
                $qtyByItemBarcode[$k] = [
                    'item_id' => $iid,
                    'barcode' => $bc,
                    'qty' => ($qtyByItemBarcode[$k]['qty'] ?? 0.0) + $q,
                ];
            }
        }

        foreach ($qtyByItem as $iid => $reqQty) {
            $reserved = self::getReservedQtyForItem($companyId, $iid);
            if ($reserved <= 0.0001) {
                continue;
            }
            $currentStock = StockEngine::getItemStock($companyId, $iid);
            if ($excludeSaleId !== null && $excludeSaleId > 0) {
                $oldSaleQty = (float)$db->fetchValue(
                    "SELECT COALESCE(SUM(`qty_out`), 0) FROM `stock_movements`
                     WHERE `company_id` = :cid AND `transaction_type` = 'sale' AND `transaction_id` = :sid AND `item_id` = :iid AND `is_cancelled` = 0",
                    ['cid' => $companyId, 'sid' => $excludeSaleId, 'iid' => $iid]
                );
                $currentStock += $oldSaleQty;
            }
            $freeStock = round($currentStock - $reserved, 3);
            if ($reqQty > $freeStock + 0.0001) {
                $availStr = max(0, $freeStock);
                throw new Exception(
                    "Stock reserved for Pre-Orders: \"{$nameByItem[$iid]}\" has {$reserved} unit(s) reserved for Pre-Orders (Total Stock: {$currentStock}, Free Available for Ordinary Sale: {$availStr}, Requested: {$reqQty})."
                );
            }
        }

        // Also protect specific Purchase Batch Barcodes with active reservations
        foreach ($qtyByItemBarcode as $entry) {
            $iid = $entry['item_id'];
            $bc = $entry['barcode'];
            $reqQty = $entry['qty'];
            $bcReserved = self::getReservedQtyForBarcode($companyId, $iid, $bc);
            if ($bcReserved <= 0.0001) {
                continue;
            }
            $batchInfo = self::getBarcodeBatchStats($companyId, $iid, $bc, $excludeSaleId);
            if ($batchInfo['original_qty'] > 0 && $reqQty > $batchInfo['available_qty'] + 0.0001) {
                throw new Exception(
                    "Barcode [{$bc}] for \"{$nameByItem[$iid]}\" has {$bcReserved} unit(s) reserved for Pre-Orders (Batch Qty: {$batchInfo['original_qty']}, Sold: {$batchInfo['sold_qty']}, Reserved: {$bcReserved}, Free Available: {$batchInfo['available_qty']})."
                );
            }
        }
    }

    /**
     * Derive Original / Reserved / Sold / Available quantities for a Purchase Batch Barcode.
     * Uses purchase_items, pre_order_allocations, and sales_items as single source of truth.
     */
    public static function getBarcodeBatchStats(int $companyId, int $itemId, string $barcode, ?int $excludeSaleId = null): array
    {
        $db = Database::getInstance();
        $bc = trim($barcode);
        $hasPiBarcode = BarcodeService::hasPurchaseItemBarcodeColumn();

        $origQty = 0.0;
        if ($hasPiBarcode && $bc !== '') {
            $origQty = (float)$db->fetchValue(
                "SELECT COALESCE(SUM(pi.quantity), 0)
                 FROM `purchase_items` pi
                 JOIN `purchases` p ON p.id = pi.purchase_id
                 WHERE pi.company_id = :cid AND pi.item_id = :iid AND p.status = 'active'
                   AND LOWER(TRIM(COALESCE(pi.barcode, ''))) = LOWER(:bc)",
                ['cid' => $companyId, 'iid' => $itemId, 'bc' => $bc]
            );
        }

        $reservedQty = self::getReservedQtyForBarcode($companyId, $itemId, $bc);

        $saleSql = "SELECT COALESCE(SUM(si.quantity), 0)
                    FROM `sales_items` si
                    JOIN `sales` s ON s.id = si.sale_id
                    WHERE si.company_id = :cid AND si.item_id = :iid AND s.status = 'active'
                      AND LOWER(TRIM(COALESCE(si.barcode, ''))) = LOWER(:bc)";
        $saleParams = ['cid' => $companyId, 'iid' => $itemId, 'bc' => $bc];
        if ($excludeSaleId !== null && $excludeSaleId > 0) {
            $saleSql .= " AND s.id != :ex_sid";
            $saleParams['ex_sid'] = $excludeSaleId;
        }
        $soldQty = (float)$db->fetchValue($saleSql, $saleParams);
        $availQty = round(max(0.0, $origQty - $reservedQty - $soldQty), 3);

        return [
            'barcode' => $bc,
            'original_qty' => round($origQty, 3),
            'reserved_qty' => round($reservedQty, 3),
            'sold_qty' => round($soldQty, 3),
            'available_qty' => $availQty,
        ];
    }

    /**
     * Automatically allocate stock from a saved Purchase Voucher to oldest eligible Pre-Order bookings.
     * - Payment-independent (unpaid, partial, paid ALL eligible)
     * - Deterministic priority: oldest booking_date -> created_at -> voucher_number -> booking id
     * - Concurrency-safe (FOR UPDATE) and idempotent (re-running never duplicates allocations!)
     * - Preserves actual Purchase Batch Barcode from purchase_items.barcode / items.barcode
     */
    public static function allocateFromPurchase(int $companyId, int $purchaseId, int $userId = 0): array
    {
        if ($companyId <= 0 || $purchaseId <= 0 || !GlobalSettingsService::isPreOrderEnabled($companyId)) {
            return ['allocated_count' => 0, 'allocated_qty' => 0.0, 'allocations' => []];
        }

        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $runFn = function (Database $db) use ($companyId, $purchaseId, $userId): array {
            $purchase = $db->fetchOne(
                "SELECT * FROM `purchases` WHERE `id` = :id AND `company_id` = :cid AND `status` = 'active' FOR UPDATE",
                ['id' => $purchaseId, 'cid' => $companyId]
            );
            if (!$purchase) {
                return ['allocated_count' => 0, 'allocated_qty' => 0.0, 'allocations' => []];
            }

            $purchaseItems = $db->fetchAll(
                "SELECT pi.*, i.barcode AS item_master_barcode
                 FROM `purchase_items` pi
                 LEFT JOIN `items` i ON i.id = pi.item_id
                 WHERE pi.purchase_id = :pid AND pi.company_id = :cid
                 ORDER BY pi.id ASC FOR UPDATE",
                ['pid' => $purchaseId, 'cid' => $companyId]
            );

            $createdAllocations = [];
            $totalAllocatedQty = 0.0;
            $touchedPreOrders = [];

            foreach ($purchaseItems as $pi) {
                $itemId = (int)$pi['item_id'];
                $piId = (int)$pi['id'];
                $piQty = round((float)$pi['quantity'], 3);
                if ($itemId <= 0 || $piQty <= 0) {
                    continue;
                }

                // Actual Purchase Batch Barcode (falls back to item master barcode if row barcode not set)
                $batchBarcode = trim((string)($pi['barcode'] ?? ''));
                if ($batchBarcode === '') {
                    $batchBarcode = trim((string)($pi['item_master_barcode'] ?? ''));
                }

                // Idempotency: subtract quantity ALREADY allocated from this exact purchase_item_id
                $alreadyAllocOnPi = (float)$db->fetchValue(
                    "SELECT COALESCE(SUM(`allocated_qty`), 0) FROM `pre_order_allocations`
                     WHERE `company_id` = :cid AND `purchase_item_id` = :piid AND `status` != 'released'",
                    ['cid' => $companyId, 'piid' => $piId]
                );
                $batchFreeQty = round(max(0.0, $piQty - $alreadyAllocOnPi), 3);

                // Also bound by real-time StockEngine free stock so we NEVER over-allocate beyond net inventory
                $netStock = StockEngine::getItemStock($companyId, $itemId);
                $itemReserved = self::getReservedQtyForItem($companyId, $itemId);
                $netFreeQty = round(max(0.0, $netStock - $itemReserved), 3);
                $availableForAlloc = round(min($batchFreeQty, $netFreeQty), 3);

                if ($availableForAlloc <= 0.0001) {
                    continue;
                }

                // Deterministic FIFO priority across ALL payment statuses (Pending, Partial, Paid equally eligible!)
                $bookings = $db->fetchAll(
                    "SELECT b.*, po.voucher_number
                     FROM `pre_order_bookings` b
                     JOIN `pre_orders` po ON po.id = b.pre_order_id
                     WHERE b.company_id = :cid
                       AND po.company_id = :cid2
                       AND po.item_id = :iid
                       AND po.status != 'cancelled'
                       AND b.booking_status != 'cancelled'
                       AND b.quantity > b.allocated_qty
                     ORDER BY b.booking_date ASC, b.created_at ASC, po.voucher_number ASC, b.id ASC
                     FOR UPDATE",
                    ['cid' => $companyId, 'cid2' => $companyId, 'iid' => $itemId]
                );

                foreach ($bookings as $b) {
                    if ($availableForAlloc <= 0.0001) {
                        break;
                    }
                    $needQty = round(max(0.0, (float)$b['quantity'] - (float)$b['allocated_qty']), 3);
                    if ($needQty <= 0.0001) {
                        continue;
                    }

                    $allocQty = round(min($needQty, $availableForAlloc), 3);
                    if ($allocQty <= 0.0001) {
                        continue;
                    }

                    $db->execute(
                        "INSERT INTO `pre_order_allocations`
                         (`company_id`, `pre_order_id`, `booking_id`, `item_id`, `purchase_id`, `purchase_item_id`, `purchase_number`, `barcode`, `allocated_qty`, `drafted_qty`, `converted_qty`, `status`, `allocated_by`, `created_at`, `updated_at`)
                         VALUES
                         (:cid, :poid, :bid, :iid, :pid, :piid, :pnum, :bc, :aqty, 0.000, 0.000, 'reserved', :uid, NOW(), NOW())",
                        [
                            'cid' => $companyId,
                            'poid' => (int)$b['pre_order_id'],
                            'bid' => (int)$b['id'],
                            'iid' => $itemId,
                            'pid' => $purchaseId,
                            'piid' => $piId,
                            'pnum' => (string)$purchase['purchase_number'],
                            'bc' => $batchBarcode !== '' ? $batchBarcode : null,
                            'aqty' => $allocQty,
                            'uid' => $userId ?: null,
                        ]
                    );
                    $allocId = (int)$db->lastInsertId();

                    self::recalculateBookingStatuses($db, $companyId, (int)$b['id']);
                    $touchedPreOrders[(int)$b['pre_order_id']] = true;

                    self::logActivity(
                        $companyId,
                        (int)$b['pre_order_id'],
                        (int)$b['id'],
                        'stock_allocated',
                        "Stock Allocated — {$allocQty} units",
                        "From Purchase {$purchase['purchase_number']}" . ($batchBarcode !== '' ? " · Batch Barcode: {$batchBarcode}" : ''),
                        $userId
                    );

                    $createdAllocations[] = [
                        'allocation_id' => $allocId,
                        'pre_order_id' => (int)$b['pre_order_id'],
                        'booking_id' => (int)$b['id'],
                        'customer_name' => $b['customer_name'],
                        'barcode' => $batchBarcode,
                        'allocated_qty' => $allocQty,
                    ];
                    $totalAllocatedQty = round($totalAllocatedQty + $allocQty, 3);
                    $availableForAlloc = round($availableForAlloc - $allocQty, 3);
                }
            }

            foreach (array_keys($touchedPreOrders) as $poId) {
                self::recalculatePreOrderStatuses($db, $companyId, (int)$poId);
            }

            return [
                'allocated_count' => count($createdAllocations),
                'allocated_qty' => $totalAllocatedQty,
                'allocations' => $createdAllocations,
            ];
        };

        return $db->getConnection()->inTransaction() ? $runFn($db) : $db->transaction($runFn);
    }

    /**
     * Manual "Allocate Available Stock" trigger for an existing Pre-Order voucher (checks all active purchase batches for its item).
     */
    public static function allocateAvailableStockForPreOrder(int $companyId, int $preOrderId, int $userId = 0): array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        $po = $db->fetchOne(
            "SELECT * FROM `pre_orders` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
            ['id' => $preOrderId, 'cid' => $companyId]
        );
        if (!$po || $po['status'] === 'cancelled') {
            throw new InvalidArgumentException('Active Pre-Order not found.');
        }

        $purchases = $db->fetchAll(
            "SELECT DISTINCT p.id
             FROM `purchases` p
             JOIN `purchase_items` pi ON pi.purchase_id = p.id
             WHERE p.company_id = :cid AND p.status = 'active' AND pi.item_id = :iid
             ORDER BY p.purchase_date ASC, p.id ASC",
            ['cid' => $companyId, 'iid' => (int)$po['item_id']]
        );

        $totalCount = 0;
        $totalQty = 0.0;
        foreach ($purchases as $p) {
            $res = self::allocateFromPurchase($companyId, (int)$p['id'], $userId);
            $totalCount += $res['allocated_count'];
            $totalQty = round($totalQty + $res['allocated_qty'], 3);
        }

        return ['allocated_count' => $totalCount, 'allocated_qty' => $totalQty];
    }

    /**
     * Safely reconcile Pre-Order allocations when a Purchase Voucher is cancelled, edited, or deleted.
     * Blocks silently removing allocations already linked to finalised Sales Invoices or open Sales Drafts.
     */
    public static function reconcilePurchaseReversal(Database $db, int $companyId, int $purchaseId, int $userId = 0): void
    {
        try {
            $allocs = $db->fetchAll(
                "SELECT * FROM `pre_order_allocations`
                 WHERE `company_id` = :cid AND `purchase_id` = :pid AND `status` != 'released'
                 FOR UPDATE",
                ['cid' => $companyId, 'pid' => $purchaseId]
            );
            if (empty($allocs)) {
                return;
            }

            foreach ($allocs as $a) {
                if ((float)$a['converted_qty'] > 0 || $a['status'] === 'converted') {
                    throw new Exception('Cannot modify or cancel this Purchase Bill because its batch stock has already been converted into a finalised Pre-Order Sales Invoice.');
                }
                if ((float)$a['drafted_qty'] > 0 || $a['status'] === 'draft_created') {
                    throw new Exception('Cannot modify or cancel this Purchase Bill while an open Pre-Order Sales Draft references its allocated stock. Cancel the Sales Draft first.');
                }
            }

            $touchedBookings = [];
            $touchedPos = [];
            foreach ($allocs as $a) {
                $db->execute(
                    "UPDATE `pre_order_allocations` SET `status` = 'released', `updated_at` = NOW() WHERE `id` = :id AND `company_id` = :cid",
                    ['id' => (int)$a['id'], 'cid' => $companyId]
                );
                $touchedBookings[(int)$a['booking_id']] = true;
                $touchedPos[(int)$a['pre_order_id']] = true;
                self::logActivity($companyId, (int)$a['pre_order_id'], (int)$a['booking_id'], 'allocation_released', 'Stock Allocation Released', "Source purchase bill was modified/cancelled.", $userId);
            }

            foreach (array_keys($touchedBookings) as $bid) {
                self::recalculateBookingStatuses($db, $companyId, (int)$bid);
            }
            foreach (array_keys($touchedPos) as $poid) {
                self::recalculatePreOrderStatuses($db, $companyId, (int)$poid);
            }
        } catch (Exception $e) {
            if (str_contains($e->getMessage(), 'Cannot modify or cancel')) {
                throw $e;
            }
            // Table may not exist yet on fresh installations without Pre-Order activated
        }
    }

    /* =========================================================================
     * 5. CUSTOMER-WISE SALES DRAFT GENERATION & FINALISATION
     * ========================================================================= */

    /**
     * Generate customer-wise Sales Invoice Drafts for all eligible allocated bookings in a Pre-Order
     * (or optionally for a single customer across one or multiple compatible Pre-Orders!).
     * Never auto-finalises Sales Invoices!
     */
    public static function generateSalesDrafts(int $companyId, int $fyId, int $userId, ?int $preOrderId = null, ?int $customerId = null): array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        return $db->transaction(function (Database $db) use ($companyId, $fyId, $userId, $preOrderId, $customerId): array {
            $sql = "SELECT a.*, b.customer_id, b.customer_name, b.rate AS booking_rate, b.quantity AS booking_qty,
                           b.paid_amount AS booking_paid, b.total_amount AS booking_total,
                           po.item_name, po.unit_name, po.gst_rate AS po_gst_rate, po.voucher_number,
                           i.hsn_sac, i.gst_rate AS item_gst_rate
                    FROM `pre_order_allocations` a
                    JOIN `pre_order_bookings` b ON b.id = a.booking_id
                    JOIN `pre_orders` po ON po.id = a.pre_order_id
                    LEFT JOIN `items` i ON i.id = a.item_id
                    WHERE a.company_id = :cid
                      AND a.status IN ('reserved', 'draft_created')
                      AND (a.allocated_qty - a.drafted_qty - a.converted_qty) > 0.0001
                      AND b.booking_status != 'cancelled'";
            $params = ['cid' => $companyId];
            if ($preOrderId !== null && $preOrderId > 0) {
                $sql .= " AND a.pre_order_id = :poid";
                $params['poid'] = $preOrderId;
            }
            if ($customerId !== null && $customerId > 0) {
                $sql .= " AND b.customer_id = :cust_id";
                $params['cust_id'] = $customerId;
            }
            $sql .= " ORDER BY b.customer_id ASC, a.id ASC FOR UPDATE";

            $eligible = $db->fetchAll($sql, $params);
            if (empty($eligible)) {
                throw new InvalidArgumentException('No eligible newly allocated quantities found to generate Sales Drafts.');
            }

            $company = $db->fetchOne("SELECT * FROM `companies` WHERE `id` = :cid LIMIT 1", ['cid' => $companyId]) ?: [];
            $gstEnabled = !empty($company['gst_enabled']) && (int)$company['gst_enabled'] === 1;
            $companyStateCode = (string)($company['state_code'] ?? '27');
            $taxInclusive = $gstEnabled && GlobalSettingsService::isSalesTaxInclusive($companyId);

            // Group eligible allocations by customer_id
            $byCustomer = [];
            foreach ($eligible as $row) {
                $byCustomer[(int)$row['customer_id']][] = $row;
            }

            $createdDrafts = [];
            foreach ($byCustomer as $custId => $allocRows) {
                $customer = $db->fetchOne(
                    "SELECT * FROM `customers` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
                    ['id' => $custId, 'cid' => $companyId]
                );
                if (!$customer) continue;

                $isInterstate = GstEngine::isInterstate($companyStateCode, (string)($customer['state_code'] ?: '27'));
                $grossTotal = 0.0;
                $taxableTotal = 0.0;
                $cgstTotal = 0.0;
                $sgstTotal = 0.0;
                $igstTotal = 0.0;
                $draftLines = [];
                $advancePoolByBooking = [];

                foreach ($allocRows as $ar) {
                    $qty = round((float)$ar['allocated_qty'] - (float)$ar['drafted_qty'] - (float)$ar['converted_qty'], 3);
                    if ($qty <= 0.0001) continue;

                    $rate = round((float)$ar['booking_rate'], 2);
                    $gstRate = $gstEnabled ? (float)($ar['item_gst_rate'] ?? $ar['po_gst_rate'] ?? 0) : 0.0;
                    $comp = GstEngine::computeLineItem($qty, $rate, 0.0, 0.0, $gstRate, $isInterstate, $gstEnabled, 'percent', $taxInclusive);

                    $grossTotal += $comp['gross_amount'];
                    $taxableTotal += $comp['taxable_amount'];
                    $cgstTotal += $comp['cgst_amount'];
                    $sgstTotal += $comp['sgst_amount'];
                    $igstTotal += $comp['igst_amount'];

                    $draftLines[] = [
                        'pre_order_id' => (int)$ar['pre_order_id'],
                        'booking_id' => (int)$ar['booking_id'],
                        'allocation_id' => (int)$ar['id'],
                        'item_id' => (int)$ar['item_id'],
                        'item_name' => (string)$ar['item_name'],
                        'hsn_sac' => $ar['hsn_sac'] ?: null,
                        'barcode' => $ar['barcode'] ?: null,
                        'quantity' => $qty,
                        'unit_name' => (string)($ar['unit_name'] ?: 'PCS'),
                        'rate' => $rate,
                        'gst_rate' => $comp['gst_rate'],
                        'taxable_amount' => $comp['taxable_amount'],
                        'cgst_rate' => $comp['cgst_rate'],
                        'cgst_amount' => $comp['cgst_amount'],
                        'sgst_rate' => $comp['sgst_rate'],
                        'sgst_amount' => $comp['sgst_amount'],
                        'igst_rate' => $comp['igst_rate'],
                        'igst_amount' => $comp['igst_amount'],
                        'total_amount' => $comp['total_amount'],
                        'voucher_number' => (string)$ar['voucher_number'],
                    ];

                    // Compute unused customer advance on this booking
                    $bid = (int)$ar['booking_id'];
                    if (!isset($advancePoolByBooking[$bid])) {
                        $usedAdv = (float)$db->fetchValue(
                            "SELECT COALESCE(SUM(d.advance_applied), 0)
                             FROM `pre_order_sales_drafts` d
                             WHERE d.company_id = :cid AND d.status IN ('draft','finalised')
                               AND d.id IN (SELECT DISTINCT draft_id FROM `pre_order_sales_draft_items` WHERE company_id = :cid2 AND booking_id = :bid)",
                            ['cid' => $companyId, 'cid2' => $companyId, 'bid' => $bid]
                        );
                        $advancePoolByBooking[$bid] = max(0.0, round((float)$ar['booking_paid'] - $usedAdv, 2));
                    }
                }

                if (empty($draftLines)) continue;

                $totalTax = round($cgstTotal + $sgstTotal + $igstTotal, 2);
                $preRound = round($taxableTotal + $totalTax, 2);
                $grandTotal = round($preRound);
                $roundOff = round($grandTotal - $preRound, 2);
                $availAdvance = round(array_sum($advancePoolByBooking), 2);
                $advanceApplied = min($grandTotal, $availAdvance);

                $nextSeq = ((int)$db->fetchValue("SELECT COUNT(*) FROM `pre_order_sales_drafts` WHERE `company_id` = :cid", ['cid' => $companyId])) + 1;
                $draftNo = 'DRF-' . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT);
                $poRefs = implode(', ', array_unique(array_column($draftLines, 'voucher_number')));

                $db->execute(
                    "INSERT INTO `pre_order_sales_drafts`
                     (`company_id`, `financial_year_id`, `draft_number`, `draft_date`, `customer_id`, `customer_name`, `payment_mode`, `gross_amount`, `taxable_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`, `total_tax_amount`, `round_off`, `grand_total`, `advance_applied`, `notes`, `status`, `created_by`, `created_at`, `updated_at`)
                     VALUES
                     (:cid, :fyid, :dnum, :ddate, :cust_id, :cname, 'credit', :gross, :taxable, :cgst, :sgst, :igst, :ttax, :roff, :grand, :adv, :notes, 'draft', :uid, NOW(), NOW())",
                    [
                        'cid' => $companyId,
                        'fyid' => $fyId,
                        'dnum' => $draftNo,
                        'ddate' => date('Y-m-d'),
                        'cust_id' => $custId,
                        'cname' => (string)$customer['name'],
                        'gross' => round($grossTotal, 2),
                        'taxable' => round($taxableTotal, 2),
                        'cgst' => round($cgstTotal, 2),
                        'sgst' => round($sgstTotal, 2),
                        'igst' => round($igstTotal, 2),
                        'ttax' => $totalTax,
                        'roff' => $roundOff,
                        'grand' => $grandTotal,
                        'adv' => $advanceApplied,
                        'notes' => "Generated from Pre-Order {$poRefs}",
                        'uid' => $userId ?: null,
                    ]
                );
                $draftId = (int)$db->lastInsertId();

                foreach ($draftLines as $dl) {
                    $db->execute(
                        "INSERT INTO `pre_order_sales_draft_items`
                         (`company_id`, `draft_id`, `pre_order_id`, `booking_id`, `allocation_id`, `item_id`, `item_name`, `hsn_sac`, `barcode`, `quantity`, `unit_name`, `rate`, `discount_percent`, `discount_amount`, `taxable_amount`, `gst_rate`, `cgst_rate`, `cgst_amount`, `sgst_rate`, `sgst_amount`, `igst_rate`, `igst_amount`, `total_amount`, `created_at`)
                         VALUES
                         (:cid, :did, :poid, :bid, :aid, :iid, :iname, :hsn, :bc, :qty, :uname, :rate, 0.00, 0.00, :taxable, :gst, :cr, :ca, :sr, :sa, :ir, :ia, :tot, NOW())",
                        [
                            'cid' => $companyId,
                            'did' => $draftId,
                            'poid' => $dl['pre_order_id'],
                            'bid' => $dl['booking_id'],
                            'aid' => $dl['allocation_id'],
                            'iid' => $dl['item_id'],
                            'iname' => $dl['item_name'],
                            'hsn' => $dl['hsn_sac'],
                            'bc' => $dl['barcode'],
                            'qty' => $dl['quantity'],
                            'uname' => $dl['unit_name'],
                            'rate' => $dl['rate'],
                            'taxable' => $dl['taxable_amount'],
                            'gst' => $dl['gst_rate'],
                            'cr' => $dl['cgst_rate'],
                            'ca' => $dl['cgst_amount'],
                            'sr' => $dl['sgst_rate'],
                            'sa' => $dl['sgst_amount'],
                            'ir' => $dl['igst_rate'],
                            'ia' => $dl['igst_amount'],
                            'tot' => $dl['total_amount'],
                        ]
                    );

                    // Lock this allocated qty inside the draft so it cannot be drafted twice!
                    $db->execute(
                        "UPDATE `pre_order_allocations`
                         SET `drafted_qty` = ROUND(`drafted_qty` + :qty, 3), `status` = 'draft_created', `updated_at` = NOW()
                         WHERE `id` = :aid AND `company_id` = :cid",
                        ['qty' => $dl['quantity'], 'aid' => $dl['allocation_id'], 'cid' => $companyId]
                    );

                    self::logActivity($companyId, $dl['pre_order_id'], $dl['booking_id'], 'draft_generated', "Sales Draft {$draftNo} Created", "Qty: {$dl['quantity']} · Barcode: " . ($dl['barcode'] ?: 'N/A'), $userId);
                }

                $createdDrafts[] = ['draft_id' => $draftId, 'draft_number' => $draftNo, 'customer_name' => $customer['name'], 'grand_total' => $grandTotal];
            }

            return $createdDrafts;
        });
    }

    /**
     * Cancel an open Sales Draft and safely return its drafted quantities back to `reserved` status.
     */
    public static function cancelSalesDraft(int $companyId, int $draftId, int $userId = 0): void
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $db->transaction(function (Database $db) use ($companyId, $draftId, $userId) {
            $draft = $db->fetchOne(
                "SELECT * FROM `pre_order_sales_drafts` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => $draftId, 'cid' => $companyId]
            );
            if (!$draft) {
                throw new InvalidArgumentException('Sales Draft not found.');
            }
            if ($draft['status'] !== 'draft') {
                throw new InvalidArgumentException('Only open Sales Drafts can be cancelled.');
            }

            $lines = $db->fetchAll(
                "SELECT * FROM `pre_order_sales_draft_items` WHERE `draft_id` = :did AND `company_id` = :cid",
                ['did' => $draftId, 'cid' => $companyId]
            );
            foreach ($lines as $ln) {
                $db->execute(
                    "UPDATE `pre_order_allocations`
                     SET `drafted_qty` = GREATEST(0, ROUND(`drafted_qty` - :qty, 3)),
                         `status` = CASE WHEN `converted_qty` >= `allocated_qty` THEN 'converted' ELSE 'reserved' END,
                         `updated_at` = NOW()
                     WHERE `id` = :aid AND `company_id` = :cid",
                    ['qty' => (float)$ln['quantity'], 'aid' => (int)$ln['allocation_id'], 'cid' => $companyId]
                );
                self::logActivity($companyId, (int)$ln['pre_order_id'], (int)$ln['booking_id'], 'draft_cancelled', "Sales Draft {$draft['draft_number']} Cancelled", 'Stock reservation preserved for future conversion.', $userId);
            }

            $db->execute(
                "UPDATE `pre_order_sales_drafts` SET `status` = 'cancelled', `updated_at` = NOW() WHERE `id` = :id AND `company_id` = :cid",
                ['id' => $draftId, 'cid' => $companyId]
            );
        });
    }

    /**
     * Explicitly finalise a Pre-Order Sales Draft into a genuine MYSLIP Sales Invoice!
     * Uses NumberingEngine, GstEngine, StockEngine, and AccountingEngine (applying customer advance without duplicate postings).
     */
    public static function finaliseSalesDraft(int $companyId, int $fyId, int $draftId, int $userId, array $overrides = []): array
    {
        self::ensureSchemaAndPermissions();
        $hasTaxInclusiveCol = GlobalSettingsService::ensureTransactionTaxInclusiveColumn('sales');
        $db = Database::getInstance();

        return $db->transaction(function (Database $db) use ($companyId, $fyId, $draftId, $userId, $overrides, $hasTaxInclusiveCol): array {
            $draft = $db->fetchOne(
                "SELECT * FROM `pre_order_sales_drafts` WHERE `id` = :id AND `company_id` = :cid FOR UPDATE",
                ['id' => $draftId, 'cid' => $companyId]
            );
            if (!$draft) {
                throw new InvalidArgumentException('Sales Draft not found.');
            }
            if ($draft['status'] === 'finalised') {
                throw new InvalidArgumentException("This Sales Draft has already been finalised as Invoice {$draft['invoice_number']}.");
            }
            if ($draft['status'] !== 'draft') {
                throw new InvalidArgumentException('Cancelled Sales Drafts cannot be finalised.');
            }

            $lines = $db->fetchAll(
                "SELECT * FROM `pre_order_sales_draft_items` WHERE `draft_id` = :did AND `company_id` = :cid ORDER BY `id` ASC",
                ['did' => $draftId, 'cid' => $companyId]
            );
            if (empty($lines)) {
                throw new InvalidArgumentException('Sales Draft has no line items.');
            }

            $company = $db->fetchOne("SELECT * FROM `companies` WHERE `id` = :cid LIMIT 1", ['cid' => $companyId]) ?: [];
            $customer = $db->fetchOne("SELECT * FROM `customers` WHERE `id` = :id AND `company_id` = :cid LIMIT 1", ['id' => (int)$draft['customer_id'], 'cid' => $companyId]);
            if (!$customer) {
                throw new InvalidArgumentException('Customer record no longer exists.');
            }

            $gstEnabled = !empty($company['gst_enabled']) && (int)$company['gst_enabled'] === 1;
            $companyStateCode = (string)($company['state_code'] ?? '27');
            $customerStateCode = (string)($customer['state_code'] ?: '27');
            $isInterstate = GstEngine::isInterstate($companyStateCode, $customerStateCode);
            $taxInclusive = $gstEnabled && GlobalSettingsService::isSalesTaxInclusive($companyId);

            $invoiceDate = (function_exists('parseDateToDb') ? parseDateToDb((string)($overrides['invoice_date'] ?? '')) : null) ?: date('Y-m-d');
            $dueDate = function_exists('parseDateToDb') ? parseDateToDb((string)($overrides['due_date'] ?? '')) : null;
            $paymentMode = strtolower(trim((string)($overrides['payment_mode'] ?? $draft['payment_mode'] ?? 'credit')));
            if (!in_array($paymentMode, ['cash', 'bank', 'credit', 'upi', 'cheque', 'other'], true)) {
                $paymentMode = 'credit';
            }
            $notes = trim((string)($overrides['notes'] ?? $draft['notes'] ?? ''));
            $rateOverrides = is_array($overrides['rates'] ?? null) ? $overrides['rates'] : [];
            $discOverrides = is_array($overrides['discounts'] ?? null) ? $overrides['discounts'] : [];

            $grossTotal = 0.0;
            $itemDiscTotal = 0.0;
            $taxableTotal = 0.0;
            $cgstTotal = 0.0;
            $sgstTotal = 0.0;
            $igstTotal = 0.0;
            $processed = [];

            foreach ($lines as $ln) {
                $lnId = (int)$ln['id'];
                $qty = (float)$ln['quantity'];
                $rate = isset($rateOverrides[$lnId]) && is_numeric($rateOverrides[$lnId]) && (float)$rateOverrides[$lnId] >= 0
                    ? round((float)$rateOverrides[$lnId], 2)
                    : round((float)$ln['rate'], 2);
                $discAmt = isset($discOverrides[$lnId]) && is_numeric($discOverrides[$lnId]) && (float)$discOverrides[$lnId] >= 0
                    ? round((float)$discOverrides[$lnId], 2)
                    : round((float)$ln['discount_amount'], 2);
                $gstRate = $gstEnabled ? (float)$ln['gst_rate'] : 0.0;

                $comp = GstEngine::computeLineItem($qty, $rate, 0.0, $discAmt, $gstRate, $isInterstate, $gstEnabled, $discAmt > 0 ? 'amount' : 'percent', $taxInclusive);
                $costRate = StockEngine::getItemCostRate($companyId, (int)$ln['item_id']);

                $grossTotal += $comp['gross_amount'];
                $itemDiscTotal += $comp['discount_amount'];
                $taxableTotal += $comp['taxable_amount'];
                $cgstTotal += $comp['cgst_amount'];
                $sgstTotal += $comp['sgst_amount'];
                $igstTotal += $comp['igst_amount'];

                $processed[] = [
                    'draft_line' => $ln,
                    'item_id' => (int)$ln['item_id'],
                    'item_name' => (string)$ln['item_name'],
                    'barcode' => $ln['barcode'] ?: null,
                    'hsn_sac' => $ln['hsn_sac'] ?: null,
                    'quantity' => $qty,
                    'unit_name' => (string)($ln['unit_name'] ?: 'PCS'),
                    'rate' => $rate,
                    'discount_percent' => $comp['discount_percent'],
                    'discount_amount' => $comp['discount_amount'],
                    'taxable_amount' => $comp['taxable_amount'],
                    'gst_rate' => $comp['gst_rate'],
                    'cgst_rate' => $comp['cgst_rate'],
                    'cgst_amount' => $comp['cgst_amount'],
                    'sgst_rate' => $comp['sgst_rate'],
                    'sgst_amount' => $comp['sgst_amount'],
                    'igst_rate' => $comp['igst_rate'],
                    'igst_amount' => $comp['igst_amount'],
                    'total_amount' => $comp['total_amount'],
                    'cost_rate' => $costRate,
                ];
            }

            $totalTax = round($cgstTotal + $sgstTotal + $igstTotal, 2);
            $preRound = round($taxableTotal + $totalTax, 2);
            $grandTotal = round($preRound);
            $roundOff = round($grandTotal - $preRound, 2);

            $advanceApplied = min($grandTotal, max(0.0, round((float)$draft['advance_applied'], 2)));
            $extraCollected = isset($overrides['extra_paid']) && is_numeric($overrides['extra_paid'])
                ? max(0.0, round((float)$overrides['extra_paid'], 2))
                : 0.0;
            if (in_array($paymentMode, ['cash', 'bank', 'upi'], true) && !isset($overrides['extra_paid'])) {
                $extraCollected = max(0.0, round($grandTotal - $advanceApplied, 2));
            }
            $extraCollected = min(max(0.0, round($grandTotal - $advanceApplied, 2)), $extraCollected);
            $totalPaid = round($advanceApplied + $extraCollected, 2);
            $balanceAmount = max(0.0, round($grandTotal - $totalPaid, 2));
            $paymentStatus = self::computePaymentStatus($grandTotal, $totalPaid);

            // 1. Allocate real Sales Invoice number via NumberingEngine
            $invoiceNumber = NumberingEngine::getNextNumber($companyId, $fyId, 'sale');
            $salesType = $gstEnabled ? 'tax_invoice' : 'bill_of_supply';

            $sqlSale = $hasTaxInclusiveCol
                ? "INSERT INTO `sales` (`company_id`, `financial_year_id`, `invoice_number`, `invoice_date`, `due_date`, `customer_id`, `customer_name`, `customer_mobile`, `customer_gstin`, `customer_state`, `customer_state_code`, `place_of_supply`, `is_interstate`, `tax_inclusive`, `payment_mode`, `sales_type`, `reference_no`, `gross_amount`, `item_discount_amount`, `taxable_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`, `total_tax_amount`, `round_off`, `grand_total`, `paid_amount`, `balance_amount`, `payment_status`, `notes`, `status`, `created_by`)
                   VALUES (:cid, :fyid, :inv_num, :inv_date, :due, :cust_id, :cname, :cmob, :cgst, :cstate, :cscode, :pos, :is_inter, :tax_incl, :pmode, :stype, :ref, :gross, :idisc, :taxable, :cgsta, :sgsta, :igsta, :ttax, :roff, :grand, :paid, :bal, :pstat, :notes, 'active', :uid)"
                : "INSERT INTO `sales` (`company_id`, `financial_year_id`, `invoice_number`, `invoice_date`, `due_date`, `customer_id`, `customer_name`, `customer_mobile`, `customer_gstin`, `customer_state`, `customer_state_code`, `place_of_supply`, `is_interstate`, `payment_mode`, `sales_type`, `reference_no`, `gross_amount`, `item_discount_amount`, `taxable_amount`, `cgst_amount`, `sgst_amount`, `igst_amount`, `total_tax_amount`, `round_off`, `grand_total`, `paid_amount`, `balance_amount`, `payment_status`, `notes`, `status`, `created_by`)
                   VALUES (:cid, :fyid, :inv_num, :inv_date, :due, :cust_id, :cname, :cmob, :cgst, :cstate, :cscode, :pos, :is_inter, :pmode, :stype, :ref, :gross, :idisc, :taxable, :cgsta, :sgsta, :igsta, :ttax, :roff, :grand, :paid, :bal, :pstat, :notes, 'active', :uid)";

            $saleParams = [
                'cid' => $companyId,
                'fyid' => $fyId,
                'inv_num' => $invoiceNumber,
                'inv_date' => $invoiceDate,
                'due' => $dueDate ?: null,
                'cust_id' => (int)$customer['id'],
                'cname' => (string)$customer['name'],
                'cmob' => $customer['mobile'] ?: null,
                'cgst' => $customer['gstin'] ?: null,
                'cstate' => (string)($customer['state'] ?: 'Maharashtra'),
                'cscode' => $customerStateCode,
                'pos' => (string)($customer['state'] ?: 'Maharashtra'),
                'is_inter' => $isInterstate ? 1 : 0,
                'pmode' => $paymentMode,
                'stype' => $salesType,
                'ref' => $draft['draft_number'],
                'gross' => round($grossTotal, 2),
                'idisc' => round($itemDiscTotal, 2),
                'taxable' => round($taxableTotal, 2),
                'cgsta' => round($cgstTotal, 2),
                'sgsta' => round($sgstTotal, 2),
                'igsta' => round($igstTotal, 2),
                'ttax' => $totalTax,
                'roff' => $roundOff,
                'grand' => $grandTotal,
                'paid' => $totalPaid,
                'bal' => $balanceAmount,
                'pstat' => $paymentStatus,
                'notes' => $notes !== '' ? $notes : null,
                'uid' => $userId ?: null,
            ];
            if ($hasTaxInclusiveCol) {
                $saleParams['tax_incl'] = $taxInclusive ? 1 : 0;
            }
            $db->execute($sqlSale, $saleParams);
            $saleId = (int)$db->lastInsertId();

            // 2. Insert sales_items + record outward StockEngine movement + mark allocations converted
            $stmtItem = $db->getConnection()->prepare(
                "INSERT INTO `sales_items`
                 (`company_id`, `sale_id`, `item_id`, `item_name`, `barcode`, `hsn_sac`, `quantity`, `unit_name`, `rate`, `discount_percent`, `discount_amount`, `taxable_amount`, `gst_rate`, `cgst_rate`, `cgst_amount`, `sgst_rate`, `sgst_amount`, `igst_rate`, `igst_amount`, `total_amount`, `cost_rate`)
                 VALUES
                 (:cid, :sid, :iid, :iname, :bc, :hsn, :qty, :uname, :rate, :dpct, :damt, :taxable, :gst, :cr, :ca, :sr, :sa, :ir, :ia, :tot, :cost)"
            );

            $touchedBookings = [];
            $touchedPos = [];
            foreach ($processed as $p) {
                $stmtItem->execute([
                    'cid' => $companyId,
                    'sid' => $saleId,
                    'iid' => $p['item_id'],
                    'iname' => $p['item_name'],
                    'bc' => $p['barcode'],
                    'hsn' => $p['hsn_sac'],
                    'qty' => $p['quantity'],
                    'uname' => $p['unit_name'],
                    'rate' => $p['rate'],
                    'dpct' => $p['discount_percent'],
                    'damt' => $p['discount_amount'],
                    'taxable' => $p['taxable_amount'],
                    'gst' => $p['gst_rate'],
                    'cr' => $p['cgst_rate'],
                    'ca' => $p['cgst_amount'],
                    'sr' => $p['sgst_rate'],
                    'sa' => $p['sgst_amount'],
                    'ir' => $p['igst_rate'],
                    'ia' => $p['igst_amount'],
                    'tot' => $p['total_amount'],
                    'cost' => $p['cost_rate'],
                ]);
                $saleItemId = (int)$db->lastInsertId();

                StockEngine::recordMovement(
                    $companyId,
                    $fyId,
                    $p['item_id'],
                    'sale',
                    $saleId,
                    $saleItemId,
                    $invoiceDate,
                    0.000,
                    $p['quantity'],
                    $p['rate'],
                    $p['taxable_amount'],
                    "Pre-Order Sale Invoice {$invoiceNumber}"
                );

                $dl = $p['draft_line'];
                $db->execute(
                    "UPDATE `pre_order_allocations`
                     SET `converted_qty` = ROUND(`converted_qty` + :qty, 3),
                         `drafted_qty` = GREATEST(0, ROUND(`drafted_qty` - :qty2, 3)),
                         `status` = CASE WHEN ROUND(`converted_qty` + :qty3, 3) >= `allocated_qty` THEN 'converted' ELSE 'reserved' END,
                         `updated_at` = NOW()
                     WHERE `id` = :aid AND `company_id` = :cid",
                    ['qty' => $p['quantity'], 'qty2' => $p['quantity'], 'qty3' => $p['quantity'], 'aid' => (int)$dl['allocation_id'], 'cid' => $companyId]
                );

                $touchedBookings[(int)$dl['booking_id']] = true;
                $touchedPos[(int)$dl['pre_order_id']] = true;
                self::logActivity($companyId, (int)$dl['pre_order_id'], (int)$dl['booking_id'], 'invoice_finalised', "Sales Invoice {$invoiceNumber} Finalised", "Converted Qty: {$p['quantity']} · Advance Applied: ₹" . number_format($advanceApplied, 2), $userId);
            }

            // 3. Balanced Double-Entry Accounting Posting (applies Pre-Order Advance cleanly — ZERO duplicate posting!)
            $customerAccountId = AccountingEngine::getCustomerAccountId($companyId, (int)$customer['id'], (string)$customer['name']);
            $salesAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Sales Account', 'income', 13);
            $roundOffAccountId = AccountingEngine::getOrCreateAccount($companyId, 'Round Off Account', 'expenses', 18);
            $ledgerLines = [];

            if ($advanceApplied > 0) {
                $advanceAccountId = self::getCustomerAdvanceAccountId($companyId);
                $ledgerLines[] = ['account_id' => $advanceAccountId, 'debit' => $advanceApplied, 'credit' => 0.00, 'narration' => "Pre-Order Advance Adjusted on {$invoiceNumber}"];
            }
            if ($extraCollected > 0) {
                $depAccId = self::resolveDepositAccountId($companyId, $paymentMode === 'credit' ? 'cash' : $paymentMode);
                $ledgerLines[] = ['account_id' => $depAccId, 'debit' => $extraCollected, 'credit' => 0.00, 'narration' => "Payment Collected on {$invoiceNumber}"];
            }
            if ($balanceAmount > 0) {
                $ledgerLines[] = ['account_id' => $customerAccountId, 'debit' => $balanceAmount, 'credit' => 0.00, 'narration' => "Credit Receivable on {$invoiceNumber}"];
            }

            $ledgerLines[] = ['account_id' => $salesAccountId, 'debit' => 0.00, 'credit' => round($taxableTotal, 2), 'narration' => "Sales Value for {$invoiceNumber}"];
            if ($gstEnabled && $totalTax > 0) {
                if ($isInterstate) {
                    $igstAcc = AccountingEngine::getOrCreateAccount($companyId, 'Output IGST', 'liabilities', 8);
                    $ledgerLines[] = ['account_id' => $igstAcc, 'debit' => 0.00, 'credit' => round($igstTotal, 2), 'narration' => "Output IGST on {$invoiceNumber}"];
                } else {
                    $cgstAcc = AccountingEngine::getOrCreateAccount($companyId, 'Output CGST', 'liabilities', 8);
                    $sgstAcc = AccountingEngine::getOrCreateAccount($companyId, 'Output SGST', 'liabilities', 8);
                    $ledgerLines[] = ['account_id' => $cgstAcc, 'debit' => 0.00, 'credit' => round($cgstTotal, 2), 'narration' => "Output CGST on {$invoiceNumber}"];
                    $ledgerLines[] = ['account_id' => $sgstAcc, 'debit' => 0.00, 'credit' => round($sgstTotal, 2), 'narration' => "Output SGST on {$invoiceNumber}"];
                }
            }
            if ($roundOff > 0) {
                $ledgerLines[] = ['account_id' => $roundOffAccountId, 'debit' => 0.00, 'credit' => $roundOff, 'narration' => "Round Off on {$invoiceNumber}"];
            } elseif ($roundOff < 0) {
                $ledgerLines[] = ['account_id' => $roundOffAccountId, 'debit' => abs($roundOff), 'credit' => 0.00, 'narration' => "Round Off on {$invoiceNumber}"];
            }

            AccountingEngine::postVoucher($companyId, $fyId, 'sale', $saleId, $invoiceNumber, $invoiceDate, $ledgerLines);

            // 4. Mark draft finalised & refresh booking + Pre-Order statuses
            $db->execute(
                "UPDATE `pre_order_sales_drafts`
                 SET `status` = 'finalised', `sale_id` = :sid, `invoice_number` = :inum,
                     `grand_total` = :grand, `advance_applied` = :adv,
                     `finalised_by` = :uid, `finalised_at` = NOW(), `updated_at` = NOW()
                 WHERE `id` = :id AND `company_id` = :cid",
                ['sid' => $saleId, 'inum' => $invoiceNumber, 'grand' => $grandTotal, 'adv' => $advanceApplied, 'uid' => $userId ?: null, 'id' => $draftId, 'cid' => $companyId]
            );

            foreach (array_keys($touchedBookings) as $bid) {
                self::recalculateBookingStatuses($db, $companyId, (int)$bid);
            }
            foreach (array_keys($touchedPos) as $poid) {
                self::recalculatePreOrderStatuses($db, $companyId, (int)$poid);
            }

            AuditLog::log('Pre-Order Draft Finalised', 'Sales', $saleId, ['draft_number' => $draft['draft_number'], 'invoice_number' => $invoiceNumber, 'grand_total' => $grandTotal, 'advance_applied' => $advanceApplied]);

            return [
                'sale_id' => $saleId,
                'invoice_number' => $invoiceNumber,
                'grand_total' => $grandTotal,
                'advance_applied' => $advanceApplied,
            ];
        });
    }

    /* =========================================================================
     * 6. STATUS RECALCULATION (BOOKING, PAYMENT & ALLOCATION KEPT INDEPENDENT)
     * ========================================================================= */

    private static function recalculateBookingStatuses(Database $db, int $companyId, int $bookingId): void
    {
        $b = $db->fetchOne("SELECT * FROM `pre_order_bookings` WHERE `id` = :id AND `company_id` = :cid LIMIT 1", ['id' => $bookingId, 'cid' => $companyId]);
        if (!$b || $b['booking_status'] === 'cancelled') {
            return;
        }

        $qty = (float)$b['quantity'];
        $agg = $db->fetchOne(
            "SELECT COALESCE(SUM(`allocated_qty`), 0) AS alloc_q, COALESCE(SUM(`converted_qty`), 0) AS conv_q
             FROM `pre_order_allocations`
             WHERE `company_id` = :cid AND `booking_id` = :bid AND `status` != 'released'",
            ['cid' => $companyId, 'bid' => $bookingId]
        );
        $allocQty = round((float)($agg['alloc_q'] ?? 0), 3);
        $convQty = round((float)($agg['conv_q'] ?? 0), 3);

        if ($allocQty <= 0.0001) {
            $allocStatus = 'not_allocated';
        } elseif ($allocQty + 0.0001 >= $qty) {
            $allocStatus = 'fully_allocated';
        } else {
            $allocStatus = 'partially_allocated';
        }

        if ($convQty + 0.0001 >= $qty && $qty > 0) {
            $bookingStatus = 'converted';
        } elseif ($convQty > 0.0001) {
            $bookingStatus = 'partially_converted';
        } elseif ($allocStatus === 'fully_allocated') {
            $bookingStatus = 'fully_allocated';
        } elseif ($allocStatus === 'partially_allocated') {
            $bookingStatus = 'partially_allocated';
        } else {
            $bookingStatus = 'open';
        }

        $db->execute(
            "UPDATE `pre_order_bookings`
             SET `allocated_qty` = :aq, `invoiced_qty` = :iq, `allocation_status` = :astat, `booking_status` = :bstat, `updated_at` = NOW()
             WHERE `id` = :id AND `company_id` = :cid",
            ['aq' => $allocQty, 'iq' => $convQty, 'astat' => $allocStatus, 'bstat' => $bookingStatus, 'id' => $bookingId, 'cid' => $companyId]
        );
    }

    private static function recalculatePreOrderStatuses(Database $db, int $companyId, int $preOrderId): void
    {
        $po = $db->fetchOne("SELECT * FROM `pre_orders` WHERE `id` = :id AND `company_id` = :cid LIMIT 1", ['id' => $preOrderId, 'cid' => $companyId]);
        if (!$po || $po['status'] === 'cancelled') {
            return;
        }

        $agg = $db->fetchOne(
            "SELECT COALESCE(SUM(`quantity`), 0) AS booked_q,
                    COALESCE(SUM(`allocated_qty`), 0) AS alloc_q,
                    COALESCE(SUM(`invoiced_qty`), 0) AS conv_q
             FROM `pre_order_bookings`
             WHERE `company_id` = :cid AND `pre_order_id` = :poid AND `booking_status` != 'cancelled'",
            ['cid' => $companyId, 'poid' => $preOrderId]
        );
        $booked = (float)($agg['booked_q'] ?? 0);
        $alloc = (float)($agg['alloc_q'] ?? 0);
        $conv = (float)($agg['conv_q'] ?? 0);

        if ($booked <= 0.0001 || $alloc <= 0.0001) {
            $allocStatus = 'not_allocated';
        } elseif ($alloc + 0.0001 >= $booked) {
            $allocStatus = 'fully_allocated';
        } else {
            $allocStatus = 'partially_allocated';
        }

        if ($booked > 0 && $conv + 0.0001 >= $booked) {
            $poStatus = 'converted';
        } elseif ($conv > 0.0001) {
            $poStatus = 'partially_converted';
        } elseif ($allocStatus === 'fully_allocated') {
            $poStatus = 'fully_allocated';
        } elseif ($allocStatus === 'partially_allocated') {
            $poStatus = 'partially_allocated';
        } else {
            $poStatus = 'open';
        }

        $db->execute(
            "UPDATE `pre_orders` SET `status` = :st, `allocation_status` = :ast, `updated_at` = NOW() WHERE `id` = :id AND `company_id` = :cid",
            ['st' => $poStatus, 'ast' => $allocStatus, 'id' => $preOrderId, 'cid' => $companyId]
        );
    }

    /* =========================================================================
     * 7. READ QUERIES, DETAILS, DASHBOARD KPIs & 8 REPORTS
     * ========================================================================= */

    public static function listPreOrders(int $companyId, array $filters = []): array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $sql = "SELECT po.*,
                       COALESCE(b.booked_qty, 0) AS booked_qty,
                       GREATEST(0, po.max_quantity - COALESCE(b.booked_qty, 0)) AS remaining_qty,
                       COALESCE(b.allocated_qty, 0) AS allocated_qty,
                       COALESCE(b.invoiced_qty, 0) AS invoiced_qty,
                       COALESCE(b.customer_count, 0) AS customer_count,
                       COALESCE(b.total_booking_amount, 0) AS total_booking_amount,
                       COALESCE(b.total_paid_amount, 0) AS total_paid_amount,
                       COALESCE(b.total_pending_amount, 0) AS total_pending_amount,
                       COALESCE(b.eligible_draft_qty, 0) AS eligible_draft_qty
                FROM `pre_orders` po
                LEFT JOIN (
                    SELECT pre_order_id,
                           SUM(quantity) AS booked_qty,
                           SUM(allocated_qty) AS allocated_qty,
                           SUM(invoiced_qty) AS invoiced_qty,
                           COUNT(*) AS customer_count,
                           SUM(total_amount) AS total_booking_amount,
                           SUM(paid_amount) AS total_paid_amount,
                           SUM(balance_amount) AS total_pending_amount,
                           SUM(GREATEST(0, allocated_qty - invoiced_qty)) AS eligible_draft_qty
                    FROM `pre_order_bookings`
                    WHERE `company_id` = :cid_b AND `booking_status` != 'cancelled'
                    GROUP BY pre_order_id
                ) b ON b.pre_order_id = po.id
                WHERE po.company_id = :cid";
        $params = ['cid_b' => $companyId, 'cid' => $companyId];

        if (!empty($filters['start_date'])) {
            $sql .= " AND po.pre_order_date >= :sd";
            $params['sd'] = $filters['start_date'];
        }
        if (!empty($filters['end_date'])) {
            $sql .= " AND po.pre_order_date <= :ed";
            $params['ed'] = $filters['end_date'];
        }
        if (!empty($filters['delivery_date'])) {
            $sql .= " AND po.delivery_date = :dd";
            $params['dd'] = $filters['delivery_date'];
        }
        if (!empty($filters['item_id'])) {
            $sql .= " AND po.item_id = :iid";
            $params['iid'] = (int)$filters['item_id'];
        }
        if (!empty($filters['voucher_number'])) {
            $sql .= " AND po.voucher_number LIKE :vnum";
            $params['vnum'] = '%' . trim((string)$filters['voucher_number']) . '%';
        }
        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            if ($filters['status'] === 'active_only') {
                $sql .= " AND po.status NOT IN ('converted','cancelled')";
            } else {
                $sql .= " AND po.status = :st";
                $params['st'] = (string)$filters['status'];
            }
        }
        if (!empty($filters['payment_status']) && in_array($filters['payment_status'], ['unpaid', 'partial', 'paid'], true)) {
            $sql .= " AND EXISTS (SELECT 1 FROM `pre_order_bookings` pb WHERE pb.pre_order_id = po.id AND pb.company_id = :cid_p AND pb.booking_status != 'cancelled' AND pb.payment_status = :pstat)";
            $params['cid_p'] = $companyId;
            $params['pstat'] = $filters['payment_status'];
        }

        $sql .= " ORDER BY po.pre_order_date DESC, po.id DESC";
        return $db->fetchAll($sql, $params);
    }

    public static function getPreOrderWithDetails(int $companyId, int $preOrderId): ?array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        $po = $db->fetchOne(
            "SELECT po.*, u1.full_name AS created_by_name, u2.full_name AS updated_by_name
             FROM `pre_orders` po
             LEFT JOIN `users` u1 ON u1.id = po.created_by
             LEFT JOIN `users` u2 ON u2.id = po.updated_by
             WHERE po.id = :id AND po.company_id = :cid LIMIT 1",
            ['id' => $preOrderId, 'cid' => $companyId]
        );
        if (!$po) {
            return null;
        }

        $bookings = $db->fetchAll(
            "SELECT * FROM `pre_order_bookings` WHERE `company_id` = :cid AND `pre_order_id` = :poid ORDER BY `booking_date` ASC, `id` ASC",
            ['cid' => $companyId, 'poid' => $preOrderId]
        );

        $allocations = $db->fetchAll(
            "SELECT a.*, b.customer_name
             FROM `pre_order_allocations` a
             JOIN `pre_order_bookings` b ON b.id = a.booking_id
             WHERE a.company_id = :cid AND a.pre_order_id = :poid AND a.status != 'released'
             ORDER BY a.id ASC",
            ['cid' => $companyId, 'poid' => $preOrderId]
        );

        $drafts = $db->fetchAll(
            "SELECT DISTINCT d.*
             FROM `pre_order_sales_drafts` d
             JOIN `pre_order_sales_draft_items` di ON di.draft_id = d.id
             WHERE d.company_id = :cid AND di.pre_order_id = :poid
             ORDER BY d.id DESC",
            ['cid' => $companyId, 'poid' => $preOrderId]
        );

        $activities = $db->fetchAll(
            "SELECT act.*, u.full_name AS actor_name
             FROM `pre_order_activities` act
             LEFT JOIN `users` u ON u.id = act.actor_id
             WHERE act.company_id = :cid AND act.pre_order_id = :poid
             ORDER BY act.id DESC LIMIT 60",
            ['cid' => $companyId, 'poid' => $preOrderId]
        );

        $bookedQty = 0.0;
        $allocatedQty = 0.0;
        $invoicedQty = 0.0;
        $totalAmount = 0.0;
        $paidAmount = 0.0;
        $balanceAmount = 0.0;
        $activeCustomers = 0;

        foreach ($bookings as $b) {
            if ($b['booking_status'] === 'cancelled') continue;
            $activeCustomers++;
            $bookedQty += (float)$b['quantity'];
            $allocatedQty += (float)$b['allocated_qty'];
            $invoicedQty += (float)$b['invoiced_qty'];
            $totalAmount += (float)$b['total_amount'];
            $paidAmount += (float)$b['paid_amount'];
            $balanceAmount += (float)$b['balance_amount'];
        }

        $eligibleDraftQty = 0.0;
        foreach ($allocations as $a) {
            $eligibleDraftQty += max(0.0, (float)$a['allocated_qty'] - (float)$a['drafted_qty'] - (float)$a['converted_qty']);
        }

        $po['booked_qty'] = round($bookedQty, 3);
        $po['remaining_qty'] = round(max(0.0, (float)$po['max_quantity'] - $bookedQty), 3);
        $po['allocated_qty'] = round($allocatedQty, 3);
        $po['invoiced_qty'] = round($invoicedQty, 3);
        $po['eligible_draft_qty'] = round($eligibleDraftQty, 3);
        $po['customer_count'] = $activeCustomers;
        $po['total_booking_amount'] = round($totalAmount, 2);
        $po['total_paid_amount'] = round($paidAmount, 2);
        $po['total_pending_amount'] = round($balanceAmount, 2);
        $po['current_item_stock'] = StockEngine::getItemStock($companyId, (int)$po['item_id']);
        $po['reserved_item_stock'] = self::getReservedQtyForItem($companyId, (int)$po['item_id']);
        $po['bookings'] = $bookings;
        $po['allocations'] = $allocations;
        $po['drafts'] = $drafts;
        $po['activities'] = $activities;
        return $po;
    }

    public static function getBookingCompanyId(int $bookingId): int
    {
        if ($bookingId <= 0) return 0;
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        return (int)$db->fetchValue("SELECT `company_id` FROM `pre_order_bookings` WHERE `id` = :id LIMIT 1", ['id' => $bookingId]);
    }

    public static function getBookingDetails(int $companyId, int $bookingId): ?array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        $b = $db->fetchOne(
            "SELECT b.*, po.voucher_number, po.pre_order_date, po.delivery_date, po.item_id, po.item_code, po.item_name, po.unit_name, po.max_quantity,
                    c.email AS customer_email, c.gstin AS customer_gstin, c.billing_address AS customer_address,
                    c.state AS customer_state, c.state_code AS customer_state_code,
                    i.hsn_sac AS item_hsn_sac, i.gst_rate AS item_gst_rate
             FROM `pre_order_bookings` b
             JOIN `pre_orders` po ON po.id = b.pre_order_id
             LEFT JOIN `customers` c ON c.id = b.customer_id
             LEFT JOIN `items` i ON i.id = po.item_id
             WHERE b.id = :id AND b.company_id = :cid LIMIT 1",
            ['id' => $bookingId, 'cid' => $companyId]
        );
        if (!$b) {
            return null;
        }

        $b['payments'] = $db->fetchAll(
            "SELECT p.*, u.full_name AS received_by_name, a.account_name AS deposit_account_name
             FROM `pre_order_payments` p
             LEFT JOIN `users` u ON u.id = p.received_by
             LEFT JOIN `accounts` a ON a.id = p.deposit_account_id
             WHERE p.company_id = :cid AND p.booking_id = :bid
             ORDER BY p.payment_date DESC, p.id DESC",
            ['cid' => $companyId, 'bid' => $bookingId]
        );

        $b['allocations'] = $db->fetchAll(
            "SELECT * FROM `pre_order_allocations` WHERE `company_id` = :cid AND `booking_id` = :bid ORDER BY `id` ASC",
            ['cid' => $companyId, 'bid' => $bookingId]
        );

        $b['drafts'] = $db->fetchAll(
            "SELECT DISTINCT d.*, di.quantity AS line_qty, di.barcode AS line_barcode
             FROM `pre_order_sales_drafts` d
             JOIN `pre_order_sales_draft_items` di ON di.draft_id = d.id
             WHERE d.company_id = :cid AND di.booking_id = :bid
             ORDER BY d.id DESC",
            ['cid' => $companyId, 'bid' => $bookingId]
        );

        $b['activities'] = $db->fetchAll(
            "SELECT act.*, u.full_name AS actor_name
             FROM `pre_order_activities` act
             LEFT JOIN `users` u ON u.id = act.actor_id
             WHERE act.company_id = :cid AND act.pre_order_id = :poid AND (act.booking_id = :bid OR act.booking_id IS NULL)
             ORDER BY act.id ASC",
            ['cid' => $companyId, 'poid' => (int)$b['pre_order_id'], 'bid' => $bookingId]
        );

        return $b;
    }

    public static function getDraftWithDetails(int $companyId, int $draftId): ?array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        $d = $db->fetchOne(
            "SELECT d.*, c.mobile AS customer_mobile, c.gstin AS customer_gstin, c.state AS customer_state, c.billing_address AS customer_address
             FROM `pre_order_sales_drafts` d
             LEFT JOIN `customers` c ON c.id = d.customer_id
             WHERE d.id = :id AND d.company_id = :cid LIMIT 1",
            ['id' => $draftId, 'cid' => $companyId]
        );
        if (!$d) {
            return null;
        }
        $d['items'] = $db->fetchAll(
            "SELECT di.*, po.voucher_number
             FROM `pre_order_sales_draft_items` di
             LEFT JOIN `pre_orders` po ON po.id = di.pre_order_id
             WHERE di.draft_id = :did AND di.company_id = :cid
             ORDER BY di.id ASC",
            ['did' => $draftId, 'cid' => $companyId]
        );
        return $d;
    }

    public static function listSalesDrafts(int $companyId, ?string $status = null): array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        $sql = "SELECT d.*, (SELECT COUNT(*) FROM `pre_order_sales_draft_items` di WHERE di.draft_id = d.id) AS line_count
                FROM `pre_order_sales_drafts` d
                WHERE d.company_id = :cid";
        $params = ['cid' => $companyId];
        if ($status !== null && $status !== '' && $status !== 'all') {
            $sql .= " AND d.status = :st";
            $params['st'] = $status;
        }
        $sql .= " ORDER BY d.id DESC";
        return $db->fetchAll($sql, $params);
    }

    public static function getDashboardKpis(int $companyId): array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        $poRow = $db->fetchOne(
            "SELECT COUNT(*) AS active_count, COALESCE(SUM(`max_quantity`), 0) AS total_max_qty
             FROM `pre_orders`
             WHERE `company_id` = :cid AND `status` != 'cancelled'",
            ['cid' => $companyId]
        ) ?: [];

        $bRow = $db->fetchOne(
            "SELECT COALESCE(SUM(`quantity`), 0) AS booked_qty,
                    COALESCE(SUM(`allocated_qty`), 0) AS allocated_qty,
                    COALESCE(SUM(`invoiced_qty`), 0) AS invoiced_qty,
                    COALESCE(SUM(`total_amount`), 0) AS booking_amount,
                    COALESCE(SUM(`paid_amount`), 0) AS received_amount,
                    COALESCE(SUM(`balance_amount`), 0) AS outstanding_amount
             FROM `pre_order_bookings`
             WHERE `company_id` = :cid AND `booking_status` != 'cancelled'",
            ['cid' => $companyId]
        ) ?: [];

        $convSales = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(`grand_total`), 0) FROM `pre_order_sales_drafts` WHERE `company_id` = :cid AND `status` = 'finalised'",
            ['cid' => $companyId]
        );

        $booked = (float)($bRow['booked_qty'] ?? 0);
        $maxQ = (float)($poRow['total_max_qty'] ?? 0);
        $alloc = (float)($bRow['allocated_qty'] ?? 0);

        return [
            'active_pre_orders' => (int)($poRow['active_count'] ?? 0),
            'total_booked_qty' => round($booked, 3),
            'total_remaining_capacity' => round(max(0.0, $maxQ - $booked), 3),
            'total_allocated_qty' => round($alloc, 3),
            'total_pending_allocation' => round(max(0.0, $booked - $alloc), 3),
            'total_booking_amount' => round((float)($bRow['booking_amount'] ?? 0), 2),
            'total_amount_received' => round((float)($bRow['received_amount'] ?? 0), 2),
            'total_outstanding_amount' => round((float)($bRow['outstanding_amount'] ?? 0), 2),
            'total_converted_sales_amount' => round($convSales, 2),
        ];
    }

    /**
     * All 8 Pre-Order Reports strictly scoped by company_id & optional date/item filters.
     */
    public static function getReportData(int $companyId, string $reportType, array $filters = []): array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        $sd = $filters['start_date'] ?? null;
        $ed = $filters['end_date'] ?? null;
        $iid = !empty($filters['item_id']) ? (int)$filters['item_id'] : null;

        switch ($reportType) {
            case 'item_wise':
                $sql = "SELECT po.item_id, po.item_code, po.item_name, po.unit_name,
                               COUNT(DISTINCT po.id) AS pre_order_count,
                               SUM(po.max_quantity) AS total_max_qty,
                               COALESCE(SUM(b.booked_qty), 0) AS booked_qty,
                               COALESCE(SUM(b.allocated_qty), 0) AS allocated_qty,
                               COALESCE(SUM(b.invoiced_qty), 0) AS invoiced_qty,
                               COALESCE(SUM(b.booking_amount), 0) AS booking_amount,
                               COALESCE(SUM(b.paid_amount), 0) AS paid_amount
                        FROM `pre_orders` po
                        LEFT JOIN (
                            SELECT pre_order_id, SUM(quantity) AS booked_qty, SUM(allocated_qty) AS allocated_qty,
                                   SUM(invoiced_qty) AS invoiced_qty, SUM(total_amount) AS booking_amount, SUM(paid_amount) AS paid_amount
                            FROM `pre_order_bookings` WHERE company_id = :cid_b AND booking_status != 'cancelled'
                            GROUP BY pre_order_id
                        ) b ON b.pre_order_id = po.id
                        WHERE po.company_id = :cid AND po.status != 'cancelled'";
                $p = ['cid_b' => $companyId, 'cid' => $companyId];
                if ($sd) { $sql .= " AND po.pre_order_date >= :sd"; $p['sd'] = $sd; }
                if ($ed) { $sql .= " AND po.pre_order_date <= :ed"; $p['ed'] = $ed; }
                if ($iid) { $sql .= " AND po.item_id = :iid"; $p['iid'] = $iid; }
                $sql .= " GROUP BY po.item_id, po.item_code, po.item_name, po.unit_name ORDER BY booked_qty DESC";
                return $db->fetchAll($sql, $p);

            case 'customer_wise':
                $sql = "SELECT b.customer_id, b.customer_name, b.customer_mobile,
                               COUNT(b.id) AS booking_count,
                               SUM(b.quantity) AS booked_qty,
                               SUM(b.allocated_qty) AS allocated_qty,
                               SUM(b.invoiced_qty) AS invoiced_qty,
                               SUM(b.total_amount) AS total_amount,
                               SUM(b.paid_amount) AS paid_amount,
                               SUM(b.balance_amount) AS balance_amount
                        FROM `pre_order_bookings` b
                        WHERE b.company_id = :cid AND b.booking_status != 'cancelled'";
                $p = ['cid' => $companyId];
                if ($sd) { $sql .= " AND b.booking_date >= :sd"; $p['sd'] = $sd; }
                if ($ed) { $sql .= " AND b.booking_date <= :ed"; $p['ed'] = $ed; }
                $sql .= " GROUP BY b.customer_id, b.customer_name, b.customer_mobile ORDER BY total_amount DESC";
                return $db->fetchAll($sql, $p);

            case 'pending_allocation':
                $sql = "SELECT b.*, po.voucher_number, po.item_name, po.item_code, po.unit_name, po.delivery_date,
                               ROUND(b.quantity - b.allocated_qty, 3) AS pending_alloc_qty
                        FROM `pre_order_bookings` b
                        JOIN `pre_orders` po ON po.id = b.pre_order_id
                        WHERE b.company_id = :cid AND b.booking_status != 'cancelled' AND b.quantity > b.allocated_qty";
                $p = ['cid' => $companyId];
                if ($sd) { $sql .= " AND b.booking_date >= :sd"; $p['sd'] = $sd; }
                if ($ed) { $sql .= " AND b.booking_date <= :ed"; $p['ed'] = $ed; }
                if ($iid) { $sql .= " AND po.item_id = :iid"; $p['iid'] = $iid; }
                $sql .= " ORDER BY b.booking_date ASC, po.voucher_number ASC";
                return $db->fetchAll($sql, $p);

            case 'payments':
                $sql = "SELECT p.*, b.customer_name, po.voucher_number, po.item_name
                        FROM `pre_order_payments` p
                        JOIN `pre_order_bookings` b ON b.id = p.booking_id
                        JOIN `pre_orders` po ON po.id = p.pre_order_id
                        WHERE p.company_id = :cid AND p.status = 'active'";
                $p = ['cid' => $companyId];
                if ($sd) { $sql .= " AND p.payment_date >= :sd"; $p['sd'] = $sd; }
                if ($ed) { $sql .= " AND p.payment_date <= :ed"; $p['ed'] = $ed; }
                $sql .= " ORDER BY p.payment_date DESC, p.id DESC";
                return $db->fetchAll($sql, $p);

            case 'outstanding_payments':
                $sql = "SELECT b.*, po.voucher_number, po.item_name, po.delivery_date
                        FROM `pre_order_bookings` b
                        JOIN `pre_orders` po ON po.id = b.pre_order_id
                        WHERE b.company_id = :cid AND b.booking_status != 'cancelled' AND b.balance_amount > 0";
                $p = ['cid' => $companyId];
                if ($sd) { $sql .= " AND b.booking_date >= :sd"; $p['sd'] = $sd; }
                if ($ed) { $sql .= " AND b.booking_date <= :ed"; $p['ed'] = $ed; }
                $sql .= " ORDER BY b.balance_amount DESC";
                return $db->fetchAll($sql, $p);

            case 'sales_conversion':
                $sql = "SELECT d.*, (SELECT COUNT(*) FROM `pre_order_sales_draft_items` di WHERE di.draft_id = d.id) AS item_count
                        FROM `pre_order_sales_drafts` d
                        WHERE d.company_id = :cid";
                $p = ['cid' => $companyId];
                if ($sd) { $sql .= " AND d.draft_date >= :sd"; $p['sd'] = $sd; }
                if ($ed) { $sql .= " AND d.draft_date <= :ed"; $p['ed'] = $ed; }
                $sql .= " ORDER BY d.id DESC";
                return $db->fetchAll($sql, $p);

            case 'delivery_pending':
                $sql = "SELECT po.id, po.voucher_number, po.pre_order_date, po.delivery_date, po.item_name, po.unit_name, po.status,
                               COALESCE(SUM(b.quantity), 0) AS booked_qty,
                               COALESCE(SUM(b.allocated_qty), 0) AS allocated_qty,
                               COALESCE(SUM(b.invoiced_qty), 0) AS invoiced_qty,
                               COALESCE(SUM(b.quantity - b.invoiced_qty), 0) AS pending_qty
                        FROM `pre_orders` po
                        LEFT JOIN `pre_order_bookings` b ON b.pre_order_id = po.id AND b.booking_status != 'cancelled'
                        WHERE po.company_id = :cid AND po.status NOT IN ('converted','cancelled')";
                $p = ['cid' => $companyId];
                if ($sd) { $sql .= " AND po.delivery_date >= :sd"; $p['sd'] = $sd; }
                if ($ed) { $sql .= " AND po.delivery_date <= :ed"; $p['ed'] = $ed; }
                $sql .= " GROUP BY po.id ORDER BY po.delivery_date ASC, po.id ASC";
                return $db->fetchAll($sql, $p);

            case 'register':
            default:
                return self::listPreOrders($companyId, $filters);
        }
    }
}
