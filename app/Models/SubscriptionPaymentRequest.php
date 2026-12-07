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
     * Company Payment History (submitted/processed UPI requests only)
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
     * Unified Company Subscription Payment History:
     * Merges tenant UPI QR payment requests AND Super Admin manually assigned / direct paid packages
     * from `subscriptions` (without duplicating subscriptions already linked to a UPI payment request).
     */
    public function getCombinedPaymentHistoryForCompany(int $companyId, int $limit = 50): array
    {
        $upiRows = $this->getHistoryForCompany($companyId, $limit);
        $linkedSubIds = [];
        $combined = [];

        foreach ($upiRows as $row) {
            if (!empty($row['activated_subscription_id'])) {
                $linkedSubIds[(int)$row['activated_subscription_id']] = true;
            }
            $row['source'] = 'upi_request';
            $row['payment_method_label'] = 'UPI QR Payment';
            $row['sort_ts'] = strtotime((string)($row['submitted_at'] ?: $row['created_at'])) ?: 0;
            $combined[] = $row;
        }

        // Fetch manually assigned / direct paid subscriptions from `subscriptions`
        try {
            $subRows = $this->db->fetchAll(
                "SELECT s.*, p.name as plan_name, p.slug as plan_slug, p.billing_cycle as plan_billing_cycle, p.duration_days as plan_duration_days
                 FROM `subscriptions` s
                 JOIN `plans` p ON p.id = s.plan_id
                 WHERE s.company_id = :comp_id
                   AND (
                       s.amount_paid > 0
                       OR (s.payment_method IS NOT NULL AND TRIM(s.payment_method) != '')
                       OR LOWER(p.slug) != 'trial'
                   )
                 ORDER BY s.id DESC
                 LIMIT {$limit}",
                ['comp_id' => $companyId]
            );

            foreach ($subRows as $s) {
                $subId = (int)$s['id'];
                if (isset($linkedSubIds[$subId])) {
                    continue; // Already represented by the approved UPI payment request row
                }

                $days = (int)($s['plan_duration_days'] ?? 365);
                if (!empty($s['start_date']) && !empty($s['expiry_date'])) {
                    $calcDays = (int)round((strtotime($s['expiry_date']) - strtotime($s['start_date'])) / 86400);
                    if ($calcDays > 0) {
                        $days = $calcDays;
                    }
                }

                $isRazorpay = str_starts_with(strtolower((string)($s['payment_method'] ?? '')), 'razorpay');

                $combined[] = [
                    'id' => $subId,
                    'source' => $isRazorpay ? 'razorpay' : 'manual_subscription',
                    'company_id' => $companyId,
                    'plan_id' => (int)$s['plan_id'],
                    'plan_name' => $s['plan_name'],
                    'duration_days' => $days,
                    'start_date' => $s['start_date'],
                    'expiry_date' => $s['expiry_date'],
                    'payment_reference' => $isRazorpay ? ($s['gateway_tx_id'] ?: ('RZP-' . str_pad((string)$subId, 5, '0', STR_PAD_LEFT))) : ('SUB-' . str_pad((string)$subId, 5, '0', STR_PAD_LEFT)),
                    'amount' => (float)$s['amount_paid'],
                    'utr_number' => $s['gateway_tx_id'] ?: null,
                    'payment_method_label' => !empty($s['payment_method']) ? $s['payment_method'] : 'Assigned by Super Admin',
                    'payment_date' => $s['start_date'],
                    'proof_file_path' => null,
                    'status' => 'APPROVED',
                    'subscription_status' => $s['status'],
                    'admin_remarks' => $s['notes'] ?: ($isRazorpay ? 'Instant Razorpay Activation' : 'Package assigned by Super Admin'),
                    'rejection_reason' => null,
                    'submitted_at' => $s['created_at'],
                    'created_at' => $s['created_at'],
                    'sort_ts' => strtotime((string)$s['created_at']) ?: 0,
                ];
            }
        } catch (\Throwable $e) {
            // Silent fallback to UPI rows
        }

        usort($combined, static fn(array $a, array $b) => ($b['sort_ts'] ?? 0) <=> ($a['sort_ts'] ?? 0));

        return array_slice($combined, 0, $limit);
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
