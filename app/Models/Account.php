<?php
namespace App\Models;

use App\Core\Model;

class Account extends Model
{
    protected string $table = 'accounts';
    protected bool $tenantScoped = true;
    protected bool $useSoftDelete = true;

    public function getAccountsWithBalances(
        ?int $financialYearId = null,
        ?string $search = null,
        ?string $category = null,
        ?int $groupId = null,
        ?string $accountType = null,
        ?string $balanceFilter = null
    ): array {
        $companyId = $this->getCompanyId();
        $sql = "SELECT a.*, ag.name as group_name, ag.category,
                       COALESCE((SELECT SUM(debit) FROM `ledger_entries` le WHERE le.account_id = a.id AND le.company_id = :comp_id_d AND le.is_cancelled = 0), 0) as total_debit,
                       COALESCE((SELECT SUM(credit) FROM `ledger_entries` le WHERE le.account_id = a.id AND le.company_id = :comp_id_c AND le.is_cancelled = 0), 0) as total_credit
                FROM `accounts` a
                JOIN `account_groups` ag ON a.group_id = ag.id
                WHERE a.company_id = :comp_id AND a.is_deleted = 0";

        $params = [
            'comp_id_d' => $companyId,
            'comp_id_c' => $companyId,
            'comp_id' => $companyId,
        ];

        $search = $search !== null ? trim($search) : null;
        if ($search !== null && $search !== '') {
            $like = "%{$search}%";
            $sql .= " AND (a.account_name LIKE :s1 OR ag.name LIKE :s2 OR a.bank_account_no LIKE :s3 OR a.bank_ifsc LIKE :s4)";
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
            $params['s4'] = $like;
        }

        $category = $category !== null ? strtolower(trim($category)) : null;
        if ($category !== null && in_array($category, ['assets', 'liabilities', 'capital', 'income', 'expenses'], true)) {
            $sql .= " AND ag.category = :category";
            $params['category'] = $category;
        }

        if ($groupId && $groupId > 0) {
            $sql .= " AND a.group_id = :group_id";
            $params['group_id'] = $groupId;
        }

        if ($accountType === 'cash') {
            $sql .= " AND a.is_cash = 1";
        } elseif ($accountType === 'bank') {
            $sql .= " AND a.is_bank = 1";
        } elseif ($accountType === 'ledger') {
            $sql .= " AND a.is_cash = 0 AND a.is_bank = 0";
        } elseif ($accountType === 'system') {
            $sql .= " AND a.is_system = 1";
        } elseif ($accountType === 'custom') {
            $sql .= " AND a.is_system = 0";
        }

        $sql .= " ORDER BY ag.category ASC, a.account_name ASC";
        $rows = $this->db->fetchAll($sql, $params);

        if ($balanceFilter !== null && $balanceFilter !== '' && $balanceFilter !== 'all') {
            $rows = array_values(array_filter($rows, static function (array $a) use ($balanceFilter): bool {
                $debit = (float)$a['total_debit'] + (($a['balance_type'] === 'DR') ? (float)$a['opening_balance'] : 0);
                $credit = (float)$a['total_credit'] + (($a['balance_type'] === 'CR') ? (float)$a['opening_balance'] : 0);
                $net = round($debit - $credit, 2);
                return match ($balanceFilter) {
                    'nonzero' => abs($net) >= 0.005,
                    'dr' => $net > 0.005,
                    'cr' => $net < -0.005,
                    'zero' => abs($net) < 0.005,
                    default => true,
                };
            }));
        }

        return $rows;
    }

    public function getCashAndBankAccounts(): array
    {
        $companyId = $this->getCompanyId();
        $sql = "SELECT * FROM `accounts` 
                WHERE `company_id` = :comp_id AND (`is_cash` = 1 OR `is_bank` = 1) AND `status` = 'active' AND `is_deleted` = 0 
                ORDER BY `is_cash` DESC, `account_name` ASC";
        return $this->db->fetchAll($sql, ['comp_id' => $companyId]);
    }
}
