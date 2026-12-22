<?php
namespace App\Models;

use App\Core\Model;

class Receipt extends Model
{
    protected string $table = 'receipts';
    protected bool $tenantScoped = true;
    private static bool $schemaChecked = false;

    /**
     * Ensure receipts table supports all ledger account heads (nullable customer_id + account_id column)
     */
    public function ensureSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;

        try {
            $accCol = $this->db->fetchOne("SHOW COLUMNS FROM `receipts` LIKE 'account_id'");
            if (!$accCol) {
                $this->db->execute("ALTER TABLE `receipts` ADD COLUMN `account_id` INT UNSIGNED NULL DEFAULT NULL AFTER `customer_id`");
                try {
                    $this->db->execute("ALTER TABLE `receipts` ADD INDEX `idx_rec_acc` (`account_id`)");
                } catch (\Throwable $e) {
                    // Index may already exist
                }
            }

            $custCol = $this->db->fetchOne("SHOW COLUMNS FROM `receipts` LIKE 'customer_id'");
            if ($custCol && strtoupper((string)($custCol['Null'] ?? 'NO')) === 'NO') {
                $this->db->execute("ALTER TABLE `receipts` MODIFY COLUMN `customer_id` INT UNSIGNED NULL DEFAULT NULL");
            }
        } catch (\Throwable $e) {
            error_log('Receipt::ensureSchema warning: ' . $e->getMessage());
        }
    }

    public function getReceiptList(array $filters = []): array
    {
        $this->ensureSchema();
        $companyId = $this->getCompanyId();
        $fyId = isset($filters['financial_year_id']) ? (int)$filters['financial_year_id'] : (int)(\App\Core\Session::getFinancialYearId() ?? 0);
        $sql = "SELECT r.*,
                       c.name as customer_name,
                       src.account_name as source_account_name,
                       COALESCE(c.name, src.account_name, 'Account') as party_name,
                       a.account_name as deposit_account_name
                FROM `receipts` r
                LEFT JOIN `customers` c ON r.customer_id = c.id
                LEFT JOIN `accounts` src ON r.account_id = src.id
                JOIN `accounts` a ON r.deposit_account_id = a.id
                WHERE r.company_id = :comp_id";
        
        $params = ['comp_id' => $companyId];

        if ($fyId > 0 && empty($filters['all_financial_years'])) {
            $sql .= " AND r.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($filters['start_date'])) {
            $sql .= " AND r.receipt_date >= :start_date";
            $params['start_date'] = $filters['start_date'];
        }

        if (!empty($filters['end_date'])) {
            $sql .= " AND r.receipt_date <= :end_date";
            $params['end_date'] = $filters['end_date'];
        }

        if (!empty($filters['customer_id'])) {
            $sql .= " AND r.customer_id = :cust_id";
            $params['cust_id'] = $filters['customer_id'];
        }

        if (!empty($filters['account_id'])) {
            $sql .= " AND r.account_id = :acc_id";
            $params['acc_id'] = $filters['account_id'];
        }

        $sql .= " ORDER BY r.receipt_date DESC, r.id DESC";
        return $this->db->fetchAll($sql, $params);
    }

    public function getReceiptWithDetails(int $id): ?array
    {
        $this->ensureSchema();
        $companyId = $this->getCompanyId();
        $sql = "SELECT r.*,
                       c.name as customer_name,
                       c.mobile as customer_mobile,
                       c.gstin as customer_gstin,
                       src.account_name as source_account_name,
                       ag.name as source_group_name,
                       ag.category as source_category,
                       COALESCE(c.name, src.account_name, 'Account') as party_name,
                       dep.account_name as deposit_account_name,
                       dep.is_cash as deposit_is_cash,
                       dep.is_bank as deposit_is_bank,
                       u.full_name as created_by_name
                FROM `receipts` r
                LEFT JOIN `customers` c ON r.customer_id = c.id
                LEFT JOIN `accounts` src ON r.account_id = src.id
                LEFT JOIN `account_groups` ag ON src.group_id = ag.id
                JOIN `accounts` dep ON r.deposit_account_id = dep.id
                LEFT JOIN `users` u ON r.created_by = u.id
                WHERE r.id = :id AND r.company_id = :comp_id
                LIMIT 1";

        $receipt = $this->db->fetchOne($sql, ['id' => $id, 'comp_id' => $companyId]);
        if (!$receipt) {
            return null;
        }

        // Resolve legacy customer receipt account_id if r.account_id was NULL
        $resolvedAccountId = (int)($receipt['account_id'] ?? 0);
        if ($resolvedAccountId <= 0 && !empty($receipt['customer_name'])) {
            $accRow = $this->db->fetchOne(
                "SELECT a.id, a.account_name, ag.name as group_name, ag.category
                 FROM `accounts` a
                 JOIN `account_groups` ag ON a.group_id = ag.id
                 WHERE a.company_id = :comp_id AND a.account_name = :name AND a.is_deleted = 0
                 LIMIT 1",
                ['comp_id' => $companyId, 'name' => 'Customer - ' . $receipt['customer_name']]
            );
            if ($accRow) {
                $resolvedAccountId = (int)$accRow['id'];
                $receipt['source_account_name'] = $accRow['account_name'];
                $receipt['source_group_name'] = $accRow['group_name'];
                $receipt['source_category'] = $accRow['category'];
            }
        }
        $receipt['resolved_account_id'] = $resolvedAccountId;

        // Fetch double-entry ledger entries posted for this receipt
        $receipt['ledger_entries'] = $this->db->fetchAll(
            "SELECT le.*, a.account_name
             FROM `ledger_entries` le
             JOIN `accounts` a ON le.account_id = a.id
             WHERE le.company_id = :comp_id AND le.voucher_type = 'receipt' AND le.voucher_id = :vid AND le.is_cancelled = 0
             ORDER BY le.debit DESC, le.id ASC",
            ['comp_id' => $companyId, 'vid' => $id]
        );

        return $receipt;
    }
}
