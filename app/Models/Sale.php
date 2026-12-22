<?php
namespace App\Models;

use App\Core\Model;

class Sale extends Model
{
    protected string $table = 'sales';
    protected bool $tenantScoped = true;

    public function getSalesList(array $filters = []): array
    {
        $companyId = $this->getCompanyId();
        $fyId = isset($filters['financial_year_id']) ? (int)$filters['financial_year_id'] : (int)(\App\Core\Session::getFinancialYearId() ?? 0);
        $sql = "SELECT s.*, c.mobile as customer_phone
                FROM `sales` s
                LEFT JOIN `customers` c ON s.customer_id = c.id
                WHERE s.company_id = :comp_id";
        
        $params = ['comp_id' => $companyId];

        if ($fyId > 0 && empty($filters['all_financial_years'])) {
            $sql .= " AND s.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($filters['start_date'])) {
            $sql .= " AND s.invoice_date >= :start_date";
            $params['start_date'] = $filters['start_date'];
        }

        if (!empty($filters['end_date'])) {
            $sql .= " AND s.invoice_date <= :end_date";
            $params['end_date'] = $filters['end_date'];
        }

        if (!empty($filters['customer_id'])) {
            $sql .= " AND s.customer_id = :cust_id";
            $params['cust_id'] = $filters['customer_id'];
        }

        if (!empty($filters['status'])) {
            $sql .= " AND s.status = :status";
            $params['status'] = $filters['status'];
        }

        if (!empty($filters['created_by'])) {
            $sql .= " AND s.created_by = :created_by";
            $params['created_by'] = (int)$filters['created_by'];
        }

        if (!empty($filters['allowed_customer_ids']) && is_array($filters['allowed_customer_ids'])) {
            $cPhs = [];
            foreach (array_values($filters['allowed_customer_ids']) as $i => $cid) {
                $k = "acust_{$i}";
                $cPhs[] = ":{$k}";
                $params[$k] = (int)$cid;
            }
            if (!empty($cPhs)) {
                $sql .= " AND s.customer_id IN (" . implode(',', $cPhs) . ")";
            }
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (s.invoice_number LIKE :search1 OR s.customer_name LIKE :search2 OR s.customer_mobile LIKE :search3)";
            $like = "%{$filters['search']}%";
            $params['search1'] = $like;
            $params['search2'] = $like;
            $params['search3'] = $like;
        }

        $allowedSorts = [
            'invoice_number' => 's.invoice_number',
            'invoice_date' => 's.invoice_date',
            'customer_name' => 's.customer_name',
            'payment_mode' => 's.payment_mode',
            'taxable_amount' => 's.taxable_amount',
            'total_tax_amount' => 's.total_tax_amount',
            'grand_total' => 's.grand_total',
            'status' => "CASE WHEN s.status = 'cancelled' THEN 'cancelled' ELSE s.payment_status END",
        ];

        $sortKey = (string)($filters['sort'] ?? 'invoice_date');
        $sortCol = $allowedSorts[$sortKey] ?? 's.invoice_date';
        $sortDir = strtolower((string)($filters['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $sql .= " ORDER BY {$sortCol} {$sortDir}, s.id {$sortDir}";

        if (!empty($filters['limit'])) {
            $sql .= " LIMIT " . (int)$filters['limit'];
        }

        return $this->db->fetchAll($sql, $params);
    }

    public function getSaleWithItems(int $id): ?array
    {
        $companyId = $this->getCompanyId();
        $sale = $this->find($id);
        if (!$sale) return null;

        $items = $this->db->fetchAll(
            "SELECT si.*, i.code as item_code 
             FROM `sales_items` si 
             LEFT JOIN `items` i ON si.item_id = i.id 
             WHERE si.sale_id = :sale_id AND si.company_id = :comp_id",
            ['sale_id' => $id, 'comp_id' => $companyId]
        );

        $sale['items'] = $items;
        return $sale;
    }

    public function getSaleWithItemsPublic(int $id): ?array
    {
        $sale = $this->db->fetchOne("SELECT * FROM `{$this->table}` WHERE `id` = :id AND `status` = 'active'", ['id' => $id]);
        if (!$sale) return null;

        $items = $this->db->fetchAll(
            "SELECT si.*, i.code as item_code 
             FROM `sales_items` si 
             LEFT JOIN `items` i ON si.item_id = i.id 
             WHERE si.sale_id = :sale_id AND si.company_id = :comp_id",
            ['sale_id' => $id, 'comp_id' => $sale['company_id']]
        );

        $sale['items'] = $items;
        return $sale;
    }
}
