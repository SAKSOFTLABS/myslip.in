<?php
namespace App\Models;

use App\Core\Model;

class Customer extends Model
{
    protected string $table = 'customers';
    protected bool $tenantScoped = true;
    protected bool $useSoftDelete = true;

    public function getCustomersWithOutstanding(?string $search = null, ?string $state = null, ?string $gstFilter = null, ?string $balanceFilter = null): array
    {
        $companyId = $this->getCompanyId();
        $sql = "SELECT c.*,
                       COALESCE((SELECT SUM(balance_amount) FROM `sales` s WHERE s.customer_id = c.id AND s.company_id = :comp_id_s AND s.status = 'active'), 0) as invoice_outstanding
                FROM `customers` c
                WHERE c.company_id = :comp_id AND c.is_deleted = 0";

        $params = [
            'comp_id_s' => $companyId,
            'comp_id' => $companyId,
        ];

        $search = $search !== null ? trim($search) : null;
        if ($search !== null && $search !== '') {
            $like = "%{$search}%";
            $sql .= " AND (c.name LIKE :s1 OR c.contact_person LIKE :s2 OR c.mobile LIKE :s3 OR c.alternate_mobile LIKE :s4 OR c.email LIKE :s5 OR c.city LIKE :s6 OR c.gstin LIKE :s7)";
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
            $params['s4'] = $like;
            $params['s5'] = $like;
            $params['s6'] = $like;
            $params['s7'] = $like;
        }

        $state = $state !== null ? trim($state) : null;
        if ($state !== null && $state !== '') {
            $sql .= " AND c.state = :state";
            $params['state'] = $state;
        }

        if ($gstFilter === 'registered') {
            $sql .= " AND c.gstin IS NOT NULL AND TRIM(c.gstin) != ''";
        } elseif ($gstFilter === 'unregistered') {
            $sql .= " AND (c.gstin IS NULL OR TRIM(c.gstin) = '')";
        }

        $sql .= " ORDER BY c.name ASC";
        $rows = $this->db->fetchAll($sql, $params);

        if ($balanceFilter !== null && $balanceFilter !== '' && $balanceFilter !== 'all') {
            $rows = array_values(array_filter($rows, static function (array $c) use ($balanceFilter): bool {
                $opening = (($c['balance_type'] ?? 'DR') === 'DR') ? (float)$c['opening_balance'] : -(float)$c['opening_balance'];
                $outstanding = round((float)$c['invoice_outstanding'] + $opening, 2);
                return match ($balanceFilter) {
                    'due' => $outstanding > 0.005,
                    'settled' => abs($outstanding) < 0.005,
                    'advance' => $outstanding < -0.005,
                    default => true,
                };
            }));
        }

        return $rows;
    }

    public function getDistinctStates(): array
    {
        $companyId = $this->getCompanyId();
        $rows = $this->db->fetchAll(
            "SELECT DISTINCT state FROM `customers` WHERE company_id = :comp_id AND is_deleted = 0 AND state IS NOT NULL AND TRIM(state) != '' ORDER BY state ASC",
            ['comp_id' => $companyId]
        );
        return array_column($rows, 'state');
    }

    public function getOutstandingBalance(int $customerId): float
    {
        $companyId = $this->getCompanyId();
        $cust = $this->find($customerId);
        if (!$cust) return 0.00;

        $opening = ($cust['balance_type'] === 'DR') ? (float)$cust['opening_balance'] : -(float)$cust['opening_balance'];

        $sql = "SELECT COALESCE(SUM(balance_amount), 0) FROM `sales` WHERE `company_id` = :comp_id AND `customer_id` = :cust_id AND `status` = 'active'";
        $invOutstanding = (float)$this->db->fetchValue($sql, ['comp_id' => $companyId, 'cust_id' => $customerId]);

        return round($opening + $invOutstanding, 2);
    }
}
