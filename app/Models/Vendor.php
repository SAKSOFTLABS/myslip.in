<?php
namespace App\Models;

use App\Core\Model;

class Vendor extends Model
{
    protected string $table = 'vendors';
    protected bool $tenantScoped = true;
    protected bool $useSoftDelete = true;

    public function getVendorsWithOutstanding(?string $search = null, ?string $state = null, ?string $gstFilter = null, ?string $balanceFilter = null): array
    {
        $companyId = $this->getCompanyId();
        $sql = "SELECT v.*,
                       COALESCE((SELECT SUM(balance_amount) FROM `purchases` p WHERE p.vendor_id = v.id AND p.company_id = :comp_id_p AND p.status = 'active'), 0) as bill_outstanding
                FROM `vendors` v
                WHERE v.company_id = :comp_id AND v.is_deleted = 0";

        $params = [
            'comp_id_p' => $companyId,
            'comp_id' => $companyId,
        ];

        $search = $search !== null ? trim($search) : null;
        if ($search !== null && $search !== '') {
            $like = "%{$search}%";
            $sql .= " AND (v.name LIKE :s1 OR v.contact_person LIKE :s2 OR v.mobile LIKE :s3 OR v.alternate_mobile LIKE :s4 OR v.email LIKE :s5 OR v.city LIKE :s6 OR v.gstin LIKE :s7)";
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
            $sql .= " AND v.state = :state";
            $params['state'] = $state;
        }

        if ($gstFilter === 'registered') {
            $sql .= " AND v.gstin IS NOT NULL AND TRIM(v.gstin) != ''";
        } elseif ($gstFilter === 'unregistered') {
            $sql .= " AND (v.gstin IS NULL OR TRIM(v.gstin) = '')";
        }

        $sql .= " ORDER BY v.name ASC";
        $rows = $this->db->fetchAll($sql, $params);

        if ($balanceFilter !== null && $balanceFilter !== '' && $balanceFilter !== 'all') {
            $rows = array_values(array_filter($rows, static function (array $v) use ($balanceFilter): bool {
                $opening = (($v['balance_type'] ?? 'CR') === 'CR') ? (float)$v['opening_balance'] : -(float)$v['opening_balance'];
                $payable = round((float)$v['bill_outstanding'] + $opening, 2);
                return match ($balanceFilter) {
                    'due' => $payable > 0.005,
                    'settled' => abs($payable) < 0.005,
                    'advance' => $payable < -0.005,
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
            "SELECT DISTINCT state FROM `vendors` WHERE company_id = :comp_id AND is_deleted = 0 AND state IS NOT NULL AND TRIM(state) != '' ORDER BY state ASC",
            ['comp_id' => $companyId]
        );
        return array_column($rows, 'state');
    }

    public function getOutstandingPayable(int $vendorId): float
    {
        $companyId = $this->getCompanyId();
        $vend = $this->find($vendorId);
        if (!$vend) return 0.00;

        $opening = ($vend['balance_type'] === 'CR') ? (float)$vend['opening_balance'] : -(float)$vend['opening_balance'];

        $sql = "SELECT COALESCE(SUM(balance_amount), 0) FROM `purchases` WHERE `company_id` = :comp_id AND `vendor_id` = :vend_id AND `status` = 'active'";
        $billOutstanding = (float)$this->db->fetchValue($sql, ['comp_id' => $companyId, 'vend_id' => $vendorId]);

        return round($opening + $billOutstanding, 2);
    }
}
