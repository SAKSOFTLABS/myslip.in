<?php
namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

/**
 * Operational Delivery Status Tracking Service for:
 *  1. Completed Sales (separate tab & dataset)
 *  2. Pre-Orders (separate tab & dataset, organized by Customer / Party)
 *
 * Strictly tracking-only: NEVER mutates Sales invoices, Pre-Orders, Receipts,
 * Payments, Customer/Supplier balances, Stock movements, Ledgers, or GST data.
 * Supports ONLY two delivery statuses: `pending` and `delivered`.
 */
class DeliveryStatusService
{
    public const STATUS_PENDING   = 'pending';
    public const STATUS_DELIVERED = 'delivered';

    public const SOURCE_SALE      = 'sale';
    public const SOURCE_PRE_ORDER = 'pre_order';

    /** Safe cap for expanding single-row integer quantities into individual trackable units */
    public const MAX_UNIT_EXPANSION = 50;

    private static bool $schemaChecked = false;

    /**
     * Check whether Delivery Status Update is enabled in Global Settings.
     */
    public static function isEnabled(?int $companyId = null): bool
    {
        return GlobalSettingsService::isDeliveryStatusUpdateEnabled($companyId);
    }

    /**
     * Idempotently ensure delivery tables & RBAC permissions exist (never runs DDL inside a transaction).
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

            $db->execute(
                "CREATE TABLE IF NOT EXISTS `delivery_status_records` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `financial_year_id` INT UNSIGNED NULL DEFAULT NULL,
                    `source_type` ENUM('sale', 'pre_order') NOT NULL,
                    `source_id` INT UNSIGNED NOT NULL,
                    `source_item_id` INT UNSIGNED NOT NULL,
                    `allocation_id` INT UNSIGNED NULL DEFAULT NULL,
                    `item_id` INT UNSIGNED NOT NULL,
                    `customer_id` INT UNSIGNED NULL DEFAULT NULL,
                    `unit_key` VARCHAR(80) NOT NULL,
                    `unit_sequence` INT UNSIGNED NOT NULL DEFAULT 1,
                    `barcode` VARCHAR(100) NULL DEFAULT NULL,
                    `quantity` DECIMAL(15,3) NOT NULL DEFAULT 1.000,
                    `delivery_status` ENUM('pending', 'delivered') NOT NULL DEFAULT 'pending',
                    `delivered_at` DATETIME NULL DEFAULT NULL,
                    `delivered_by` INT UNSIGNED NULL DEFAULT NULL,
                    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
                    `remarks` VARCHAR(255) NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY `uk_dsr_comp_unit` (`company_id`, `source_type`, `source_id`, `source_item_id`, `unit_key`),
                    KEY `idx_dsr_comp_type_status` (`company_id`, `source_type`, `delivery_status`),
                    KEY `idx_dsr_comp_fy` (`company_id`, `financial_year_id`),
                    KEY `idx_dsr_comp_source` (`company_id`, `source_type`, `source_id`),
                    KEY `idx_dsr_comp_barcode` (`company_id`, `barcode`),
                    CONSTRAINT `fk_dsr_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $db->execute(
                "CREATE TABLE IF NOT EXISTS `delivery_status_history` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `delivery_record_id` INT UNSIGNED NOT NULL,
                    `source_type` ENUM('sale', 'pre_order') NOT NULL,
                    `source_id` INT UNSIGNED NOT NULL,
                    `source_item_id` INT UNSIGNED NOT NULL,
                    `item_id` INT UNSIGNED NOT NULL,
                    `barcode` VARCHAR(100) NULL DEFAULT NULL,
                    `unit_key` VARCHAR(80) NOT NULL,
                    `previous_status` ENUM('pending', 'delivered') NOT NULL,
                    `new_status` ENUM('pending', 'delivered') NOT NULL,
                    `delivered_at` DATETIME NULL DEFAULT NULL,
                    `remarks` VARCHAR(255) NULL DEFAULT NULL,
                    `changed_by` INT UNSIGNED NULL DEFAULT NULL,
                    `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY `idx_dsh_comp_record` (`company_id`, `delivery_record_id`, `changed_at`),
                    KEY `idx_dsh_comp_source` (`company_id`, `source_type`, `source_id`),
                    CONSTRAINT `fk_dsh_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
                    CONSTRAINT `fk_dsh_record` FOREIGN KEY (`delivery_record_id`) REFERENCES `delivery_status_records` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $hasPermTable = !empty($db->fetchAll("SHOW TABLES LIKE 'permissions'"));
            if ($hasPermTable) {
                $existingCnt = (int)$db->fetchValue("SELECT COUNT(*) FROM `permissions` WHERE `module` = 'delivery_status'");
                $perms = [
                    ['delivery_status.view',   'view',   'View Delivery Status Update', 'View Completed Sales and Pre-Order delivery tracking screen (read-only without update permission)', 0, 860],
                    ['delivery_status.update', 'update', 'Update Delivery Status',      'Mark individual Sales / Pre-Order items or barcodes as Delivered or Pending and record delivery audit history', 0, 861],
                ];
                foreach ($perms as $p) {
                    $db->execute(
                        "INSERT IGNORE INTO `permissions` (`perm_key`, `module`, `module_label`, `action`, `display_name`, `description`, `is_sensitive`, `sort_order`)
                         VALUES (:pkey, 'delivery_status', 'Delivery Status Update', :act, :dname, :descr, :sens, :ord)",
                        ['pkey' => $p[0], 'act' => $p[1], 'dname' => $p[2], 'descr' => $p[3], 'sens' => $p[4], 'ord' => $p[5]]
                    );
                }
                $db->execute(
                    "INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
                     SELECT r.id, p.id FROM `roles` r
                     JOIN `permissions` p ON p.module = 'delivery_status'
                     WHERE r.slug = 'company_admin' OR r.is_protected = 1"
                );
                $afterCnt = (int)$db->fetchValue("SELECT COUNT(*) FROM `permissions` WHERE `module` = 'delivery_status'");
                if ($afterCnt > $existingCnt) {
                    $db->execute("UPDATE `company_users` SET `permission_version` = COALESCE(`permission_version`, 1) + 1");
                    PermissionService::clearCache();
                } elseif (
                    !empty($_SESSION['_rbac_cache']['context']['is_company_admin']) &&
                    empty($_SESSION['_rbac_cache']['context']['permissions']['delivery_status.view'])
                ) {
                    PermissionService::clearCache();
                }
            }

            self::$schemaChecked = true;
        } catch (\Throwable $e) {
            error_log('DeliveryStatusService::ensureSchemaAndPermissions warning: ' . $e->getMessage());
        }
    }

    /**
     * Pure date difference helper: ($toYmd - $fromYmd) in whole days.
     */
    public static function diffDays(string $fromYmd, string $toYmd): int
    {
        $from = new DateTimeImmutable(substr($fromYmd, 0, 10));
        $to   = new DateTimeImmutable(substr($toYmd, 0, 10));
        return (int)$from->diff($to)->format('%r%a');
    }

