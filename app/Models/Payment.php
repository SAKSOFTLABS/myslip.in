<?php
namespace App\Models;

use App\Core\Model;

class Payment extends Model
{
    protected string $table = 'payments';
    protected bool $tenantScoped = true;

    public function getPaymentList(array $filters = []): array
    {
        $companyId = $this->getCompanyId();
        $fyId = isset($filters['financial_year_id']) ? (int)$filters['financial_year_id'] : (int)(\App\Core\Session::getFinancialYearId() ?? 0);
        $sql = "SELECT p.*, v.name as vendor_name, exp.account_name as expense_account_name, from_acc.account_name as paid_from_name
                FROM `payments` p
                LEFT JOIN `vendors` v ON p.vendor_id = v.id
                LEFT JOIN `accounts` exp ON p.expense_account_id = exp.id
                JOIN `accounts` from_acc ON p.paid_from_account_id = from_acc.id
                WHERE p.company_id = :comp_id";
        
        $params = ['comp_id' => $companyId];

        if ($fyId > 0 && empty($filters['all_financial_years'])) {
            $sql .= " AND p.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($filters['start_date'])) {
            $sql .= " AND p.payment_date >= :start_date";
            $params['start_date'] = $filters['start_date'];
        }

        if (!empty($filters['end_date'])) {
            $sql .= " AND p.payment_date <= :end_date";
            $params['end_date'] = $filters['end_date'];
        }

        $sql .= " ORDER BY p.payment_date DESC, p.id DESC";
        return $this->db->fetchAll($sql, $params);
    }

    public function getPaymentWithDetails(int $id): ?array
    {
        $companyId = $this->getCompanyId();
        $sql = "SELECT p.*,
                       v.name as vendor_name,
                       v.mobile as vendor_mobile,
                       v.gstin as vendor_gstin,
                       tgt.account_name as target_account_name,
                       ag.name as target_group_name,
                       ag.category as target_category,
                       COALESCE(v.name, tgt.account_name, 'Account') as party_name,
                       from_acc.account_name as paid_from_name,
                       from_acc.is_cash as paid_from_is_cash,
                       from_acc.is_bank as paid_from_is_bank,
                       u.full_name as created_by_name
                FROM `payments` p
                LEFT JOIN `vendors` v ON p.vendor_id = v.id
                LEFT JOIN `accounts` tgt ON p.expense_account_id = tgt.id
                LEFT JOIN `account_groups` ag ON tgt.group_id = ag.id
                JOIN `accounts` from_acc ON p.paid_from_account_id = from_acc.id
                LEFT JOIN `users` u ON p.created_by = u.id
                WHERE p.id = :id AND p.company_id = :comp_id
                LIMIT 1";

        $payment = $this->db->fetchOne($sql, ['id' => $id, 'comp_id' => $companyId]);
        if (!$payment) {
            return null;
        }

        // Resolve legacy vendor payment account_id if p.expense_account_id was NULL
        $resolvedAccountId = (int)($payment['expense_account_id'] ?? 0);
        if ($resolvedAccountId <= 0 && !empty($payment['vendor_name'])) {
            $accRow = $this->db->fetchOne(
                "SELECT a.id, a.account_name, ag.name as group_name, ag.category
                 FROM `accounts` a
                 JOIN `account_groups` ag ON a.group_id = ag.id
                 WHERE a.company_id = :comp_id AND a.account_name = :name AND a.is_deleted = 0
                 LIMIT 1",
                ['comp_id' => $companyId, 'name' => 'Vendor - ' . $payment['vendor_name']]
            );
            if ($accRow) {
                $resolvedAccountId = (int)$accRow['id'];
                $payment['target_account_name'] = $accRow['account_name'];
                $payment['target_group_name'] = $accRow['group_name'];
                $payment['target_category'] = $accRow['category'];
            }
        }
        $payment['resolved_account_id'] = $resolvedAccountId;

        // Fetch double-entry ledger entries posted for this payment
        $payment['ledger_entries'] = $this->db->fetchAll(
            "SELECT le.*, a.account_name
             FROM `ledger_entries` le
             JOIN `accounts` a ON le.account_id = a.id
             WHERE le.company_id = :comp_id AND le.voucher_type = 'payment' AND le.voucher_id = :vid AND le.is_cancelled = 0
             ORDER BY le.debit DESC, le.id ASC",
            ['comp_id' => $companyId, 'vid' => $id]
        );

        return $payment;
    }
}
