<?php
namespace App\Models;

use App\Core\Model;

class OpeningStockEntry extends Model
{
    protected string $table = 'opening_stock_entries';
    protected bool $tenantScoped = true;

    /**
     * Get list of opening stock entries with filters and search
     */
    public function getEntryList(array $filters = []): array
    {
        $companyId = $this->getCompanyId();
        $fyId = isset($filters['financial_year_id']) ? (int)$filters['financial_year_id'] : (int)(\App\Core\Session::getFinancialYearId() ?? 0);
        $sql = "SELECT ose.*, u.full_name as user_name 
                FROM `opening_stock_entries` ose 
                LEFT JOIN `users` u ON ose.created_by = u.id 
                WHERE ose.company_id = :comp_id";
        
        $params = ['comp_id' => $companyId];

        if ($fyId > 0 && empty($filters['all_financial_years'])) {
            $sql .= " AND ose.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($filters['start_date'])) {
            $sql .= " AND ose.entry_date >= :start_date";
            $params['start_date'] = $filters['start_date'];
        }

        if (!empty($filters['end_date'])) {
            $sql .= " AND ose.entry_date <= :end_date";
            $params['end_date'] = $filters['end_date'];
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (ose.entry_number LIKE :search OR ose.notes LIKE :search)";
            $params['search'] = "%{$filters['search']}%";
        }

        $sql .= " ORDER BY ose.entry_date DESC, ose.id DESC";

        if (!empty($filters['limit'])) {
            $sql .= " LIMIT " . (int)$filters['limit'];
        }

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Get aggregate statistics (count, total qty, total value)
     */
    public function getSummaryStats(array $filters = []): array
    {
        $companyId = $this->getCompanyId();
        $fyId = isset($filters['financial_year_id']) ? (int)$filters['financial_year_id'] : (int)(\App\Core\Session::getFinancialYearId() ?? 0);
        $sql = "SELECT COUNT(*) as total_entries, 
                       COALESCE(SUM(total_qty), 0) as total_qty_sum, 
                       COALESCE(SUM(total_value), 0) as total_value_sum 
                FROM `opening_stock_entries` ose 
                WHERE ose.company_id = :comp_id";
        
        $params = ['comp_id' => $companyId];

        if ($fyId > 0 && empty($filters['all_financial_years'])) {
            $sql .= " AND ose.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($filters['start_date'])) {
            $sql .= " AND ose.entry_date >= :start_date";
            $params['start_date'] = $filters['start_date'];
        }

        if (!empty($filters['end_date'])) {
            $sql .= " AND ose.entry_date <= :end_date";
            $params['end_date'] = $filters['end_date'];
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (ose.entry_number LIKE :search OR ose.notes LIKE :search)";
            $params['search'] = "%{$filters['search']}%";
        }

        $result = $this->db->fetchOne($sql, $params);
        return $result ?: ['total_entries' => 0, 'total_qty_sum' => 0, 'total_value_sum' => 0];
    }

    /**
     * Get single entry with line items and item details
     */
    public function getEntryWithItems(int $id): ?array
    {
        $companyId = $this->getCompanyId();
        $entry = $this->find($id);
        if (!$entry || (int)$entry['company_id'] !== $companyId) {
            return null;
        }

        $items = $this->db->fetchAll(
            "SELECT osei.*, 
                    i.name as item_name, 
                    i.code as item_code, 
                    i.barcode as item_barcode,
                    i.purchase_rate as item_purchase_rate,
                    i.selling_rate as item_selling_rate,
                    u.short_name as unit_name,
                    u.name as unit_full_name
             FROM `opening_stock_entry_items` osei 
             LEFT JOIN `items` i ON osei.item_id = i.id 
             LEFT JOIN `units` u ON i.unit_id = u.id
             WHERE osei.opening_stock_entry_id = :entry_id AND osei.company_id = :comp_id
             ORDER BY osei.id ASC",
            ['entry_id' => $id, 'comp_id' => $companyId]
        );

        $entry['items'] = $items;
        return $entry;
    }
}