    /**
     * Compute Pending Days display metadata for a Completed Sales row.
     */
    public static function evaluateSalesPending(string $invoiceDate, string $invoiceStatus, string $deliveryStatus, ?string $deliveredAt, ?string $todayYmd = null): array
    {
        $today = $todayYmd ?: date('Y-m-d');
        $daysSince = max(0, self::diffDays($invoiceDate, $today));
        $dayWord = ($daysSince === 1) ? 'Day' : 'Days';

        if (strtolower($invoiceStatus) !== 'active') {
            return [
                'type' => 'cancelled',
                'days' => $daysSince,
                'label' => ucfirst($invoiceStatus) . " — {$daysSince} {$dayWord}",
                'badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle',
            ];
        }

        if ($deliveryStatus === self::STATUS_DELIVERED) {
            $delDateStr = $deliveredAt ? date('d-m-Y', strtotime($deliveredAt)) : date('d-m-Y');
            return [
                'type' => 'delivered',
                'days' => 0,
                'label' => $delDateStr,
                'badge_class' => 'bg-success-subtle text-success border border-success-subtle',
            ];
        }

        return [
            'type' => 'pending',
            'days' => $daysSince,
            'label' => $daysSince === 0 ? 'Pending – Today' : "Pending – {$daysSince} {$dayWord}",
            'badge_class' => $daysSince > 0
                ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'
                : 'bg-info-subtle text-info-emphasis border border-info-subtle',
        ];
    }

    /**
     * Compute Expected Delivery Date & Overdue Days display metadata for a Pre-Order row.
     */
    public static function evaluatePreOrderOverdue(?string $expectedDate, string $bookingStatus, string $deliveryStatus, ?string $deliveredAt, ?string $todayYmd = null): array
    {
        $today = $todayYmd ?: date('Y-m-d');

        if (strtolower($bookingStatus) === 'cancelled') {
            return [
                'type' => 'cancelled',
                'days' => null,
                'label' => 'Cancelled',
                'badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle',
            ];
        }

        if ($deliveryStatus === self::STATUS_DELIVERED) {
            $delDateStr = $deliveredAt ? date('d-m-Y', strtotime($deliveredAt)) : date('d-m-Y');
            return [
                'type' => 'delivered',
                'days' => 0,
                'label' => $delDateStr,
                'badge_class' => 'bg-success-subtle text-success border border-success-subtle',
            ];
        }

        $exp = trim((string)($expectedDate ?? ''));
        if ($exp === '' || $exp === '0000-00-00') {
            return [
                'type' => 'not_set',
                'days' => null,
                'label' => 'Not Set',
                'badge_class' => 'bg-light text-muted border',
            ];
        }

        $expYmd = substr($exp, 0, 10);
        $diff = self::diffDays($expYmd, $today); // positive => overdue, 0 => due today, negative => future

        if ($diff < 0) {
            return [
                'type' => 'future',
                'days' => 0,
                'label' => date('d-m-Y', strtotime($expYmd)),
                'badge_class' => 'bg-light text-dark border',
            ];
        }

        if ($diff === 0) {
            return [
                'type' => 'due_today',
                'days' => 0,
                'label' => 'Due Today',
                'badge_class' => 'bg-warning text-dark',
            ];
        }

        $dayWord = ($diff === 1) ? 'Day' : 'Days';
        return [
            'type' => 'overdue',
            'days' => $diff,
            'label' => "Overdue – {$diff} {$dayWord}",
            'badge_class' => 'bg-danger text-white',
        ];
    }

