<?php
namespace App\Models;

use App\Core\Model;

class FinancialYear extends Model
{
    protected string $table = 'financial_years';
    protected bool $tenantScoped = true;

    public function getCurrentFY(int $companyId): ?array
    {
        return $this->db->fetchOne(
            "SELECT * FROM `financial_years` WHERE `company_id` = :comp_id ORDER BY `is_current` DESC, `start_date` DESC LIMIT 1",
            ['comp_id' => $companyId]
        ) ?: null;
    }

    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM `financial_years` WHERE `company_id` = :comp_id ORDER BY `start_date` DESC, `id` DESC",
            ['comp_id' => $companyId]
        );
    }
}
