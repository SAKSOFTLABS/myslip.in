<?php
namespace App\Services;

use App\Core\Database;

/**
 * MYSLIP.IN — Authoritative Payment & Receipt Allocation / Settlement Engine
 *
 * Reconciles Payment Vouchers -> Purchase Vouchers (`payment_allocations`) and
 * Receipt Vouchers -> Sales Vouchers (`receipt_allocations`) using FIFO order,
 * preserving initial bill-level payments (`initial_paid_amount`) separately from
 * voucher allocations so editing bills never double-posts ledger entries.
 *
 * Keeps Supplier/Customer Ledgers, Dashboard Payable/Receivable, Outstanding Reports,
 * and Purchase/Sales voucher statuses 100% consistent and company-isolated.
 */
class SettlementEngine
{
    private static bool $schemaChecked = false;

    /**
     * Idempotently ensure `initial_paid_amount` columns exist on `purchases` and `sales`.
     * NEVER runs DDL while a DB transaction is active.
     */
    public static function ensureSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        try {
            $db = Database::getInstance();
            if ($db->getConnection()->inTransaction()) {
                return;
            }

            foreach (['purchases', 'sales'] as $table) {
                $exists = (int)$db->fetchValue(
                    "SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = 'initial_paid_amount'",
                    ['t' => $table]
                );
                if ($exists === 0) {
                    $db->execute("ALTER TABLE `{$table}` ADD COLUMN `initial_paid_amount` DECIMAL(15,2) NULL DEFAULT NULL AFTER `paid_amount`");
                }
                // Backfill initial_paid_amount once for rows where it is NULL (excluding any existing voucher allocations)
                $allocTable = ($table === 'purchases') ? 'payment_allocations' : 'receipt_allocations';
                $fkCol = ($table === 'purchases') ? 'purchase_id' : 'sale_id';
                $db->execute(
                    "UPDATE `{$table}` t
                     SET t.`initial_paid_amount` = GREATEST(0.00, ROUND(t.`paid_amount` - COALESCE(
                         (SELECT SUM(a.`allocated_amount`) FROM `{$allocTable}` a WHERE a.`{$fkCol}` = t.`id` AND a.`company_id` = t.`company_id`),
                         0.00
                     ), 2))
                     WHERE t.`initial_paid_amount` IS NULL"
                );
            }

            self::$schemaChecked = true;
        } catch (\Throwable $e) {
            error_log('SettlementEngine::ensureSchema warning: ' . $e->getMessage());
        }
    }

    /**
     * Reconcile all active Payment Vouchers against active Purchase Vouchers for one Vendor (FIFO).
     * Never alters accounting `ledger_entries` or deletes actual transaction records.
     */
    public static function reconcileVendorPayables(int $companyId, int $vendorId, ?Database $db = null): array
    {
        if ($companyId <= 0 || $vendorId <= 0) {
            return ['allocated_total' => 0.0, 'outstanding_total' => 0.0];
        }
        $db = $db ?: Database::getInstance();
        if (!$db->getConnection()->inTransaction()) {
            self::ensureSchema();
        }

        // 1. Resolve vendor name & linked account to catch any payments recorded against 'Vendor - <Name>' where vendor_id was NULL
        $vendor = $db->fetchOne(
            "SELECT `id`, `name` FROM `vendors` WHERE `id` = :vid AND `company_id` = :cid LIMIT 1",
            ['vid' => $vendorId, 'cid' => $companyId]
        );
        if ($vendor) {
            $vendorAccName = 'Vendor - ' . trim((string)$vendor['name']);
            $accId = (int)$db->fetchValue(
                "SELECT `id` FROM `accounts` WHERE `company_id` = :cid AND LOWER(TRIM(`account_name`)) = LOWER(:aname) LIMIT 1",
                ['cid' => $companyId, 'aname' => $vendorAccName]
            );
            if ($accId > 0) {
                $db->execute(
                    "UPDATE `payments` SET `vendor_id` = :vid
                     WHERE `company_id` = :cid AND `vendor_id` IS NULL AND `expense_account_id` = :aid",
                    ['vid' => $vendorId, 'cid' => $companyId, 'aid' => $accId]
                );
            }
        }

        // 2. Fetch all active Purchases for this vendor in FIFO order
        $purchases = $db->fetchAll(
            "SELECT `id`, `grand_total`, `paid_amount`, `initial_paid_amount`, `balance_amount`, `payment_status`
             FROM `purchases`
             WHERE `company_id` = :cid AND `vendor_id` = :vid AND `status` = 'active'
             ORDER BY `purchase_date` ASC, `id` ASC",
            ['cid' => $companyId, 'vid' => $vendorId]
        );

        // 3. Fetch all active Payments for this vendor in FIFO order
        $payments = $db->fetchAll(
            "SELECT `id`, `amount`, `payment_date`
             FROM `payments`
             WHERE `company_id` = :cid AND `vendor_id` = :vid AND `status` = 'active' AND `amount` > 0
             ORDER BY `payment_date` ASC, `id` ASC",
            ['cid' => $companyId, 'vid' => $vendorId]
        );

        // 4. Clear stale allocations for this vendor's payments & purchases (safe to rebuild deterministically)
        if (!empty($payments)) {
            $payIds = array_map(static fn($r) => (int)$r['id'], $payments);
            $db->execute(
                "DELETE FROM `payment_allocations` WHERE `company_id` = :cid AND `payment_id` IN (" . implode(',', $payIds) . ")",
                ['cid' => $companyId]
            );
        }
        if (!empty($purchases)) {
            $purIds = array_map(static fn($r) => (int)$r['id'], $purchases);
            $db->execute(
                "DELETE FROM `payment_allocations` WHERE `company_id` = :cid AND `purchase_id` IN (" . implode(',', $purIds) . ")",
                ['cid' => $companyId]
            );
        }

        // 5. FIFO Allocation of active Payments against each Purchase's remaining balance after initial_paid_amount
        $remainingByPurchase = [];
        $initialByPurchase = [];
        $allocatedByPurchase = [];

        foreach ($purchases as $pur) {
            $pid = (int)$pur['id'];
            $grand = round((float)$pur['grand_total'], 2);
            $initPaid = $pur['initial_paid_amount'] !== null
                ? round((float)$pur['initial_paid_amount'], 2)
                : round((float)$pur['paid_amount'], 2);
            $initPaid = max(0.0, min($grand, $initPaid));

            $initialByPurchase[$pid] = $initPaid;
            $allocatedByPurchase[$pid] = 0.0;
            $remainingByPurchase[$pid] = max(0.0, round($grand - $initPaid, 2));
        }

        $insertAlloc = $db->getConnection()->prepare(
            "INSERT INTO `payment_allocations` (`company_id`, `payment_id`, `purchase_id`, `allocated_amount`, `created_at`)
             VALUES (:cid, :pay_id, :pur_id, :amt, NOW())"
        );

        $totalAllocated = 0.0;
        foreach ($payments as $pmt) {
            $payId = (int)$pmt['id'];
            $avail = round((float)$pmt['amount'], 2);
            if ($avail <= 0.004) continue;

            foreach ($purchases as $pur) {
                if ($avail <= 0.004) break;
                $purId = (int)$pur['id'];
                $need = $remainingByPurchase[$purId] ?? 0.0;
                if ($need <= 0.004) continue;

                $alloc = round(min($avail, $need), 2);
                if ($alloc <= 0.004) continue;

                $insertAlloc->execute([
                    'cid' => $companyId,
                    'pay_id' => $payId,
                    'pur_id' => $purId,
                    'amt' => $alloc,
                ]);

                $allocatedByPurchase[$purId] = round($allocatedByPurchase[$purId] + $alloc, 2);
                $remainingByPurchase[$purId] = max(0.0, round($need - $alloc, 2));
                $avail = max(0.0, round($avail - $alloc, 2));
                $totalAllocated = round($totalAllocated + $alloc, 2);
            }
        }

        // 6. Update every active purchase row's paid_amount, balance_amount, and payment_status
        $updatePur = $db->getConnection()->prepare(
            "UPDATE `purchases`
             SET `initial_paid_amount` = :init_paid,
                 `paid_amount` = :paid,
                 `balance_amount` = :bal,
                 `payment_status` = :pstatus
             WHERE `id` = :id AND `company_id` = :cid"
        );

        $outstandingTotal = 0.0;
        foreach ($purchases as $pur) {
            $purId = (int)$pur['id'];
            $grand = round((float)$pur['grand_total'], 2);
            $initPaid = $initialByPurchase[$purId];
            $totalPaid = min($grand, round($initPaid + $allocatedByPurchase[$purId], 2));
            $balance = max(0.0, round($grand - $totalPaid, 2));
            $status = ($balance <= 0.005) ? 'paid' : (($totalPaid > 0.005) ? 'partial' : 'unpaid');

            $updatePur->execute([
                'init_paid' => $initPaid,
                'paid' => $totalPaid,
                'bal' => $balance,
                'pstatus' => $status,
                'id' => $purId,
                'cid' => $companyId,
            ]);

            $outstandingTotal = round($outstandingTotal + $balance, 2);
        }

        return [
            'allocated_total' => $totalAllocated,
            'outstanding_total' => $outstandingTotal,
        ];
    }

    /**
     * Reconcile all active Receipt Vouchers against active Sales Vouchers for one Customer (FIFO).
     */
    public static function reconcileCustomerReceivables(int $companyId, int $customerId, ?Database $db = null): array
    {
        if ($companyId <= 0 || $customerId <= 0) {
            return ['allocated_total' => 0.0, 'outstanding_total' => 0.0];
        }
        $db = $db ?: Database::getInstance();
        if (!$db->getConnection()->inTransaction()) {
            self::ensureSchema();
        }

        // 1. Backfill customer_id for any receipts linked only via 'Customer - <Name>' account
        $customer = $db->fetchOne(
            "SELECT `id`, `name` FROM `customers` WHERE `id` = :cust_id AND `company_id` = :cid LIMIT 1",
            ['cust_id' => $customerId, 'cid' => $companyId]
        );
        if ($customer) {
            $custAccName = 'Customer - ' . trim((string)$customer['name']);
            $accId = (int)$db->fetchValue(
                "SELECT `id` FROM `accounts` WHERE `company_id` = :cid AND LOWER(TRIM(`account_name`)) = LOWER(:aname) LIMIT 1",
                ['cid' => $companyId, 'aname' => $custAccName]
            );
            if ($accId > 0) {
                $db->execute(
                    "UPDATE `receipts` SET `customer_id` = :cust_id
                     WHERE `company_id` = :cid AND `customer_id` IS NULL AND `account_id` = :aid",
                    ['cust_id' => $customerId, 'cid' => $companyId, 'aid' => $accId]
                );
            }
        }

        // 2. Fetch active Sales in FIFO order
        $sales = $db->fetchAll(
            "SELECT `id`, `grand_total`, `paid_amount`, `initial_paid_amount`, `balance_amount`, `payment_status`
             FROM `sales`
             WHERE `company_id` = :cid AND `customer_id` = :cust_id AND `status` = 'active'
             ORDER BY `invoice_date` ASC, `id` ASC",
            ['cid' => $companyId, 'cust_id' => $customerId]
        );

        // Exclude Pre-Order customer advance receipts (already applied to Pre-Order sale initial_paid_amount)
        $preOrderAdvAccId = (int)$db->fetchValue(
            "SELECT `id` FROM `accounts` WHERE `company_id` = :cid AND `account_name` = 'Customer Advances (Pre-Order)' AND `is_deleted` = 0 LIMIT 1",
            ['cid' => $companyId]
        );

        // 3. Fetch active Receipts in FIFO order (excluding Pre-Order advance receipts)
        $recParams = ['cid' => $companyId, 'cust_id' => $customerId];
        $recWhere = "`company_id` = :cid AND `customer_id` = :cust_id AND `status` = 'active' AND `amount` > 0";
        if ($preOrderAdvAccId > 0) {
            $recWhere .= " AND COALESCE(`account_id`, 0) != :po_adv_acc";
            $recParams['po_adv_acc'] = $preOrderAdvAccId;
        }
        $receipts = $db->fetchAll(
            "SELECT `id`, `amount`, `receipt_date`
             FROM `receipts`
             WHERE {$recWhere}
             ORDER BY `receipt_date` ASC, `id` ASC",
            $recParams
        );

        // 4. Clear stale allocations for this customer's receipts & sales
        if (!empty($receipts)) {
            $recIds = array_map(static fn($r) => (int)$r['id'], $receipts);
            $db->execute(
                "DELETE FROM `receipt_allocations` WHERE `company_id` = :cid AND `receipt_id` IN (" . implode(',', $recIds) . ")",
                ['cid' => $companyId]
            );
        }
        if (!empty($sales)) {
            $saleIds = array_map(static fn($r) => (int)$r['id'], $sales);
            $db->execute(
                "DELETE FROM `receipt_allocations` WHERE `company_id` = :cid AND `sale_id` IN (" . implode(',', $saleIds) . ")",
                ['cid' => $companyId]
            );
        }

        // 5. FIFO Allocation
        $remainingBySale = [];
        $initialBySale = [];
        $allocatedBySale = [];

        foreach ($sales as $sale) {
            $sid = (int)$sale['id'];
            $grand = round((float)$sale['grand_total'], 2);
            $initPaid = $sale['initial_paid_amount'] !== null
                ? round((float)$sale['initial_paid_amount'], 2)
                : round((float)$sale['paid_amount'], 2);
            $initPaid = max(0.0, min($grand, $initPaid));

            $initialBySale[$sid] = $initPaid;
            $allocatedBySale[$sid] = 0.0;
            $remainingBySale[$sid] = max(0.0, round($grand - $initPaid, 2));
        }

        $insertAlloc = $db->getConnection()->prepare(
            "INSERT INTO `receipt_allocations` (`company_id`, `receipt_id`, `sale_id`, `allocated_amount`, `created_at`)
             VALUES (:cid, :rec_id, :sale_id, :amt, NOW())"
        );

        $totalAllocated = 0.0;
        foreach ($receipts as $rec) {
            $recId = (int)$rec['id'];
            $avail = round((float)$rec['amount'], 2);
            if ($avail <= 0.004) continue;

            foreach ($sales as $sale) {
                if ($avail <= 0.004) break;
                $sid = (int)$sale['id'];
                $need = $remainingBySale[$sid] ?? 0.0;
                if ($need <= 0.004) continue;

                $alloc = round(min($avail, $need), 2);
                if ($alloc <= 0.004) continue;

                $insertAlloc->execute([
                    'cid' => $companyId,
                    'rec_id' => $recId,
                    'sale_id' => $sid,
                    'amt' => $alloc,
                ]);

                $allocatedBySale[$sid] = round($allocatedBySale[$sid] + $alloc, 2);
                $remainingBySale[$sid] = max(0.0, round($need - $alloc, 2));
                $avail = max(0.0, round($avail - $alloc, 2));
                $totalAllocated = round($totalAllocated + $alloc, 2);
            }
        }

        // 6. Update every active sale row's paid_amount, balance_amount, and payment_status
        $updateSale = $db->getConnection()->prepare(
            "UPDATE `sales`
             SET `initial_paid_amount` = :init_paid,
                 `paid_amount` = :paid,
                 `balance_amount` = :bal,
                 `payment_status` = :pstatus
             WHERE `id` = :id AND `company_id` = :cid"
        );

        $outstandingTotal = 0.0;
        foreach ($sales as $sale) {
            $sid = (int)$sale['id'];
            $grand = round((float)$sale['grand_total'], 2);
            $initPaid = $initialBySale[$sid];
            $totalPaid = min($grand, round($initPaid + $allocatedBySale[$sid], 2));
            $balance = max(0.0, round($grand - $totalPaid, 2));
            $status = ($balance <= 0.005) ? 'paid' : (($totalPaid > 0.005) ? 'partial' : 'unpaid');

            $updateSale->execute([
                'init_paid' => $initPaid,
                'paid' => $totalPaid,
                'bal' => $balance,
                'pstatus' => $status,
                'id' => $sid,
                'cid' => $companyId,
            ]);

            $outstandingTotal = round($outstandingTotal + $balance, 2);
        }

        return [
            'allocated_total' => $totalAllocated,
            'outstanding_total' => $outstandingTotal,
        ];
    }

    /**
     * Fast self-healing sync for a company: reconciles any vendor/customer that has
     * unallocated active payments/receipts alongside open unpaid/partial vouchers.
     */
    public static function syncCompanyIfNeeded(int $companyId): void
    {
        if ($companyId <= 0) {
            return;
        }
        self::ensureSchema();
        $db = Database::getInstance();

        // 1. Find vendors with open purchases AND unallocated active payments
        $pendingVendorRows = $db->fetchAll(
            "SELECT DISTINCT pur.`vendor_id`
             FROM `purchases` pur
             WHERE pur.`company_id` = :cid1 AND pur.`status` = 'active' AND pur.`balance_amount` > 0
               AND EXISTS (
                   SELECT 1 FROM `payments` pm
                   LEFT JOIN `accounts` a ON a.`id` = pm.`expense_account_id`
                   LEFT JOIN `vendors` v ON v.`id` = pur.`vendor_id`
                   WHERE pm.`company_id` = :cid2 AND pm.`status` = 'active' AND pm.`amount` > 0
                     AND (
                         pm.`vendor_id` = pur.`vendor_id`
                         OR (pm.`vendor_id` IS NULL AND v.`name` IS NOT NULL AND LOWER(TRIM(a.`account_name`)) = LOWER(CONCAT('Vendor - ', TRIM(v.`name`))))
                     )
                     AND pm.`amount` > COALESCE((SELECT SUM(pa.`allocated_amount`) FROM `payment_allocations` pa WHERE pa.`payment_id` = pm.`id` AND pa.`company_id` = :cid3), 0) + 0.005
               )",
            ['cid1' => $companyId, 'cid2' => $companyId, 'cid3' => $companyId]
        );
        foreach ($pendingVendorRows as $row) {
            $vid = (int)($row['vendor_id'] ?? 0);
            if ($vid > 0) {
                self::reconcileVendorPayables($companyId, $vid, $db);
            }
        }

        // 2. Find customers with open sales AND unallocated active regular receipts (excluding Pre-Order advance receipts)
        $preOrderAdvAccId = (int)$db->fetchValue(
            "SELECT `id` FROM `accounts` WHERE `company_id` = :cid AND `account_name` = 'Customer Advances (Pre-Order)' AND `is_deleted` = 0 LIMIT 1",
            ['cid' => $companyId]
        );
        $recAdvCond = $preOrderAdvAccId > 0 ? " AND COALESCE(r.`account_id`, 0) != :po_adv_acc" : "";
        $custParams = ['cid1' => $companyId, 'cid2' => $companyId, 'cid3' => $companyId];
        if ($preOrderAdvAccId > 0) {
            $custParams['po_adv_acc'] = $preOrderAdvAccId;
        }

        $pendingCustRows = $db->fetchAll(
            "SELECT DISTINCT s.`customer_id`
             FROM `sales` s
             WHERE s.`company_id` = :cid1 AND s.`status` = 'active' AND s.`balance_amount` > 0
               AND EXISTS (
                   SELECT 1 FROM `receipts` r
                   LEFT JOIN `accounts` a ON a.`id` = r.`account_id`
                   LEFT JOIN `customers` c ON c.`id` = s.`customer_id`
                   WHERE r.`company_id` = :cid2 AND r.`status` = 'active' AND r.`amount` > 0{$recAdvCond}
                     AND (
                         r.`customer_id` = s.`customer_id`
                         OR (r.`customer_id` IS NULL AND c.`name` IS NOT NULL AND LOWER(TRIM(a.`account_name`)) = LOWER(CONCAT('Customer - ', TRIM(c.`name`))))
                     )
                     AND r.`amount` > COALESCE((SELECT SUM(ra.`allocated_amount`) FROM `receipt_allocations` ra WHERE ra.`receipt_id` = r.`id` AND ra.`company_id` = :cid3), 0) + 0.005
               )",
            $custParams
        );
        foreach ($pendingCustRows as $row) {
            $cid = (int)($row['customer_id'] ?? 0);
            if ($cid > 0) {
                self::reconcileCustomerReceivables($companyId, $cid, $db);
            }
        }
    }

    /**
     * Link any unlinked Payment/Receipt vouchers (where vendor_id / customer_id is NULL)
     * that were posted directly to 'Vendor - <Name>' or 'Customer - <Name>' accounts.
     */
    private static function linkOrphanPartyVouchers(int $companyId, string $mode, Database $db): void
    {
        if ($mode === 'payable') {
            $db->execute(
                "UPDATE `payments` pm
                 JOIN `accounts` a ON a.`id` = pm.`expense_account_id` AND a.`company_id` = pm.`company_id`
                 JOIN `vendors` v ON v.`company_id` = pm.`company_id` AND v.`is_deleted` = 0
                      AND LOWER(TRIM(a.`account_name`)) = LOWER(CONCAT('Vendor - ', TRIM(v.`name`)))
                 SET pm.`vendor_id` = v.`id`
                 WHERE pm.`company_id` = :cid AND pm.`vendor_id` IS NULL",
                ['cid' => $companyId]
            );
        } else {
            $db->execute(
                "UPDATE `receipts` r
                 JOIN `accounts` a ON a.`id` = r.`account_id` AND a.`company_id` = r.`company_id`
                 JOIN `customers` c ON c.`company_id` = r.`company_id` AND c.`is_deleted` = 0
                      AND LOWER(TRIM(a.`account_name`)) = LOWER(CONCAT('Customer - ', TRIM(c.`name`)))
                 SET r.`customer_id` = c.`id`
                 WHERE r.`company_id` = :cid AND r.`customer_id` IS NULL",
                ['cid' => $companyId]
            );
        }
    }

    /**
     * Authoritative Party-wise Outstanding Summary for Amount Payable (Suppliers) or Amount Receivable (Customers).
     *
     * Accounting reconciliation:
     *   - Opening Outstanding (before from_date) = Master Opening Balance + prior unpaid bills - prior payments/receipts - prior returns
     *   - Closing / Total Outstanding (as of to_date, or current) = Opening Outstanding + period bills - period payments/receipts - period returns
     *   - Only parties with Total Outstanding > 0 are returned.
     *   - Reconciles 100% with Supplier/Customer Ledgers, Party Detail drill-down, and Dashboard KPIs.
     */
    public static function getPartyOutstandingSummary(int $companyId, string $mode, array $filters = []): array
    {
        $isReceivable = ($mode === 'receivable');
        self::syncCompanyIfNeeded($companyId);
        $db = Database::getInstance();
        self::linkOrphanPartyVouchers($companyId, $isReceivable ? 'receivable' : 'payable', $db);

        $fromDate = !empty($filters['from_date']) ? (string)$filters['from_date'] : '';
        $toDate = !empty($filters['to_date']) ? (string)$filters['to_date'] : '';
        $search = trim((string)($filters['search'] ?? ''));
        $filterPartyId = (int)($filters['party_id'] ?? 0);
        $ignoreRbac = !empty($filters['ignore_rbac']);
        $ownUserId = !$ignoreRbac ? (int)($filters['own_user_id'] ?? 0) : 0;
        $allowedPartyIds = (!$ignoreRbac && !empty($filters['allowed_party_ids']) && is_array($filters['allowed_party_ids']))
            ? array_values(array_filter(array_map('intval', $filters['allowed_party_ids'])))
            : [];

        $partyTable = $isReceivable ? 'customers' : 'vendors';
        $billTable = $isReceivable ? 'sales' : 'purchases';
        $billDateCol = $isReceivable ? 'invoice_date' : 'purchase_date';
        $partyFk = $isReceivable ? 'customer_id' : 'vendor_id';
        $voucherTable = $isReceivable ? 'receipts' : 'payments';
        $voucherDateCol = $isReceivable ? 'receipt_date' : 'payment_date';
        $returnTable = $isReceivable ? 'sales_returns' : 'purchase_returns';
        $positiveBalType = $isReceivable ? 'DR' : 'CR';

        // Exclude Pre-Order customer advance receipts from regular receivable settlement
        $preOrderAdvAccId = 0;
        if ($isReceivable) {
            $preOrderAdvAccId = (int)$db->fetchValue(
                "SELECT `id` FROM `accounts` WHERE `company_id` = :cid AND `account_name` = 'Customer Advances (Pre-Order)' AND `is_deleted` = 0 LIMIT 1",
                ['cid' => $companyId]
            );
        }

        // 1. Load active parties
        $pParams = ['cid' => $companyId];
        $pWhere = "`company_id` = :cid AND `is_deleted` = 0";
        if ($filterPartyId > 0) {
            $pWhere .= " AND `id` = :pid";
            $pParams['pid'] = $filterPartyId;
        }
        if (!empty($allowedPartyIds)) {
            $pWhere .= " AND `id` IN (" . implode(',', $allowedPartyIds) . ")";
        }
        if ($search !== '') {
            $like = "%{$search}%";
            $pWhere .= " AND (`name` LIKE :s1 OR COALESCE(`mobile`, '') LIKE :s2 OR COALESCE(`gstin`, '') LIKE :s3)";
            $pParams['s1'] = $like;
            $pParams['s2'] = $like;
            $pParams['s3'] = $like;
        }

        $parties = $db->fetchAll(
            "SELECT `id`, `name`, `mobile`, `email`, `gstin`, `state`, `opening_balance`, `balance_type`
             FROM `{$partyTable}`
             WHERE {$pWhere}
             ORDER BY `name` ASC",
            $pParams
        );

        if (empty($parties)) {
            return [
                'rows' => [],
                'summary' => self::emptyPartySummary(),
            ];
        }

        $partyMap = [];
        foreach ($parties as $p) {
            $pid = (int)$p['id'];
            $masterOpening = ((string)($p['balance_type'] ?? $positiveBalType) === $positiveBalType)
                ? round((float)$p['opening_balance'], 2)
                : -round((float)$p['opening_balance'], 2);

            $partyMap[$pid] = [
                'party_id' => $pid,
                'party_name' => (string)$p['name'],
                'party_mobile' => (string)($p['mobile'] ?? ''),
                'party_gstin' => (string)($p['gstin'] ?? ''),
                'master_opening' => $masterOpening,
                'opening_outstanding' => $ownUserId > 0 ? 0.0 : $masterOpening,
                'prior_bills_net' => 0.0,
                'prior_vouchers' => 0.0,
                'prior_returns' => 0.0,
                'period_billed' => 0.0,
                'period_initial_paid' => 0.0,
                'period_voucher_paid' => 0.0,
                'period_returns' => 0.0,
                'period_paid' => 0.0,
                'total_outstanding' => 0.0,
                'voucher_count' => 0,
                'open_voucher_count' => 0,
                'unpaid_count' => 0,
                'partial_count' => 0,
                'overdue_count' => 0,
                'overdue_amount' => 0.0,
                '_bills' => [],
                '_vouchers_total_to_date' => 0.0,
                '_returns_total_to_date' => 0.0,
            ];
        }

        $partyIdSql = implode(',', array_keys($partyMap));

        // 2. Fetch active bills up to to_date (or all time)
        $bParams = ['cid' => $companyId];
        $bWhere = "`company_id` = :cid AND `status` = 'active' AND `{$partyFk}` IN ({$partyIdSql})";
        if ($toDate !== '') {
            $bWhere .= " AND `{$billDateCol}` <= :to_date";
            $bParams['to_date'] = $toDate;
        }
        if ($ownUserId > 0) {
            $bWhere .= " AND `created_by` = :own_uid";
            $bParams['own_uid'] = $ownUserId;
        }

        $bills = $db->fetchAll(
            "SELECT `id`, `{$partyFk}` AS party_id, `{$billDateCol}` AS bill_date, `due_date`,
                    `grand_total`, COALESCE(`initial_paid_amount`, `paid_amount`) AS init_paid
             FROM `{$billTable}`
             WHERE {$bWhere}
             ORDER BY `{$billDateCol}` ASC, `id` ASC",
            $bParams
        );

        foreach ($bills as $b) {
            $pid = (int)$b['party_id'];
            if (!isset($partyMap[$pid])) continue;
            $grand = round((float)$b['grand_total'], 2);
            $initPaid = max(0.0, min($grand, round((float)$b['init_paid'], 2)));
            $bDate = (string)$b['bill_date'];

            $partyMap[$pid]['_bills'][] = [
                'id' => (int)$b['id'],
                'bill_date' => $bDate,
                'due_date' => $b['due_date'] ?? null,
                'grand_total' => $grand,
                'init_paid' => $initPaid,
                'in_period' => ($fromDate === '' || $bDate >= $fromDate),
            ];

            if ($fromDate !== '' && $bDate < $fromDate) {
                $partyMap[$pid]['prior_bills_net'] = round($partyMap[$pid]['prior_bills_net'] + ($grand - $initPaid), 2);
            } else {
                $partyMap[$pid]['period_billed'] = round($partyMap[$pid]['period_billed'] + $grand, 2);
                $partyMap[$pid]['period_initial_paid'] = round($partyMap[$pid]['period_initial_paid'] + $initPaid, 2);
                $partyMap[$pid]['voucher_count']++;
            }
        }

        // 3. Fetch active payments/receipts up to to_date (or all time)
        $vParams = ['cid' => $companyId];
        $vWhere = "`company_id` = :cid AND `status` = 'active' AND `amount` > 0 AND `{$partyFk}` IN ({$partyIdSql})";
        if ($toDate !== '') {
            $vWhere .= " AND `{$voucherDateCol}` <= :to_date";
            $vParams['to_date'] = $toDate;
        }
        if ($preOrderAdvAccId > 0) {
            $vWhere .= " AND COALESCE(`account_id`, 0) != :po_adv_acc";
            $vParams['po_adv_acc'] = $preOrderAdvAccId;
        }
        if ($ownUserId > 0) {
            $vWhere .= " AND `created_by` = :own_uid";
            $vParams['own_uid'] = $ownUserId;
        }

        $vouchers = $db->fetchAll(
            "SELECT `{$partyFk}` AS party_id, `{$voucherDateCol}` AS v_date, `amount`
             FROM `{$voucherTable}`
             WHERE {$vWhere}",
            $vParams
        );

        foreach ($vouchers as $v) {
            $pid = (int)$v['party_id'];
            if (!isset($partyMap[$pid])) continue;
            $amt = round((float)$v['amount'], 2);
            $vDate = (string)$v['v_date'];
            $partyMap[$pid]['_vouchers_total_to_date'] = round($partyMap[$pid]['_vouchers_total_to_date'] + $amt, 2);

            if ($fromDate !== '' && $vDate < $fromDate) {
                $partyMap[$pid]['prior_vouchers'] = round($partyMap[$pid]['prior_vouchers'] + $amt, 2);
            } else {
                $partyMap[$pid]['period_voucher_paid'] = round($partyMap[$pid]['period_voucher_paid'] + $amt, 2);
            }
        }

        // 4. Fetch active returns up to to_date (if table exists)
        try {
            $rParams = ['cid' => $companyId];
            $rWhere = "`company_id` = :cid AND `status` = 'active' AND `grand_total` > 0 AND `{$partyFk}` IN ({$partyIdSql})";
            if ($toDate !== '') {
                $rWhere .= " AND `return_date` <= :to_date";
                $rParams['to_date'] = $toDate;
            }
            if ($ownUserId > 0) {
                $rWhere .= " AND `created_by` = :own_uid";
                $rParams['own_uid'] = $ownUserId;
            }
            $returns = $db->fetchAll(
                "SELECT `{$partyFk}` AS party_id, `return_date`, `grand_total`
                 FROM `{$returnTable}`
                 WHERE {$rWhere}",
                $rParams
            );
            foreach ($returns as $ret) {
                $pid = (int)$ret['party_id'];
                if (!isset($partyMap[$pid])) continue;
                $amt = round((float)$ret['grand_total'], 2);
                $rDate = (string)$ret['return_date'];
                $partyMap[$pid]['_returns_total_to_date'] = round($partyMap[$pid]['_returns_total_to_date'] + $amt, 2);

                if ($fromDate !== '' && $rDate < $fromDate) {
                    $partyMap[$pid]['prior_returns'] = round($partyMap[$pid]['prior_returns'] + $amt, 2);
                } else {
                    $partyMap[$pid]['period_returns'] = round($partyMap[$pid]['period_returns'] + $amt, 2);
                }
            }
        } catch (\Throwable $e) {
            // Return table may not exist on older installations
        }

        // 5. Compute party totals, FIFO open/unpaid/partial/overdue counts as of reference date, and filter to > 0
        $refDate = $toDate !== '' ? $toDate : date('Y-m-d');
        $rows = [];
        $summary = self::emptyPartySummary();

        foreach ($partyMap as $p) {
            $openingOut = round(
                ($ownUserId > 0 ? 0.0 : $p['master_opening'])
                + $p['prior_bills_net']
                - $p['prior_vouchers']
                - $p['prior_returns'],
                2
            );
            $periodPaid = round($p['period_initial_paid'] + $p['period_voucher_paid'], 2);
            $closingOut = round(
                $openingOut + $p['period_billed'] - $periodPaid - $p['period_returns'],
                2
            );

            // Show ONLY parties with outstanding balance > 0
            if ($closingOut <= 0.005) {
                continue;
            }

            // FIFO simulation as of to_date to classify open / unpaid / partial / overdue vouchers accurately
            $creditPool = round($p['_vouchers_total_to_date'] + $p['_returns_total_to_date'], 2);
            $masterOpen = $ownUserId > 0 ? 0.0 : $p['master_opening'];
            if ($masterOpen < 0) {
                // Advance opening balance acts as available credit
                $creditPool = round($creditPool + abs($masterOpen), 2);
            } elseif ($masterOpen > 0) {
                // Positive opening balance is settled first in FIFO order
                $usedOnOpen = min($creditPool, $masterOpen);
                $creditPool = max(0.0, round($creditPool - $usedOnOpen, 2));
            }

            $openVouchers = 0;
            $unpaidCount = 0;
            $partialCount = 0;
            $overdueCount = 0;
            $overdueAmount = 0.0;

            foreach ($p['_bills'] as $b) {
                $need = max(0.0, round($b['grand_total'] - $b['init_paid'], 2));
                $alloc = min($creditPool, $need);
                $creditPool = max(0.0, round($creditPool - $alloc, 2));
                $paid = round($b['init_paid'] + $alloc, 2);
                $bal = max(0.0, round($b['grand_total'] - $paid, 2));

                if ($bal > 0.005) {
                    $openVouchers++;
                    if ($paid > 0.005) {
                        $partialCount++;
                    } else {
                        $unpaidCount++;
                    }
                    if (!empty($b['due_date']) && $b['due_date'] < $refDate) {
                        $overdueCount++;
                        $overdueAmount = round($overdueAmount + $bal, 2);
                    }
                }
            }

            $row = [
                'party_id' => $p['party_id'],
                'party_name' => $p['party_name'],
                'party_mobile' => $p['party_mobile'],
                'party_gstin' => $p['party_gstin'],
                'opening_outstanding' => $openingOut,
                'period_billed' => $p['period_billed'],
                'period_paid' => $periodPaid,
                'period_returns' => $p['period_returns'],
                'total_outstanding' => $closingOut,
                'voucher_count' => $p['voucher_count'],
                'open_voucher_count' => $openVouchers,
                'unpaid_count' => $unpaidCount,
                'partial_count' => $partialCount,
                'overdue_count' => $overdueCount,
                'overdue_amount' => $overdueAmount,
            ];
            $rows[] = $row;

            $summary['total_parties']++;
            $summary['total_vouchers'] += $p['voucher_count'];
            $summary['open_vouchers'] += $openVouchers;
            $summary['total_opening'] = round($summary['total_opening'] + $openingOut, 2);
            $summary['total_billed'] = round($summary['total_billed'] + $p['period_billed'], 2);
            $summary['total_paid'] = round($summary['total_paid'] + $periodPaid, 2);
            $summary['total_returns'] = round($summary['total_returns'] + $p['period_returns'], 2);
            $summary['total_outstanding'] = round($summary['total_outstanding'] + $closingOut, 2);
            $summary['unpaid_count'] += $unpaidCount;
            $summary['partial_count'] += $partialCount;
            $summary['overdue_count'] += $overdueCount;
            $summary['overdue_amount'] = round($summary['overdue_amount'] + $overdueAmount, 2);
        }

        // 6. Sort rows
        $sortCol = (string)($filters['sort'] ?? 'total_outstanding');
        $sortDir = strtolower((string)($filters['direction'] ?? 'desc')) === 'asc' ? 1 : -1;

        usort($rows, static function (array $a, array $b) use ($sortCol, $sortDir): int {
            if ($sortCol === 'party_name') {
                return strcasecmp($a['party_name'], $b['party_name']) * $sortDir;
            }
            $cmp = ($a['total_outstanding'] <=> $b['total_outstanding']) * $sortDir;
            return $cmp !== 0 ? $cmp : strcasecmp($a['party_name'], $b['party_name']);
        });

        return [
            'rows' => $rows,
            'summary' => $summary,
        ];
    }

    /**
     * Complete Party-wise Outstanding Transaction Detail (Drill-Down View).
     *
     * Returns:
     *  - party metadata
     *  - opening_outstanding, period_billed, period_paid, period_returns, closing_outstanding
     *  - vouchers[] (Purchase/Sales vouchers with Voucher Amount, Paid Amount, Outstanding Balance, Payment Status)
     *  - payments[] (Payment/Receipt vouchers with date, number, mode, reference, amount)
     *  - returns[] (Purchase/Sales returns if any)
     *  - statement[] (Chronological ledger-reconciled running balance table)
     */
    public static function getPartyOutstandingDetail(int $companyId, string $mode, int $partyId, array $filters = []): ?array
    {
        if ($companyId <= 0 || $partyId <= 0) {
            return null;
        }
        $isReceivable = ($mode === 'receivable');
        self::syncCompanyIfNeeded($companyId);
        $db = Database::getInstance();
        self::linkOrphanPartyVouchers($companyId, $isReceivable ? 'receivable' : 'payable', $db);

        $fromDate = !empty($filters['from_date']) ? (string)$filters['from_date'] : '';
        $toDate = !empty($filters['to_date']) ? (string)$filters['to_date'] : '';
        $ownUserId = (int)($filters['own_user_id'] ?? 0);

        $partyTable = $isReceivable ? 'customers' : 'vendors';
        $billTable = $isReceivable ? 'sales' : 'purchases';
        $billNumCol = $isReceivable ? 'invoice_number' : 'purchase_number';
        $billDateCol = $isReceivable ? 'invoice_date' : 'purchase_date';
        $billRefCol = $isReceivable ? 'reference_no' : 'supplier_invoice_number';
        $partyFk = $isReceivable ? 'customer_id' : 'vendor_id';
        $voucherTable = $isReceivable ? 'receipts' : 'payments';
        $voucherNumCol = $isReceivable ? 'receipt_number' : 'payment_number';
        $voucherDateCol = $isReceivable ? 'receipt_date' : 'payment_date';
        $returnTable = $isReceivable ? 'sales_returns' : 'purchase_returns';
        $positiveBalType = $isReceivable ? 'DR' : 'CR';

        $party = $db->fetchOne(
            "SELECT * FROM `{$partyTable}` WHERE `id` = :pid AND `company_id` = :cid AND `is_deleted` = 0 LIMIT 1",
            ['pid' => $partyId, 'cid' => $companyId]
        );
        if (!$party) {
            return null;
        }

        $preOrderAdvAccId = 0;
        if ($isReceivable) {
            $preOrderAdvAccId = (int)$db->fetchValue(
                "SELECT `id` FROM `accounts` WHERE `company_id` = :cid AND `account_name` = 'Customer Advances (Pre-Order)' AND `is_deleted` = 0 LIMIT 1",
                ['cid' => $companyId]
            );
        }

        $masterOpening = ((string)($party['balance_type'] ?? $positiveBalType) === $positiveBalType)
            ? round((float)$party['opening_balance'], 2)
            : -round((float)$party['opening_balance'], 2);

        // 1. All active bills up to to_date
        $bParams = ['cid' => $companyId, 'pid' => $partyId];
        $bWhere = "`company_id` = :cid AND `{$partyFk}` = :pid AND `status` = 'active'";
        if ($toDate !== '') {
            $bWhere .= " AND `{$billDateCol}` <= :to_date";
            $bParams['to_date'] = $toDate;
        }
        if ($ownUserId > 0) {
            $bWhere .= " AND `created_by` = :own_uid";
            $bParams['own_uid'] = $ownUserId;
        }
        $allBills = $db->fetchAll(
            "SELECT `id`, `{$billNumCol}` AS voucher_number, `{$billDateCol}` AS voucher_date, `due_date`,
                    `{$billRefCol}` AS reference_no, `payment_mode`, `grand_total`,
                    COALESCE(`initial_paid_amount`, `paid_amount`) AS init_paid, `notes`
             FROM `{$billTable}`
             WHERE {$bWhere}
             ORDER BY `{$billDateCol}` ASC, `id` ASC",
            $bParams
        );

        // 2. All active payments/receipts up to to_date
        $vParams = ['cid' => $companyId, 'pid' => $partyId];
        $vWhere = "`company_id` = :cid AND `{$partyFk}` = :pid AND `status` = 'active' AND `amount` > 0";
        if ($toDate !== '') {
            $vWhere .= " AND `{$voucherDateCol}` <= :to_date";
            $vParams['to_date'] = $toDate;
        }
        if ($preOrderAdvAccId > 0) {
            $vWhere .= " AND COALESCE(`account_id`, 0) != :po_adv_acc";
            $vParams['po_adv_acc'] = $preOrderAdvAccId;
        }
        if ($ownUserId > 0) {
            $vWhere .= " AND `created_by` = :own_uid";
            $vParams['own_uid'] = $ownUserId;
        }
        $allVouchers = $db->fetchAll(
            "SELECT `id`, `{$voucherNumCol}` AS voucher_number, `{$voucherDateCol}` AS voucher_date,
                    `payment_mode`, COALESCE(NULLIF(`utr_no`, ''), NULLIF(`cheque_no`, ''), '') AS reference_number, `amount`, `notes`
             FROM `{$voucherTable}`
             WHERE {$vWhere}
             ORDER BY `{$voucherDateCol}` ASC, `id` ASC",
            $vParams
        );

        // 3. All active returns up to to_date
        $allReturns = [];
        try {
            $rParams = ['cid' => $companyId, 'pid' => $partyId];
            $rWhere = "`company_id` = :cid AND `{$partyFk}` = :pid AND `status` = 'active' AND `grand_total` > 0";
            if ($toDate !== '') {
                $rWhere .= " AND `return_date` <= :to_date";
                $rParams['to_date'] = $toDate;
            }
            if ($ownUserId > 0) {
                $rWhere .= " AND `created_by` = :own_uid";
                $rParams['own_uid'] = $ownUserId;
            }
            $allReturns = $db->fetchAll(
                "SELECT `id`, `return_number` AS voucher_number, `return_date` AS voucher_date,
                        `grand_total` AS amount, `reason`
                 FROM `{$returnTable}`
                 WHERE {$rWhere}
                 ORDER BY `return_date` ASC, `id` ASC",
                $rParams
            );
        } catch (\Throwable $e) {
            $allReturns = [];
        }

        // 4. Compute Opening Outstanding (before from_date) & FIFO allocation as of to_date
        $priorBillsNet = 0.0;
        $priorVouchers = 0.0;
        $priorReturns = 0.0;

        $totalVouchersToDate = 0.0;
        foreach ($allVouchers as $v) {
            $amt = round((float)$v['amount'], 2);
            $totalVouchersToDate = round($totalVouchersToDate + $amt, 2);
            if ($fromDate !== '' && $v['voucher_date'] < $fromDate) {
                $priorVouchers = round($priorVouchers + $amt, 2);
            }
        }

        $totalReturnsToDate = 0.0;
        foreach ($allReturns as $r) {
            $amt = round((float)$r['amount'], 2);
            $totalReturnsToDate = round($totalReturnsToDate + $amt, 2);
            if ($fromDate !== '' && $r['voucher_date'] < $fromDate) {
                $priorReturns = round($priorReturns + $amt, 2);
            }
        }

        // FIFO credit pool applied to master opening first, then bills chronologically up to to_date
        $creditPool = round($totalVouchersToDate + $totalReturnsToDate, 2);
        $masterOpen = $ownUserId > 0 ? 0.0 : $masterOpening;
        $masterOpenRemaining = $masterOpen;
        if ($masterOpen < 0) {
            $creditPool = round($creditPool + abs($masterOpen), 2);
            $masterOpenRemaining = 0.0;
        } elseif ($masterOpen > 0) {
            $usedOnOpen = min($creditPool, $masterOpen);
            $creditPool = max(0.0, round($creditPool - $usedOnOpen, 2));
            $masterOpenRemaining = max(0.0, round($masterOpen - $usedOnOpen, 2));
        }

        $refDate = $toDate !== '' ? $toDate : date('Y-m-d');
        $periodBills = [];
        $periodBilledTotal = 0.0;
        $periodInitialPaidTotal = 0.0;
        $periodVoucherPaidSum = 0.0;
        $periodBillOutstandingSum = 0.0;

        foreach ($allBills as $b) {
            $grand = round((float)$b['grand_total'], 2);
            $initPaid = max(0.0, min($grand, round((float)$b['init_paid'], 2)));
            $need = max(0.0, round($grand - $initPaid, 2));
            $alloc = min($creditPool, $need);
            $creditPool = max(0.0, round($creditPool - $alloc, 2));
            $paid = round($initPaid + $alloc, 2);
            $bal = max(0.0, round($grand - $paid, 2));
            $pStatus = ($bal <= 0.005) ? 'paid' : (($paid > 0.005) ? 'partial' : 'unpaid');
            $overdueDays = (!empty($b['due_date']) && $bal > 0.005 && $b['due_date'] < $refDate)
                ? max(0, (int)((strtotime($refDate) - strtotime((string)$b['due_date'])) / 86400))
                : 0;

            if ($fromDate !== '' && $b['voucher_date'] < $fromDate) {
                $priorBillsNet = round($priorBillsNet + ($grand - $initPaid), 2);
                continue;
            }

            $periodBilledTotal = round($periodBilledTotal + $grand, 2);
            $periodInitialPaidTotal = round($periodInitialPaidTotal + $initPaid, 2);
            $periodBillOutstandingSum = round($periodBillOutstandingSum + $bal, 2);

            $periodBills[] = [
                'id' => (int)$b['id'],
                'voucher_number' => (string)$b['voucher_number'],
                'voucher_date' => (string)$b['voucher_date'],
                'due_date' => $b['due_date'] ?? null,
                'reference_no' => (string)($b['reference_no'] ?? ''),
                'payment_mode' => (string)($b['payment_mode'] ?? ''),
                'voucher_amount' => $grand,
                'initial_paid_amount' => $initPaid,
                'allocated_amount' => $alloc,
                'paid_amount' => $paid,
                'outstanding_amount' => $bal,
                'payment_status' => $pStatus,
                'overdue_days' => $overdueDays,
            ];
        }

        $periodPayments = [];
        foreach ($allVouchers as $v) {
            if ($fromDate !== '' && $v['voucher_date'] < $fromDate) {
                continue;
            }
            $amt = round((float)$v['amount'], 2);
            $periodVoucherPaidSum = round($periodVoucherPaidSum + $amt, 2);
            $periodPayments[] = [
                'id' => (int)$v['id'],
                'voucher_number' => (string)$v['voucher_number'],
                'voucher_date' => (string)$v['voucher_date'],
                'payment_mode' => (string)($v['payment_mode'] ?? ''),
                'reference_number' => (string)($v['reference_number'] ?? ''),
                'amount' => $amt,
                'notes' => (string)($v['notes'] ?? ''),
            ];
        }

        $periodReturns = [];
        $periodReturnsTotal = 0.0;
        foreach ($allReturns as $r) {
            if ($fromDate !== '' && $r['voucher_date'] < $fromDate) {
                continue;
            }
            $amt = round((float)$r['amount'], 2);
            $periodReturnsTotal = round($periodReturnsTotal + $amt, 2);
            $periodReturns[] = [
                'id' => (int)$r['id'],
                'voucher_number' => (string)$r['voucher_number'],
                'voucher_date' => (string)$r['voucher_date'],
                'amount' => $amt,
                'reason' => (string)($r['reason'] ?? ''),
            ];
        }

        $openingOutstanding = round($masterOpen + $priorBillsNet - $priorVouchers - $priorReturns, 2);
        $periodPaidTotal = round($periodInitialPaidTotal + $periodVoucherPaidSum, 2);
        $closingOutstanding = round($openingOutstanding + $periodBilledTotal - $periodPaidTotal - $periodReturnsTotal, 2);

        // 5. Build chronological statement (reconciles directly with Supplier/Customer Ledger)
        $events = [];
        foreach ($periodBills as $b) {
            $events[] = [
                'sort_date' => $b['voucher_date'],
                'sort_order' => 1,
                'sort_id' => $b['id'],
                'type' => $isReceivable ? 'sale' : 'purchase',
                'type_label' => $isReceivable ? 'Sales Invoice' : 'Purchase Bill',
                'voucher_id' => $b['id'],
                'voucher_number' => $b['voucher_number'],
                'voucher_date' => $b['voucher_date'],
                'reference' => $b['reference_no'],
                'billed_amount' => $b['voucher_amount'],
                'paid_amount' => $b['initial_paid_amount'],
                'payment_status' => $b['payment_status'],
            ];
        }
        foreach ($periodPayments as $pmt) {
            $events[] = [
                'sort_date' => $pmt['voucher_date'],
                'sort_order' => 2,
                'sort_id' => $pmt['id'],
                'type' => $isReceivable ? 'receipt' : 'payment',
                'type_label' => $isReceivable ? 'Receipt Voucher' : 'Payment Voucher',
                'voucher_id' => $pmt['id'],
                'voucher_number' => $pmt['voucher_number'],
                'voucher_date' => $pmt['voucher_date'],
                'reference' => trim(strtoupper($pmt['payment_mode']) . ($pmt['reference_number'] !== '' ? ' · ' . $pmt['reference_number'] : '')),
                'billed_amount' => 0.0,
                'paid_amount' => $pmt['amount'],
                'payment_status' => 'settled',
            ];
        }
        foreach ($periodReturns as $ret) {
            $events[] = [
                'sort_date' => $ret['voucher_date'],
                'sort_order' => 3,
                'sort_id' => $ret['id'],
                'type' => $isReceivable ? 'sales_return' : 'purchase_return',
                'type_label' => $isReceivable ? 'Sales Return (Credit Note)' : 'Purchase Return (Debit Note)',
                'voucher_id' => $ret['id'],
                'voucher_number' => $ret['voucher_number'],
                'voucher_date' => $ret['voucher_date'],
                'reference' => $ret['reason'],
                'billed_amount' => 0.0,
                'paid_amount' => $ret['amount'],
                'payment_status' => 'adjusted',
            ];
        }

        usort($events, static function (array $a, array $b): int {
            $c = strcmp($a['sort_date'], $b['sort_date']);
            if ($c !== 0) return $c;
            $c = $a['sort_order'] <=> $b['sort_order'];
            return $c !== 0 ? $c : ($a['sort_id'] <=> $b['sort_id']);
        });

        $running = $openingOutstanding;
        $statement = [];
        foreach ($events as $ev) {
            $running = round($running + $ev['billed_amount'] - $ev['paid_amount'], 2);
            $ev['running_balance'] = $running;
            $statement[] = $ev;
        }

        return [
            'party' => $party,
            'mode' => $isReceivable ? 'receivable' : 'payable',
            'summary' => [
                'master_opening' => $masterOpen,
                'opening_outstanding' => $openingOutstanding,
                'period_billed' => $periodBilledTotal,
                'period_initial_paid' => $periodInitialPaidTotal,
                'period_voucher_paid' => $periodVoucherPaidSum,
                'period_paid' => $periodPaidTotal,
                'period_returns' => $periodReturnsTotal,
                'closing_outstanding' => $closingOutstanding,
                'voucher_count' => count($periodBills),
                'payment_count' => count($periodPayments),
                'return_count' => count($periodReturns),
                'unallocated_advance' => $creditPool,
                'opening_remaining' => $masterOpenRemaining,
                'bill_outstanding_sum' => $periodBillOutstandingSum,
            ],
            'vouchers' => $periodBills,
            'payments' => $periodPayments,
            'returns' => $periodReturns,
            'statement' => $statement,
        ];
    }

    private static function emptyPartySummary(): array
    {
        return [
            'total_parties' => 0,
            'total_vouchers' => 0,
            'open_vouchers' => 0,
            'total_opening' => 0.0,
            'total_billed' => 0.0,
            'total_paid' => 0.0,
            'total_returns' => 0.0,
            'total_outstanding' => 0.0,
            'unpaid_count' => 0,
            'partial_count' => 0,
            'overdue_count' => 0,
            'overdue_amount' => 0.0,
        ];
    }

    /**
     * Authoritative company-wide Outstanding Amount Payable (FY-aware when `$fyId` is provided).
     */
    public static function getCompanyPayableTotal(int $companyId, ?int $fyId = null): float
    {
        $filters = ['ignore_rbac' => true];
        if ($fyId && $fyId > 0) {
            $fy = FinancialYearService::getById($companyId, $fyId);
            if ($fy) {
                $filters['from_date'] = $fy['start_date'];
                $filters['to_date'] = $fy['end_date'];
            }
        }
        $res = self::getPartyOutstandingSummary($companyId, 'payable', $filters);
        return round((float)($res['summary']['total_outstanding'] ?? 0.0), 2);
    }

    /**
     * Authoritative company-wide Outstanding Amount Receivable (FY-aware when `$fyId` is provided).
     */
    public static function getCompanyReceivableTotal(int $companyId, ?int $fyId = null): float
    {
        $filters = ['ignore_rbac' => true];
        if ($fyId && $fyId > 0) {
            $fy = FinancialYearService::getById($companyId, $fyId);
            if ($fy) {
                $filters['from_date'] = $fy['start_date'];
                $filters['to_date'] = $fy['end_date'];
            }
        }
        $res = self::getPartyOutstandingSummary($companyId, 'receivable', $filters);
        return round((float)($res['summary']['total_outstanding'] ?? 0.0), 2);
    }
}
