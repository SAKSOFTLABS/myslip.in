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
}