    /**
     * Load Completed Sales rows for delivery tracking (strictly separated from Pre-Orders).
     * Respects Company isolation, active Financial Year, RBAC record scope, and all filters.
     */
    public static function getCompletedSalesRows(int $companyId, int $fyId, array $filters = [], ?string $todayYmd = null): array
    {
        self::ensureSchemaAndPermissions();
        SettlementEngine::syncCompanyIfNeeded($companyId);

        $db = Database::getInstance();
        $today = $todayYmd ?: date('Y-m-d');

        $fromDate   = trim((string)($filters['from_date'] ?? ''));
        $toDate     = trim((string)($filters['to_date'] ?? ''));
        $customerId = (int)($filters['customer_id'] ?? 0);
        $itemId     = (int)($filters['item_id'] ?? 0);
        $delFilter  = strtolower(trim((string)($filters['delivery_status'] ?? 'all'))); // all | pending | delivered | cancelled
        $search     = trim((string)($filters['search'] ?? ''));
        $createdBy  = !empty($filters['created_by']) ? (int)$filters['created_by'] : 0;
        $allowedCustIds = is_array($filters['allowed_customer_ids'] ?? null) ? $filters['allowed_customer_ids'] : [];

        $sql = "SELECT
                    s.id AS sale_id,
                    s.financial_year_id,
                    s.invoice_number,
                    s.invoice_date,
                    s.customer_id,
                    s.customer_name,
                    s.payment_status,
                    s.status AS invoice_status,
                    s.cancelled_reason,
                    s.cancelled_at,
                    s.grand_total,
                    si.id AS sales_item_id,
                    si.item_id,
                    si.item_name,
                    si.barcode AS line_barcode,
                    si.quantity AS line_quantity,
                    si.unit_name,
                    i.barcode AS master_barcode
                FROM `sales` s
                JOIN `sales_items` si ON si.sale_id = s.id AND si.company_id = s.company_id
                LEFT JOIN `items` i ON i.id = si.item_id AND i.company_id = s.company_id
                WHERE s.company_id = :cid";
        $params = ['cid' => $companyId];

        if ($fyId > 0) {
            $sql .= " AND s.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }
        if ($fromDate !== '') {
            $sql .= " AND s.invoice_date >= :fdate";
            $params['fdate'] = $fromDate;
        }
        if ($toDate !== '') {
            $sql .= " AND s.invoice_date <= :tdate";
            $params['tdate'] = $toDate;
        }
        if ($customerId > 0) {
            $sql .= " AND s.customer_id = :cust_id";
            $params['cust_id'] = $customerId;
        }
        if ($itemId > 0) {
            $sql .= " AND si.item_id = :item_id";
            $params['item_id'] = $itemId;
        }
        if ($createdBy > 0) {
            $sql .= " AND s.created_by = :cby";
            $params['cby'] = $createdBy;
        }
        if (!empty($allowedCustIds)) {
            $cleanCust = array_values(array_filter(array_map('intval', $allowedCustIds), static fn($v) => $v > 0));
            if (!empty($cleanCust)) {
                $sql .= " AND s.customer_id IN (" . implode(',', $cleanCust) . ")";
            }
        }
        if ($search !== '') {
            $sql .= " AND (s.invoice_number LIKE :q1 OR s.customer_name LIKE :q2 OR si.item_name LIKE :q3 OR COALESCE(si.barcode, '') LIKE :q4 OR COALESCE(i.barcode, '') LIKE :q5)";
            $like = '%' . $search . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
            $params['q5'] = $like;
        }

        $sql .= " ORDER BY s.invoice_date DESC, s.id DESC, si.id ASC";
        $rawLines = $db->fetchAll($sql, $params);

        // Fetch existing delivery_status_records for these sales in one query
        $saleIds = array_values(array_unique(array_map(static fn($r) => (int)$r['sale_id'], $rawLines)));
        $recMap = [];
        $histCountMap = [];
        if (!empty($saleIds)) {
            $in = implode(',', $saleIds);
            $recRows = $db->fetchAll(
                "SELECT dsr.*, u.full_name AS updated_by_name, du.full_name AS delivered_by_name
                 FROM `delivery_status_records` dsr
                 LEFT JOIN `users` u ON u.id = dsr.updated_by
                 LEFT JOIN `users` du ON du.id = dsr.delivered_by
                 WHERE dsr.company_id = :cid AND dsr.source_type = 'sale' AND dsr.source_id IN ({$in})",
                ['cid' => $companyId]
            );
            foreach ($recRows as $rr) {
                $k = $rr['source_id'] . ':' . $rr['source_item_id'] . ':' . $rr['unit_key'];
                $recMap[$k] = $rr;
            }
            $hRows = $db->fetchAll(
                "SELECT `delivery_record_id`, COUNT(*) AS cnt
                 FROM `delivery_status_history`
                 WHERE `company_id` = :cid AND `source_type` = 'sale' AND `source_id` IN ({$in})
                 GROUP BY `delivery_record_id`",
                ['cid' => $companyId]
            );
            foreach ($hRows as $hr) {
                $histCountMap[(int)$hr['delivery_record_id']] = (int)$hr['cnt'];
            }
        }

        $rows = [];
        $summary = [
            'total_active_units' => 0,
            'pending_count'      => 0,
            'delivered_count'    => 0,
            'cancelled_count'    => 0,
        ];

        foreach ($rawLines as $line) {
            $saleId      = (int)$line['sale_id'];
            $siId        = (int)$line['sales_item_id'];
            $invStatus   = strtolower((string)($line['invoice_status'] ?? 'active'));
            $isCancelled = ($invStatus !== 'active');
            $lineQty     = (float)$line['line_quantity'];
            $lineBarcode = trim((string)($line['line_barcode'] ?? ''));
            $displayBc   = $lineBarcode !== '' ? $lineBarcode : trim((string)($line['master_barcode'] ?? ''));

            // Determine individual unit slots cleanly:
            // - Cancelled bills are shown as a single clearly-marked non-deliverable row (never expanded into pending units)
            // - Active rows with integer quantity 2..MAX_UNIT_EXPANSION expand into individual trackable units so partial delivery works
            $isWholeMulti = (!$isCancelled && $lineQty > 1 && abs($lineQty - round($lineQty)) < 0.0001 && (int)round($lineQty) <= self::MAX_UNIT_EXPANSION);
            $unitCount = $isWholeMulti ? (int)round($lineQty) : 1;

            for ($u = 1; $u <= $unitCount; $u++) {
                $unitKey = $unitCount > 1 ? "si_{$siId}_u{$u}" : "si_{$siId}";
                $unitQty = $unitCount > 1 ? 1.0 : $lineQty;
                $mapKey  = "{$saleId}:{$siId}:{$unitKey}";
                $rec     = $recMap[$mapKey] ?? null;

                $delStatus = $isCancelled
                    ? 'cancelled'
                    : ($rec ? (string)$rec['delivery_status'] : self::STATUS_PENDING);
                $deliveredAt = (!$isCancelled && $rec && $delStatus === self::STATUS_DELIVERED) ? ($rec['delivered_at'] ?? null) : null;
                $recId = $rec ? (int)$rec['id'] : 0;

                // Update summary counts across all matching date/customer/item/search records (before status tab filter)
                if ($isCancelled) {
                    $summary['cancelled_count']++;
                } else {
                    $summary['total_active_units']++;
                    if ($delStatus === self::STATUS_DELIVERED) {
                        $summary['delivered_count']++;
                    } else {
                        $summary['pending_count']++;
                    }
                }

                // Apply delivery_status filter strictly:
                // - 'pending' NEVER includes cancelled invoices
                // - 'delivered' shows delivered active items
                // - 'cancelled' shows failed/cancelled invoices
                if ($delFilter === 'pending' && ($isCancelled || $delStatus !== self::STATUS_PENDING)) {
                    continue;
                }
                if ($delFilter === 'delivered' && ($isCancelled || $delStatus !== self::STATUS_DELIVERED)) {
                    continue;
                }
                if ($delFilter === 'cancelled' && !$isCancelled) {
                    continue;
                }

                $pendingMeta = self::evaluateSalesPending((string)$line['invoice_date'], $invStatus, $delStatus, $deliveredAt, $today);

                $rows[] = [
                    'source_type'     => self::SOURCE_SALE,
                    'record_id'       => $recId,
                    'sale_id'         => $saleId,
                    'sales_item_id'   => $siId,
                    'financial_year_id' => (int)$line['financial_year_id'],
                    'invoice_date'    => (string)$line['invoice_date'],
                    'invoice_number'  => (string)$line['invoice_number'],
                    'customer_id'     => (int)$line['customer_id'],
                    'customer_name'   => (string)$line['customer_name'],
                    'item_id'         => (int)$line['item_id'],
                    'item_name'       => (string)$line['item_name'],
                    'barcode'         => $displayBc,
                    'unit_key'        => $unitKey,
                    'unit_sequence'   => $u,
                    'unit_total'      => $unitCount,
                    'quantity'        => $unitQty,
                    'unit_name'       => (string)($line['unit_name'] ?? 'PCS'),
                    'invoice_status'  => $invStatus,
                    'is_cancelled'    => $isCancelled,
                    'cancelled_reason'=> (string)($line['cancelled_reason'] ?? ''),
                    'payment_status'  => strtolower((string)($line['payment_status'] ?? 'unpaid')),
                    'delivery_status' => $delStatus,
                    'delivered_at'    => $deliveredAt,
                    'delivered_by_name' => $rec['delivered_by_name'] ?? ($rec['updated_by_name'] ?? null),
                    'remarks'         => $rec['remarks'] ?? null,
                    'history_count'   => $recId > 0 ? ($histCountMap[$recId] ?? 0) : 0,
                    'pending_meta'    => $pendingMeta,
                ];
            }
        }

        return [
            'rows'    => $rows,
            'summary' => $summary,
        ];
    }

    /**
     * Load Pre-Orders rows organized by Customer / Party (strictly separated from Completed Sales).
     * Uses existing `pre_orders`, `pre_order_bookings`, and `pre_order_allocations` without inventing barcodes.
     */
    public static function getPreOrderRows(int $companyId, int $fyId, array $filters = [], ?string $todayYmd = null): array
    {
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();
        $today = $todayYmd ?: date('Y-m-d');

        // Verify Pre-Order tables exist (graceful empty result if Pre-Order module has never been initialized)
        $hasPo = !empty($db->fetchAll("SHOW TABLES LIKE 'pre_orders'")) && !empty($db->fetchAll("SHOW TABLES LIKE 'pre_order_bookings'"));
        if (!$hasPo) {
            return [
                'rows'    => [],
                'summary' => ['total_active_units' => 0, 'pending_count' => 0, 'delivered_count' => 0, 'overdue_count' => 0, 'cancelled_count' => 0],
            ];
        }

        $fromDate     = trim((string)($filters['from_date'] ?? ''));
        $toDate       = trim((string)($filters['to_date'] ?? ''));
        $expFromDate  = trim((string)($filters['expected_from_date'] ?? ''));
        $expToDate    = trim((string)($filters['expected_to_date'] ?? ''));
        $customerId   = (int)($filters['customer_id'] ?? 0);
        $itemId       = (int)($filters['item_id'] ?? 0);
        $delFilter    = strtolower(trim((string)($filters['delivery_status'] ?? 'all'))); // all | pending | delivered | cancelled
        $search       = trim((string)($filters['search'] ?? ''));
        $allowedCustIds = is_array($filters['allowed_customer_ids'] ?? null) ? $filters['allowed_customer_ids'] : [];

        $sql = "SELECT
                    po.id AS pre_order_id,
                    po.financial_year_id,
                    po.voucher_number AS pre_order_number,
                    po.pre_order_date,
                    po.delivery_date AS expected_delivery_date,
                    po.item_id,
                    po.item_name,
                    po.unit_name,
                    po.status AS pre_order_status,
                    pob.id AS booking_id,
                    pob.customer_id,
                    pob.customer_name,
                    pob.booking_date,
                    pob.quantity AS booking_quantity,
                    pob.paid_amount,
                    pob.balance_amount,
                    pob.payment_status,
                    pob.allocated_qty,
                    pob.invoiced_qty,
                    pob.booking_status,
                    pob.cancelled_reason
                FROM `pre_order_bookings` pob
                JOIN `pre_orders` po ON po.id = pob.pre_order_id AND po.company_id = pob.company_id
                WHERE pob.company_id = :cid";
        $params = ['cid' => $companyId];

        if ($fyId > 0) {
            $sql .= " AND po.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }
        if ($fromDate !== '') {
            $sql .= " AND po.pre_order_date >= :fdate";
            $params['fdate'] = $fromDate;
        }
        if ($toDate !== '') {
            $sql .= " AND po.pre_order_date <= :tdate";
            $params['tdate'] = $toDate;
        }
        if ($expFromDate !== '') {
            $sql .= " AND po.delivery_date IS NOT NULL AND po.delivery_date >= :efdate";
            $params['efdate'] = $expFromDate;
        }
        if ($expToDate !== '') {
            $sql .= " AND po.delivery_date IS NOT NULL AND po.delivery_date <= :etdate";
            $params['etdate'] = $expToDate;
        }
        if ($customerId > 0) {
            $sql .= " AND pob.customer_id = :cust_id";
            $params['cust_id'] = $customerId;
        }
        if ($itemId > 0) {
            $sql .= " AND po.item_id = :item_id";
            $params['item_id'] = $itemId;
        }
        if (!empty($allowedCustIds)) {
            $cleanCust = array_values(array_filter(array_map('intval', $allowedCustIds), static fn($v) => $v > 0));
            if (!empty($cleanCust)) {
                $sql .= " AND pob.customer_id IN (" . implode(',', $cleanCust) . ")";
            }
        }

        // Organized by Customer / Party first, then most recent Pre-Order
        $sql .= " ORDER BY pob.customer_name ASC, po.pre_order_date DESC, po.id DESC, pob.id ASC";
        $bookings = $db->fetchAll($sql, $params);

        $bookingIds = array_values(array_unique(array_map(static fn($r) => (int)$r['booking_id'], $bookings)));
        $poIds      = array_values(array_unique(array_map(static fn($r) => (int)$r['pre_order_id'], $bookings)));

        // Load active barcode allocations per booking (if any exist)
        $allocsByBooking = [];
        if (!empty($bookingIds) && !empty($db->fetchAll("SHOW TABLES LIKE 'pre_order_allocations'"))) {
            $inB = implode(',', $bookingIds);
            $aRows = $db->fetchAll(
                "SELECT `id`, `booking_id`, `barcode`, `allocated_qty`, `converted_qty`, `status`
                 FROM `pre_order_allocations`
                 WHERE `company_id` = :cid AND `booking_id` IN ({$inB}) AND `status` != 'released'
                 ORDER BY `id` ASC",
                ['cid' => $companyId]
            );
            foreach ($aRows as $ar) {
                $allocsByBooking[(int)$ar['booking_id']][] = $ar;
            }
        }

        // Load existing delivery_status_records for these Pre-Orders
        $recMap = [];
        $histCountMap = [];
        if (!empty($poIds)) {
            $inPo = implode(',', $poIds);
            $recRows = $db->fetchAll(
                "SELECT dsr.*, u.full_name AS updated_by_name, du.full_name AS delivered_by_name
                 FROM `delivery_status_records` dsr
                 LEFT JOIN `users` u ON u.id = dsr.updated_by
                 LEFT JOIN `users` du ON du.id = dsr.delivered_by
                 WHERE dsr.company_id = :cid AND dsr.source_type = 'pre_order' AND dsr.source_id IN ({$inPo})",
                ['cid' => $companyId]
            );
            foreach ($recRows as $rr) {
                $k = $rr['source_id'] . ':' . $rr['source_item_id'] . ':' . $rr['unit_key'];
                $recMap[$k] = $rr;
            }
            $hRows = $db->fetchAll(
                "SELECT `delivery_record_id`, COUNT(*) AS cnt
                 FROM `delivery_status_history`
                 WHERE `company_id` = :cid AND `source_type` = 'pre_order' AND `source_id` IN ({$inPo})
                 GROUP BY `delivery_record_id`",
                ['cid' => $companyId]
            );
            foreach ($hRows as $hr) {
                $histCountMap[(int)$hr['delivery_record_id']] = (int)$hr['cnt'];
            }
        }

        $rows = [];
        $summary = [
            'total_active_units' => 0,
            'pending_count'      => 0,
            'delivered_count'    => 0,
            'overdue_count'      => 0,
            'cancelled_count'    => 0,
        ];

        $searchLower = mb_strtolower($search);

        foreach ($bookings as $bk) {
            $poId       = (int)$bk['pre_order_id'];
            $bookingId  = (int)$bk['booking_id'];
            $bkStatus   = strtolower((string)($bk['booking_status'] ?? 'open'));
            $poStatus   = strtolower((string)($bk['pre_order_status'] ?? 'open'));
            $isCancelled = ($bkStatus === 'cancelled' || $poStatus === 'cancelled');
            $bookQty    = (float)$bk['booking_quantity'];
            $invQty     = (float)($bk['invoiced_qty'] ?? 0);

            // Build display slots:
            // - If active allocations with barcodes exist, show each allocated barcode separately (plus any remaining unallocated qty)
            // - Otherwise show the booking row using existing Pre-Order item identity & quantity (never inventing serial numbers)
            $slots = [];
            $allocs = !$isCancelled ? ($allocsByBooking[$bookingId] ?? []) : [];
            $allocWithBc = array_values(array_filter($allocs, static fn($a) => trim((string)($a['barcode'] ?? '')) !== ''));

            if (!empty($allocWithBc)) {
                $sumAlloc = 0.0;
                foreach ($allocWithBc as $idx => $al) {
                    $aQty = (float)$al['allocated_qty'];
                    $sumAlloc += $aQty;
                    $aConv = (float)($al['converted_qty'] ?? 0);
                    $slots[] = [
                        'unit_key'       => 'poa_' . (int)$al['id'],
                        'allocation_id'  => (int)$al['id'],
                        'unit_sequence'  => $idx + 1,
                        'barcode'        => trim((string)$al['barcode']),
                        'quantity'       => $aQty,
                        'invoice_status' => ($aConv > 0 || $invQty >= $bookQty) ? 'invoiced' : 'not_invoiced',
                    ];
                }
                $remQty = round($bookQty - $sumAlloc, 3);
                if ($remQty > 0.0001) {
                    $slots[] = [
                        'unit_key'       => "pob_{$bookingId}_rem",
                        'allocation_id'  => null,
                        'unit_sequence'  => count($slots) + 1,
                        'barcode'        => '',
                        'quantity'       => $remQty,
                        'invoice_status' => ($invQty >= $bookQty) ? 'invoiced' : 'not_invoiced',
                    ];
                }
            } else {
                $slots[] = [
                    'unit_key'       => "pob_{$bookingId}",
                    'allocation_id'  => null,
                    'unit_sequence'  => 1,
                    'barcode'        => '',
                    'quantity'       => $bookQty,
                    'invoice_status' => ($invQty > 0) ? 'invoiced' : 'not_invoiced',
                ];
            }

            foreach ($slots as $slot) {
                // Apply search filter (matches Pre-Order #, Customer, Item, or Barcode)
                if ($searchLower !== '') {
                    $hay = mb_strtolower(
                        (string)$bk['pre_order_number'] . ' ' .
                        (string)$bk['customer_name'] . ' ' .
                        (string)$bk['item_name'] . ' ' .
                        (string)$slot['barcode']
                    );
                    if (!str_contains($hay, $searchLower)) {
                        continue;
                    }
                }

                $mapKey = "{$poId}:{$bookingId}:{$slot['unit_key']}";
                $rec    = $recMap[$mapKey] ?? null;
                $recId  = $rec ? (int)$rec['id'] : 0;

                $delStatus = $isCancelled
                    ? 'cancelled'
                    : ($rec ? (string)$rec['delivery_status'] : self::STATUS_PENDING);
                $deliveredAt = (!$isCancelled && $rec && $delStatus === self::STATUS_DELIVERED) ? ($rec['delivered_at'] ?? null) : null;

                $overdueMeta = self::evaluatePreOrderOverdue(
                    $bk['expected_delivery_date'] ?? null,
                    $isCancelled ? 'cancelled' : $bkStatus,
                    $delStatus,
                    $deliveredAt,
                    $today
                );

                if ($isCancelled) {
                    $summary['cancelled_count']++;
                } else {
                    $summary['total_active_units']++;
                    if ($delStatus === self::STATUS_DELIVERED) {
                        $summary['delivered_count']++;
                    } else {
                        $summary['pending_count']++;
                        if ($overdueMeta['type'] === 'overdue') {
                            $summary['overdue_count']++;
                        }
                    }
                }

                if ($delFilter === 'pending' && ($isCancelled || $delStatus !== self::STATUS_PENDING)) {
                    continue;
                }
                if ($delFilter === 'delivered' && ($isCancelled || $delStatus !== self::STATUS_DELIVERED)) {
                    continue;
                }
                if ($delFilter === 'cancelled' && !$isCancelled) {
                    continue;
                }

                $rows[] = [
                    'source_type'            => self::SOURCE_PRE_ORDER,
                    'record_id'              => $recId,
                    'pre_order_id'           => $poId,
                    'booking_id'             => $bookingId,
                    'allocation_id'          => $slot['allocation_id'],
                    'financial_year_id'      => (int)$bk['financial_year_id'],
                    'pre_order_date'         => (string)$bk['pre_order_date'],
                    'pre_order_number'       => (string)$bk['pre_order_number'],
                    'customer_id'            => (int)$bk['customer_id'],
                    'customer_name'          => (string)$bk['customer_name'],
                    'item_id'                => (int)$bk['item_id'],
                    'item_name'              => (string)$bk['item_name'],
                    'barcode'                => (string)$slot['barcode'],
                    'unit_key'               => (string)$slot['unit_key'],
                    'unit_sequence'          => (int)$slot['unit_sequence'],
                    'quantity'               => (float)$slot['quantity'],
                    'unit_name'              => (string)($bk['unit_name'] ?? 'PCS'),
                    'expected_delivery_date' => $bk['expected_delivery_date'] ?: null,
                    'invoice_status'         => (string)$slot['invoice_status'],
                    'booking_status'         => $isCancelled ? 'cancelled' : $bkStatus,
                    'is_cancelled'           => $isCancelled,
                    'cancelled_reason'       => (string)($bk['cancelled_reason'] ?? ''),
                    'payment_status'         => strtolower((string)($bk['payment_status'] ?? 'unpaid')),
                    'delivery_status'        => $delStatus,
                    'delivered_at'           => $deliveredAt,
                    'delivered_by_name'      => $rec['delivered_by_name'] ?? ($rec['updated_by_name'] ?? null),
                    'remarks'                => $rec['remarks'] ?? null,
                    'history_count'          => $recId > 0 ? ($histCountMap[$recId] ?? 0) : 0,
                    'overdue_meta'           => $overdueMeta,
                ];
            }
        }

        return [
            'rows'    => $rows,
            'summary' => $summary,
        ];
    }

    /**
     * Atomically update delivery status (`pending` | `delivered`) for one individual item/barcode unit
     * and append an immutable entry to `delivery_status_history` + `audit_logs`.
     *
     * STRICTLY tracking-only: NEVER writes to sales, pre_orders, stock, receipts, payments, or ledgers.
     */
    public static function updateStatus(int $companyId, int $userId, array $input): array
    {
        if ($companyId <= 0 || $userId <= 0) {
            throw new RuntimeException('Authenticated user and company are required.');
        }

        self::ensureSchemaAndPermissions();

        $sourceType   = strtolower(trim((string)($input['source_type'] ?? '')));
        $sourceId     = (int)($input['source_id'] ?? 0);
        $sourceItemId = (int)($input['source_item_id'] ?? 0);
        $unitKey      = trim((string)($input['unit_key'] ?? ''));
        $newStatus    = strtolower(trim((string)($input['new_status'] ?? '')));
        $remarks      = mb_substr(trim((string)($input['remarks'] ?? '')), 0, 255);
        $todayYmd     = !empty($input['_today_override']) ? (string)$input['_today_override'] : date('Y-m-d');

        if (!in_array($sourceType, [self::SOURCE_SALE, self::SOURCE_PRE_ORDER], true)) {
            throw new InvalidArgumentException('Invalid delivery tracking source type.');
        }
        if (!in_array($newStatus, [self::STATUS_PENDING, self::STATUS_DELIVERED], true)) {
            throw new InvalidArgumentException('Delivery status must be either Pending or Delivered.');
        }
        if ($sourceId <= 0 || $sourceItemId <= 0 || $unitKey === '' || strlen($unitKey) > 80) {
            throw new InvalidArgumentException('Invalid transaction or unit identifier.');
        }

        $db = Database::getInstance();

        // Validate source record ownership, active (non-cancelled) status, and unit integrity
        $meta = self::validateAndResolveSourceUnit($db, $companyId, $sourceType, $sourceId, $sourceItemId, $unitKey);

        $nowSql = date('Y-m-d H:i:s');

        $result = $db->transaction(function (Database $db) use ($companyId, $userId, $sourceType, $sourceId, $sourceItemId, $unitKey, $newStatus, $remarks, $meta, $nowSql): array {
            $existing = $db->fetchOne(
                "SELECT * FROM `delivery_status_records`
                 WHERE `company_id` = :cid AND `source_type` = :stype AND `source_id` = :sid
                   AND `source_item_id` = :siid AND `unit_key` = :ukey
                 FOR UPDATE",
                [
                    'cid'   => $companyId,
                    'stype' => $sourceType,
                    'sid'   => $sourceId,
                    'siid'  => $sourceItemId,
                    'ukey'  => $unitKey,
                ]
            );

            $prevStatus = $existing ? (string)$existing['delivery_status'] : self::STATUS_PENDING;
            if ($existing && $prevStatus === $newStatus) {
                return [
                    'record_id'       => (int)$existing['id'],
                    'changed'         => false,
                    'previous_status' => $prevStatus,
                    'delivery_status' => $newStatus,
                    'delivered_at'    => $existing['delivered_at'],
                ];
            }

            $deliveredAt = ($newStatus === self::STATUS_DELIVERED) ? $nowSql : null;
            $deliveredBy = ($newStatus === self::STATUS_DELIVERED) ? $userId : null;

            if ($existing) {
                $recordId = (int)$existing['id'];
                $db->execute(
                    "UPDATE `delivery_status_records`
                     SET `delivery_status` = :dstat,
                         `delivered_at` = :dat,
                         `delivered_by` = :dby,
                         `updated_by` = :uby,
                         `remarks` = :rem,
                         `barcode` = :bc,
                         `updated_at` = NOW()
                     WHERE `id` = :id AND `company_id` = :cid",
                    [
                        'dstat' => $newStatus,
                        'dat'   => $deliveredAt,
                        'dby'   => $deliveredBy,
                        'uby'   => $userId,
                        'rem'   => $remarks !== '' ? $remarks : null,
                        'bc'    => $meta['barcode'] !== '' ? $meta['barcode'] : null,
                        'id'    => $recordId,
                        'cid'   => $companyId,
                    ]
                );
            } else {
                $db->execute(
                    "INSERT INTO `delivery_status_records`
                        (`company_id`, `financial_year_id`, `source_type`, `source_id`, `source_item_id`, `allocation_id`,
                         `item_id`, `customer_id`, `unit_key`, `unit_sequence`, `barcode`, `quantity`,
                         `delivery_status`, `delivered_at`, `delivered_by`, `updated_by`, `remarks`, `created_at`, `updated_at`)
                     VALUES
                        (:cid, :fy, :stype, :sid, :siid, :aid,
                         :iid, :cust, :ukey, :useq, :bc, :qty,
                         :dstat, :dat, :dby, :uby, :rem, NOW(), NOW())",
                    [
                        'cid'   => $companyId,
                        'fy'    => $meta['financial_year_id'],
                        'stype' => $sourceType,
                        'sid'   => $sourceId,
                        'siid'  => $sourceItemId,
                        'aid'   => $meta['allocation_id'],
                        'iid'   => $meta['item_id'],
                        'cust'  => $meta['customer_id'],
                        'ukey'  => $unitKey,
                        'useq'  => $meta['unit_sequence'],
                        'bc'    => $meta['barcode'] !== '' ? $meta['barcode'] : null,
                        'qty'   => $meta['quantity'],
                        'dstat' => $newStatus,
                        'dat'   => $deliveredAt,
                        'dby'   => $deliveredBy,
                        'uby'   => $userId,
                        'rem'   => $remarks !== '' ? $remarks : null,
                    ]
                );
                $recordId = (int)$db->lastInsertId();
            }

            // Append immutable audit history row (never overwritten!)
            $db->execute(
                "INSERT INTO `delivery_status_history`
                    (`company_id`, `delivery_record_id`, `source_type`, `source_id`, `source_item_id`, `item_id`,
                     `barcode`, `unit_key`, `previous_status`, `new_status`, `delivered_at`, `remarks`, `changed_by`, `changed_at`)
                 VALUES
                    (:cid, :rid, :stype, :sid, :siid, :iid,
                     :bc, :ukey, :prev, :next, :dat, :rem, :cby, NOW())",
                [
                    'cid'   => $companyId,
                    'rid'   => $recordId,
                    'stype' => $sourceType,
                    'sid'   => $sourceId,
                    'siid'  => $sourceItemId,
                    'iid'   => $meta['item_id'],
                    'bc'    => $meta['barcode'] !== '' ? $meta['barcode'] : null,
                    'ukey'  => $unitKey,
                    'prev'  => $prevStatus,
                    'next'  => $newStatus,
                    'dat'   => $deliveredAt,
                    'rem'   => $remarks !== '' ? $remarks : null,
                    'cby'   => $userId,
                ]
            );

            AuditLog::log('Delivery Status Updated', 'DeliveryStatus', $recordId, [
                'source_type'     => $sourceType,
                'source_id'       => $sourceId,
                'source_item_id'  => $sourceItemId,
                'reference'       => $meta['reference_number'],
                'unit_key'        => $unitKey,
                'barcode'         => $meta['barcode'],
                'previous_status' => $prevStatus,
                'new_status'      => $newStatus,
                'delivered_at'    => $deliveredAt,
            ]);

            return [
                'record_id'       => $recordId,
                'changed'         => true,
                'previous_status' => $prevStatus,
                'delivery_status' => $newStatus,
                'delivered_at'    => $deliveredAt,
            ];
        });

        // Compute fresh pending/overdue badge metadata for immediate UI row refresh
        if ($sourceType === self::SOURCE_SALE) {
            $result['badge_meta'] = self::evaluateSalesPending(
                (string)$meta['invoice_date'],
                'active',
                $result['delivery_status'],
                $result['delivered_at'],
                $todayYmd
            );
        } else {
            $result['badge_meta'] = self::evaluatePreOrderOverdue(
                $meta['expected_delivery_date'],
                'open',
                $result['delivery_status'],
                $result['delivered_at'],
                $todayYmd
            );
        }

        $actorName = (string)($db->fetchValue("SELECT `full_name` FROM `users` WHERE `id` = :uid LIMIT 1", ['uid' => $userId]) ?: 'User');
        $result['updated_by_name'] = $actorName;
        $result['history_count'] = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `delivery_status_history` WHERE `company_id` = :cid AND `delivery_record_id` = :rid",
            ['cid' => $companyId, 'rid' => (int)$result['record_id']]
        );

        return $result;
    }

    /**
     * Validate that a target unit belongs to the active company and is NOT cancelled/failed.
     */
    private static function validateAndResolveSourceUnit(
        Database $db,
        int $companyId,
        string $sourceType,
        int $sourceId,
        int $sourceItemId,
        string $unitKey
    ): array {
        if ($sourceType === self::SOURCE_SALE) {
            $row = $db->fetchOne(
                "SELECT s.id AS sale_id, s.financial_year_id, s.invoice_number, s.invoice_date, s.customer_id, s.status AS invoice_status,
                        si.id AS sales_item_id, si.item_id, si.barcode AS line_barcode, si.quantity, i.barcode AS master_barcode
                 FROM `sales` s
                 JOIN `sales_items` si ON si.sale_id = s.id AND si.company_id = s.company_id
                 LEFT JOIN `items` i ON i.id = si.item_id AND i.company_id = s.company_id
                 WHERE s.company_id = :cid AND s.id = :sid AND si.id = :siid
                 LIMIT 1",
                ['cid' => $companyId, 'sid' => $sourceId, 'siid' => $sourceItemId]
            );
            if (!$row) {
                throw new InvalidArgumentException('Sales invoice item not found or unauthorized.');
            }
            if (strtolower((string)$row['invoice_status']) !== 'active') {
                throw new InvalidArgumentException('Cannot update delivery status for a cancelled or failed Sales invoice.');
            }

            $qty = (float)$row['quantity'];
            $isWholeMulti = ($qty > 1 && abs($qty - round($qty)) < 0.0001 && (int)round($qty) <= self::MAX_UNIT_EXPANSION);
            $unitSeq = 1;
            $unitQty = $qty;
            if ($isWholeMulti) {
                $maxU = (int)round($qty);
                if (!preg_match('/^si_' . $sourceItemId . '_u(\d+)$/', $unitKey, $m) || (int)$m[1] < 1 || (int)$m[1] > $maxU) {
                    throw new InvalidArgumentException('Invalid unit slot key for this Sales line.');
                }
                $unitSeq = (int)$m[1];
                $unitQty = 1.0;
            } else {
                if ($unitKey !== "si_{$sourceItemId}") {
                    throw new InvalidArgumentException('Invalid unit key for this Sales line.');
                }
            }

            $bc = trim((string)($row['line_barcode'] ?? ''));
            if ($bc === '') {
                $bc = trim((string)($row['master_barcode'] ?? ''));
            }

            return [
                'financial_year_id'      => (int)$row['financial_year_id'],
                'reference_number'       => (string)$row['invoice_number'],
                'invoice_date'           => (string)$row['invoice_date'],
                'expected_delivery_date' => null,
                'item_id'                => (int)$row['item_id'],
                'customer_id'            => (int)$row['customer_id'],
                'allocation_id'          => null,
                'unit_sequence'          => $unitSeq,
                'quantity'               => $unitQty,
                'barcode'                => $bc,
            ];
        }

        // Pre-Order source validation
        $bk = $db->fetchOne(
            "SELECT po.id AS pre_order_id, po.financial_year_id, po.voucher_number, po.delivery_date, po.item_id, po.status AS po_status,
                    pob.id AS booking_id, pob.customer_id, pob.quantity, pob.booking_status
             FROM `pre_order_bookings` pob
             JOIN `pre_orders` po ON po.id = pob.pre_order_id AND po.company_id = pob.company_id
             WHERE pob.company_id = :cid AND po.id = :poid AND pob.id = :bid
             LIMIT 1",
            ['cid' => $companyId, 'poid' => $sourceId, 'bid' => $sourceItemId]
        );
        if (!$bk) {
            throw new InvalidArgumentException('Pre-Order booking not found or unauthorized.');
        }
        if (strtolower((string)$bk['po_status']) === 'cancelled' || strtolower((string)$bk['booking_status']) === 'cancelled') {
            throw new InvalidArgumentException('Cannot update delivery status for a cancelled Pre-Order.');
        }

        $allocId = null;
        $barcode = '';
        $unitQty = (float)$bk['quantity'];
        $unitSeq = 1;

        if (preg_match('/^poa_(\d+)$/', $unitKey, $m)) {
            $aid = (int)$m[1];
            $al = $db->fetchOne(
                "SELECT `id`, `barcode`, `allocated_qty` FROM `pre_order_allocations`
                 WHERE `id` = :aid AND `company_id` = :cid AND `booking_id` = :bid AND `status` != 'released' LIMIT 1",
                ['aid' => $aid, 'cid' => $companyId, 'bid' => $sourceItemId]
            );
            if (!$al) {
                throw new InvalidArgumentException('Allocated Pre-Order barcode unit not found.');
            }
            $allocId = (int)$al['id'];
            $barcode = trim((string)($al['barcode'] ?? ''));
            $unitQty = (float)$al['allocated_qty'];
        } elseif ($unitKey !== "pob_{$sourceItemId}" && $unitKey !== "pob_{$sourceItemId}_rem") {
            throw new InvalidArgumentException('Invalid unit key for this Pre-Order booking.');
        }

        return [
            'financial_year_id'      => (int)$bk['financial_year_id'],
            'reference_number'       => (string)$bk['voucher_number'],
            'invoice_date'           => null,
            'expected_delivery_date' => $bk['delivery_date'] ?: null,
            'item_id'                => (int)$bk['item_id'],
            'customer_id'            => (int)$bk['customer_id'],
            'allocation_id'          => $allocId,
            'unit_sequence'          => $unitSeq,
            'quantity'               => $unitQty,
            'barcode'                => $barcode,
        ];
    }

    /**
     * Load complete immutable delivery status audit history for a specific unit/record.
     */
    public static function getHistory(int $companyId, int $recordId): array
    {
        if ($companyId <= 0 || $recordId <= 0) {
            return [];
        }
        self::ensureSchemaAndPermissions();
        $db = Database::getInstance();

        return $db->fetchAll(
            "SELECT h.*, COALESCE(u.full_name, 'System') AS changed_by_name
             FROM `delivery_status_history` h
             LEFT JOIN `users` u ON u.id = h.changed_by
             WHERE h.company_id = :cid AND h.delivery_record_id = :rid
             ORDER BY h.changed_at DESC, h.id DESC",
            ['cid' => $companyId, 'rid' => $recordId]
        );
    }
}
