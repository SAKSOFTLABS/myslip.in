<?php
namespace App\Models;

use App\Core\Model;

class SubscriptionPaymentRequest extends Model
{
    protected string $table = 'subscription_payment_requests';
    protected bool $tenantScoped = false;

    /**
     * Find a payment request by unique payment_reference strictly belonging to a company
     */
    public function findByReferenceForCompany(string $reference, int $companyId): ?array
    {
        return $this->db->fetchOne(
            "SELECT spr.*, p.name as plan_name, p.slug as plan_slug
             FROM `subscription_payment_requests` spr
             JOIN `plans` p ON p.id = spr.plan_id
             WHERE spr.payment_reference = :ref AND spr.company_id = :comp_id
             LIMIT 1",
            ['ref' => trim($reference), 'comp_id' => $companyId]
        );
    }

    /**
     * Find a payment request by ID strictly belonging to a company
     */
    public function findForCompany(int $id, int $companyId): ?array
    {
        return $this->db->fetchOne(
            "SELECT spr.*, p.name as plan_name
             FROM `subscription_payment_requests` spr
             JOIN `plans` p ON p.id = spr.plan_id
             WHERE spr.id = :id AND spr.company_id = :comp_id
             LIMIT 1",
            ['id' => $id, 'comp_id' => $companyId]
        );
    }

    /**
     * Find any existing PENDING_VERIFICATION request for the same company + plan
     */
    public function findPendingForCompanyPlan(int $companyId, int $planId): ?array
    {
        return $this->db->fetchOne(
            "SELECT * FROM `subscription_payment_requests`
             WHERE `company_id` = :comp_id AND `plan_id` = :plan_id AND `status` = 'PENDING_VERIFICATION'
             ORDER BY `id` DESC LIMIT 1",
            ['comp_id' => $companyId, 'plan_id' => $planId]
        );
    }

    /**
     * Company Payment History (submitted/processed requests; hides abandoned INITIATED drafts)
     */
    public function getHistoryForCompany(int $companyId, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        try {
            return $this->db->fetchAll(
                "SELECT spr.*, p.name as plan_name, p.billing_cycle as plan_billing_cycle,
                        u.full_name as submitted_by_name
                 FROM `subscription_payment_requests` spr
                 JOIN `plans` p ON p.id = spr.plan_id
                 LEFT JOIN `users` u ON u.id = spr.user_id
                 WHERE spr.company_id = :comp_id
                   AND spr.status IN ('PENDING_VERIFICATION', 'APPROVED', 'REJECTED', 'CANCELLED')
                 ORDER BY spr.id DESC
                 LIMIT {$limit}",
                ['comp_id' => $companyId]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Super Admin verification queue with optional status & search filter
     */
    public function getAdminQueue(?string $status = null, ?string $search = null, int $limit = 150): array
    {
        $limit = max(1, min(500, $limit));
        $sql = "SELECT spr.*,
                       c.company_name, c.email as company_email, c.mobile as company_mobile, c.status as company_status,
                       rp.name as requested_plan_name,
                       cp.name as current_plan_name,
                       u.full_name as submitted_by_name, u.email as submitted_by_email,
                       va.full_name as verified_by_name
                FROM `subscription_payment_requests` spr
                JOIN `companies` c ON c.id = spr.company_id
                JOIN `plans` rp ON rp.id = spr.plan_id
                LEFT JOIN `plans` cp ON cp.id = spr.current_plan_id
                LEFT JOIN `users` u ON u.id = spr.user_id
                LEFT JOIN `users` va ON va.id = spr.verified_by
                WHERE spr.status != 'INITIATED'";

        $params = [];
        if ($status && in_array($status, ['PENDING_VERIFICATION', 'APPROVED', 'REJECTED', 'CANCELLED'], true)) {
            $sql .= " AND spr.status = :status";
            $params['status'] = $status;
        }

        if ($search !== null && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $sql .= " AND (c.company_name LIKE :s1 OR spr.payment_reference LIKE :s2 OR spr.utr_number LIKE :s3 OR rp.name LIKE :s4)";
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
            $params['s4'] = $like;
        }

        $sql .= " ORDER BY (spr.status = 'PENDING_VERIFICATION') DESC, spr.id DESC LIMIT {$limit}";

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Detailed single record for Super Admin verification
     */
    public function findDetailedById(int $id): ?array
    {
        return $this->db->fetchOne(
            "SELECT spr.*,
                    c.company_name, c.email as company_email, c.mobile as company_mobile, c.status as company_status,
                    rp.name as requested_plan_name, rp.price as current_catalog_price, rp.duration_days as current_catalog_days,
                    cp.name as current_plan_name,
                    u.full_name as submitted_by_name, u.email as submitted_by_email,
                    va.full_name as verified_by_name
             FROM `subscription_payment_requests` spr
             JOIN `companies` c ON c.id = spr.company_id
             JOIN `plans` rp ON rp.id = spr.plan_id
             LEFT JOIN `plans` cp ON cp.id = spr.current_plan_id
             LEFT JOIN `users` u ON u.id = spr.user_id
             LEFT JOIN `users` va ON va.id = spr.verified_by
             WHERE spr.id = :id
             LIMIT 1",
            ['id' => $id]
        );
    }

    /**
     * Check if a normalized UTR is already used by any APPROVED payment request
     */
    public function isUtrAlreadyApproved(string $utr, ?int $ignoreId = null): bool
    {
        $norm = strtoupper(trim($utr));
        if ($norm === '') {
            return false;
        }
        $sql = "SELECT COUNT(*) FROM `subscription_payment_requests`
                WHERE (`approved_utr_unique` = :utr1 OR (UPPER(TRIM(`utr_number`)) = :utr2 AND `status` = 'APPROVED'))";
        $params = ['utr1' => $norm, 'utr2' => $norm];
        if ($ignoreId !== null) {
            $sql .= " AND `id` != :ign";
            $params['ign'] = $ignoreId;
        }
        return (int)$this->db->fetchValue($sql, $params) > 0;
    }

    /**
     * Count pending verification requests (for Super Admin sidebar badge)
     */
    public static function countPending(): int
    {
        try {
            $db = \App\Core\Database::getInstance();
            return (int)$db->fetchValue("SELECT COUNT(*) FROM `subscription_payment_requests` WHERE `status` = 'PENDING_VERIFICATION'");
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
