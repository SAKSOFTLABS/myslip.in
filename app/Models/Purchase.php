<?php
namespace App\Models;

use App\Core\Model;

class Purchase extends Model
{
    protected string $table = 'purchases';
    protected bool $tenantScoped = true;

    public function getPurchaseList(array $filters = []): array
    {
        $companyId = $this->getCompanyId();
        $fyId = isset($filters['financial_year_id']) ? (int)$filters['financial_year_id'] : (int)(\App\Core\Session::getFinancialYearId() ?? 0);
        $sql = "SELECT p.*, v.mobile as vendor_phone
                FROM `purchases` p
                LEFT JOIN `vendors` v ON p.vendor_id = v.id
                WHERE p.company_id = :comp_id";
        
        $params = ['comp_id' => $companyId];

        if ($fyId > 0 && empty($filters['all_financial_years'])) {
            $sql .= " AND p.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($filters['start_date'])) {
            $sql .= " AND p.purchase_date >= :start_date";
            $params['start_date'] = $filters['start_date'];
        }

        if (!empty($filters['end_date'])) {
            $sql .= " AND p.purchase_date <= :end_date";
            $params['end_date'] = $filters['end_date'];
        }

        if (!empty($filters['vendor_id'])) {
            $sql .= " AND p.vendor_id = :vend_id";
            $params['vend_id'] = $filters['vendor_id'];
        }

        if (!empty($filters['created_by'])) {
            $sql .= " AND p.created_by = :created_by";
            $params['created_by'] = (int)$filters['created_by'];
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (p.purchase_number LIKE :search1 OR p.supplier_invoice_number LIKE :search2 OR p.vendor_name LIKE :search3)";
            $like = "%{$filters['search']}%";
            $params['search1'] = $like;
            $params['search2'] = $like;
            $params['search3'] = $like;
        }

        $allowedSorts = [
            'purchase_number' => 'p.purchase_number',
            'supplier_invoice_number' => 'p.supplier_invoice_number',
            'purchase_date' => 'p.purchase_date',
            'vendor_name' => 'p.vendor_name',
            'taxable_amount' => 'p.taxable_amount',
            'total_tax_amount' => 'p.total_tax_amount',
            'grand_total' => 'p.grand_total',
            'status' => "CASE WHEN p.status = 'cancelled' THEN 'cancelled' ELSE p.payment_status END",
        ];

        $sortKey = (string)($filters['sort'] ?? 'purchase_date');
        $sortCol = $allowedSorts[$sortKey] ?? 'p.purchase_date';
        $sortDir = strtolower((string)($filters['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $sql .= " ORDER BY {$sortCol} {$sortDir}, p.id {$sortDir}";

        if (!empty($filters['limit'])) {
            $sql .= " LIMIT " . (int)$filters['limit'];
        }

        return $this->db->fetchAll($sql, $params);
    }

    public function getPurchaseWithItems(int $id): ?array
    {
        $companyId = $this->getCompanyId();
        $purchase = $this->find($id);
        if (!$purchase) return null;

        $items = $this->db->fetchAll(
            "SELECT pi.*, i.code as item_code 
             FROM `purchase_items` pi 
             LEFT JOIN `items` i ON pi.item_id = i.id 
             WHERE pi.purchase_id = :pur_id AND pi.company_id = :comp_id",
            ['pur_id' => $id, 'comp_id' => $companyId]
        );

        $purchase['items'] = $items;
        return $purchase;
    }
}
