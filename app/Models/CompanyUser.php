<?php
namespace App\Models;

use App\Core\Model;

class CompanyUser extends Model
{
    protected string $table = 'company_users';
    protected bool $tenantScoped = false;

    /**
     * Fetch all users assigned to a company along with their roles, override counts, and session counts
     */
    public function getCompanyUsersWithDetails(int $companyId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT u.id, u.full_name, u.username, u.email, u.mobile,
                    u.status as user_status, u.is_super_admin, u.last_login_at, u.created_at as user_created_at,
                    cu.id as membership_id, cu.role_id as primary_role_id, cu.is_primary_admin,
                    cu.status as membership_status, cu.permission_version, cu.created_at as joined_at,
                    c.owner_user_id,
                    (SELECT COUNT(*) FROM `user_permission_overrides` upo
                     WHERE upo.company_id = cu.company_id AND upo.user_id = u.id) as override_count,
                    (SELECT COUNT(*) FROM `user_sessions` us
                     WHERE us.user_id = u.id AND us.revoked_at IS NULL
                       AND us.last_activity_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) as active_sessions_count,
                    uar.record_scope, uar.max_invoice_amount, uar.max_discount_percent
             FROM `company_users` cu
             JOIN `users` u ON u.id = cu.user_id
             JOIN `companies` c ON c.id = cu.company_id
             LEFT JOIN `user_access_restrictions` uar ON uar.company_id = cu.company_id AND uar.user_id = u.id
             WHERE cu.company_id = :comp_id
             ORDER BY cu.is_primary_admin DESC, u.full_name ASC",
            ['comp_id' => $companyId]
        );

        // Hydrate multi-role list for each user
        $roleRows = $this->db->fetchAll(
            "SELECT cur.user_id, r.id as role_id, r.role_name, r.slug, r.is_protected
             FROM `company_user_roles` cur
             JOIN `roles` r ON r.id = cur.role_id
             WHERE cur.company_id = :comp_id
             ORDER BY r.is_protected DESC, r.role_name ASC",
            ['comp_id' => $companyId]
        );

        $rolesByUser = [];
        foreach ($roleRows as $rr) {
            $rolesByUser[(int)$rr['user_id']][] = $rr;
        }

        foreach ($rows as &$row) {
            $uid = (int)$row['id'];
            $row['roles'] = $rolesByUser[$uid] ?? [];
            $row['is_owner'] = ((int)$row['owner_user_id'] === $uid) || !empty($row['is_primary_admin']);
        }
        unset($row);

        return $rows;
    }

    /**
     * Get single company membership record with user details
     */
    public function getMembership(int $userId, int $companyId): ?array
    {
        return $this->db->fetchOne(
            "SELECT cu.*, u.full_name, u.username, u.email, u.mobile, u.status as user_status,
                    u.is_super_admin, u.last_login_at, c.owner_user_id
             FROM `company_users` cu
             JOIN `users` u ON u.id = cu.user_id
             JOIN `companies` c ON c.id = cu.company_id
             WHERE cu.user_id = :uid AND cu.company_id = :comp_id
             LIMIT 1",
            ['uid' => $userId, 'comp_id' => $companyId]
        );
    }

    /**
     * Get assigned role IDs for a user in a company (falls back to company_users.role_id if pivot is empty)
     */
    public function getUserRoleIds(int $userId, int $companyId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT `role_id` FROM `company_user_roles` WHERE `company_id` = :comp_id AND `user_id` = :uid",
            ['comp_id' => $companyId, 'uid' => $userId]
        );

        $ids = array_map(static fn($r) => (int)$r['role_id'], $rows);
        if (empty($ids)) {
            $legacy = $this->db->fetchValue(
                "SELECT `role_id` FROM `company_users` WHERE `company_id` = :comp_id AND `user_id` = :uid LIMIT 1",
                ['comp_id' => $companyId, 'uid' => $userId]
            );
            if ($legacy) {
                $ids[] = (int)$legacy;
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Sync multi-role assignment for a user in a company & bump permission version
     */
    public function syncUserRoles(int $userId, int $companyId, array $roleIds, ?int $assignedBy = null): void
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $roleIds), fn($v) => $v > 0)));
        if (empty($cleanIds)) {
            throw new \InvalidArgumentException('At least one role must be assigned to the user.');
        }

        $this->db->execute(
            "DELETE FROM `company_user_roles` WHERE `company_id` = :comp_id AND `user_id` = :uid",
            ['comp_id' => $companyId, 'uid' => $userId]
        );

        foreach ($cleanIds as $rid) {
            $this->db->execute(
                "INSERT IGNORE INTO `company_user_roles` (`company_id`, `user_id`, `role_id`, `assigned_by`)
                 VALUES (:comp_id, :uid, :rid, :by)",
                ['comp_id' => $companyId, 'uid' => $userId, 'rid' => $rid, 'by' => $assignedBy]
            );
        }

        // Sync primary role_id in company_users for backward compatibility & bump permission_version
        $this->db->execute(
            "UPDATE `company_users`
             SET `role_id` = :primary_rid, `permission_version` = `permission_version` + 1
             WHERE `company_id` = :comp_id AND `user_id` = :uid",
            ['primary_rid' => $cleanIds[0], 'comp_id' => $companyId, 'uid' => $userId]
        );
    }

    /**
     * Get user's explicit permission overrides as [permission_id => 'allow'|'deny']
     */
    public function getUserOverrides(int $userId, int $companyId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT `permission_id`, `effect` FROM `user_permission_overrides`
             WHERE `company_id` = :comp_id AND `user_id` = :uid",
            ['comp_id' => $companyId, 'uid' => $userId]
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r['permission_id']] = $r['effect'];
        }
        return $map;
    }

    /**
     * Save user-level permission overrides: [permission_id => 'allow'|'deny'|'inherit']
     */
    public function saveUserOverrides(int $userId, int $companyId, array $overrides, ?int $updatedBy = null): void
    {
        $this->db->execute(
            "DELETE FROM `user_permission_overrides` WHERE `company_id` = :comp_id AND `user_id` = :uid",
            ['comp_id' => $companyId, 'uid' => $userId]
        );

        foreach ($overrides as $permId => $effect) {
            $pid = (int)$permId;
            if ($pid <= 0 || !in_array($effect, ['allow', 'deny'], true)) {
                continue;
            }
            $this->db->execute(
                "INSERT INTO `user_permission_overrides` (`company_id`, `user_id`, `permission_id`, `effect`, `updated_by`)
                 VALUES (:comp_id, :uid, :pid, :effect, :by)",
                [
                    'comp_id' => $companyId,
                    'uid' => $userId,
                    'pid' => $pid,
                    'effect' => $effect,
                    'by' => $updatedBy
                ]
            );
        }

        $this->bumpPermissionVersion($companyId, $userId);
    }

    /**
     * Reset all individual permission overrides for a user
     */
    public function resetUserOverrides(int $userId, int $companyId): void
    {
        $this->db->execute(
            "DELETE FROM `user_permission_overrides` WHERE `company_id` = :comp_id AND `user_id` = :uid",
            ['comp_id' => $companyId, 'uid' => $userId]
        );
        $this->bumpPermissionVersion($companyId, $userId);
    }

    /**
     * Get Phase 8 access restrictions for a user in a company
     */
    public function getUserRestrictions(int $userId, int $companyId): array
    {
        $row = $this->db->fetchOne(
            "SELECT * FROM `user_access_restrictions` WHERE `company_id` = :comp_id AND `user_id` = :uid LIMIT 1",
            ['comp_id' => $companyId, 'uid' => $userId]
        );

        if (!$row) {
            return [
                'record_scope' => 'all',
                'max_invoice_amount' => null,
                'max_discount_percent' => null,
                'allowed_financial_year_ids' => [],
                'allowed_customer_ids' => [],
                'allowed_report_keys' => [],
                'allowed_branch_ids' => [],
                'allowed_warehouse_ids' => [],
            ];
        }

        return [
            'record_scope' => in_array($row['record_scope'], ['all', 'own'], true) ? $row['record_scope'] : 'all',
            'max_invoice_amount' => $row['max_invoice_amount'] !== null ? (float)$row['max_invoice_amount'] : null,
            'max_discount_percent' => $row['max_discount_percent'] !== null ? (float)$row['max_discount_percent'] : null,
            'allowed_financial_year_ids' => self::decodeIntArray($row['allowed_financial_year_ids'] ?? null),
            'allowed_customer_ids' => self::decodeIntArray($row['allowed_customer_ids'] ?? null),
            'allowed_report_keys' => self::decodeStringArray($row['allowed_report_keys'] ?? null),
            'allowed_branch_ids' => self::decodeIntArray($row['allowed_branch_ids'] ?? null),
            'allowed_warehouse_ids' => self::decodeIntArray($row['allowed_warehouse_ids'] ?? null),
        ];
    }

    /**
     * Save Phase 8 access restrictions for a user in a company
     */
    public function saveUserRestrictions(int $userId, int $companyId, array $data, ?int $updatedBy = null): void
    {
        $recordScope = ($data['record_scope'] ?? 'all') === 'own' ? 'own' : 'all';
        $maxInv = isset($data['max_invoice_amount']) && $data['max_invoice_amount'] !== '' && $data['max_invoice_amount'] !== null
            ? max(0, (float)$data['max_invoice_amount'])
            : null;
        $maxDisc = isset($data['max_discount_percent']) && $data['max_discount_percent'] !== '' && $data['max_discount_percent'] !== null
            ? min(100, max(0, (float)$data['max_discount_percent']))
            : null;

        $fyIds = array_values(array_unique(array_filter(array_map('intval', $data['allowed_financial_year_ids'] ?? []), fn($v) => $v > 0)));
        $custIds = array_values(array_unique(array_filter(array_map('intval', $data['allowed_customer_ids'] ?? []), fn($v) => $v > 0)));
        $repKeys = array_values(array_unique(array_filter(array_map('trim', $data['allowed_report_keys'] ?? []), fn($v) => $v !== '')));

        $fyJson = !empty($fyIds) ? json_encode($fyIds) : null;
        $custJson = !empty($custIds) ? json_encode($custIds) : null;
        $repJson = !empty($repKeys) ? json_encode($repKeys) : null;

        $existing = $this->db->fetchOne(
            "SELECT `id` FROM `user_access_restrictions` WHERE `company_id` = :comp_id AND `user_id` = :uid LIMIT 1",
            ['comp_id' => $companyId, 'uid' => $userId]
        );

        if ($existing) {
            $this->db->execute(
                "UPDATE `user_access_restrictions`
                 SET `record_scope` = :scope,
                     `max_invoice_amount` = :max_inv,
                     `max_discount_percent` = :max_disc,
                     `allowed_financial_year_ids` = :fys,
                     `allowed_customer_ids` = :custs,
                     `allowed_report_keys` = :reps,
                     `updated_by` = :by
                 WHERE `id` = :id",
                [
                    'scope' => $recordScope,
                    'max_inv' => $maxInv,
                    'max_disc' => $maxDisc,
                    'fys' => $fyJson,
                    'custs' => $custJson,
                    'reps' => $repJson,
                    'by' => $updatedBy,
                    'id' => (int)$existing['id']
                ]
            );
        } else {
            $this->db->execute(
                "INSERT INTO `user_access_restrictions`
                 (`company_id`, `user_id`, `record_scope`, `max_invoice_amount`, `max_discount_percent`,
                  `allowed_financial_year_ids`, `allowed_customer_ids`, `allowed_report_keys`, `updated_by`)
                 VALUES (:comp_id, :uid, :scope, :max_inv, :max_disc, :fys, :custs, :reps, :by)",
                [
                    'comp_id' => $companyId,
                    'uid' => $userId,
                    'scope' => $recordScope,
                    'max_inv' => $maxInv,
                    'max_disc' => $maxDisc,
                    'fys' => $fyJson,
                    'custs' => $custJson,
                    'reps' => $repJson,
                    'by' => $updatedBy
                ]
            );
        }

        $this->bumpPermissionVersion($companyId, $userId);
    }

    /**
     * Increment permission_version for immediate cache invalidation across sessions
     */
    public function bumpPermissionVersion(int $companyId, ?int $userId = null): void
    {
        if ($userId !== null) {
            $this->db->execute(
                "UPDATE `company_users` SET `permission_version` = `permission_version` + 1
                 WHERE `company_id` = :comp_id AND `user_id` = :uid",
                ['comp_id' => $companyId, 'uid' => $userId]
            );
        } else {
            $this->db->execute(
                "UPDATE `company_users` SET `permission_version` = `permission_version` + 1
                 WHERE `company_id` = :comp_id",
                ['comp_id' => $companyId]
            );
        }
    }

    /**
     * Bump permission_version for all users holding a modified role
     */
    public function bumpPermissionVersionForRole(int $roleId, ?int $companyId = null): void
    {
        if ($companyId !== null) {
            $this->db->execute(
                "UPDATE `company_users` cu
                 JOIN `company_user_roles` cur ON cur.company_id = cu.company_id AND cur.user_id = cu.user_id
                 SET cu.permission_version = cu.permission_version + 1
                 WHERE cur.role_id = :rid AND cu.company_id = :comp_id",
                ['rid' => $roleId, 'comp_id' => $companyId]
            );
        } else {
            $this->db->execute(
                "UPDATE `company_users` cu
                 JOIN `company_user_roles` cur ON cur.company_id = cu.company_id AND cur.user_id = cu.user_id
                 SET cu.permission_version = cu.permission_version + 1
                 WHERE cur.role_id = :rid",
                ['rid' => $roleId]
            );
        }
    }

    /**
     * Count active users in a company (for plan seat checks)
     */
    public function countActiveCompanyUsers(int $companyId): int
    {
        return (int)$this->db->fetchValue(
            "SELECT COUNT(*) FROM `company_users` cu
             JOIN `users` u ON u.id = cu.user_id
             WHERE cu.company_id = :comp_id AND cu.status = 'active' AND u.status = 'active'",
            ['comp_id' => $companyId]
        );
    }

    /**
     * Get companies managed by an admin user (for multi-company access assignment)
     */
    public function getAdminCompaniesForUser(int $adminUserId, bool $isSuperAdmin = false): array
    {
        if ($isSuperAdmin) {
            return $this->db->fetchAll("SELECT `id`, `company_name`, `owner_user_id` FROM `companies` WHERE `status` = 'active' ORDER BY `company_name` ASC");
        }

        return $this->db->fetchAll(
            "SELECT DISTINCT c.id, c.company_name, c.owner_user_id
             FROM `companies` c
             JOIN `company_users` cu ON cu.company_id = c.id
             LEFT JOIN `company_user_roles` cur ON cur.company_id = c.id AND cur.user_id = cu.user_id
             LEFT JOIN `roles` r ON r.id = cur.role_id
             WHERE cu.user_id = :uid
               AND cu.status = 'active'
               AND c.status = 'active'
               AND (c.owner_user_id = :uid2 OR cu.is_primary_admin = 1 OR cu.role_id = 1 OR r.slug = 'company_admin')
             ORDER BY c.company_name ASC",
            ['uid' => $adminUserId, 'uid2' => $adminUserId]
        );
    }

    /**
     * Get all company IDs that a user is currently assigned to (active or inactive)
     */
    public function getAssignedCompanyIds(int $userId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT `company_id` FROM `company_users` WHERE `user_id` = :uid AND `status` = 'active'",
            ['uid' => $userId]
        );
        return array_map(static fn($r) => (int)$r['company_id'], $rows);
    }

    /**
     * Check whether a user has any transaction, accounting, ownership, or audit references
     * Used to prevent accidental hard deletion of historical users.
     */
    public function hasTransactionHistory(int $userId): bool
    {
        $checks = [
            ['companies', 'owner_user_id'],
            ['sales', 'created_by'],
            ['sales', 'cancelled_by'],
            ['purchases', 'created_by'],
            ['purchases', 'cancelled_by'],
            ['sales_returns', 'created_by'],
            ['purchase_returns', 'created_by'],
            ['receipts', 'created_by'],
            ['payments', 'created_by'],
            ['journals', 'created_by'],
            ['opening_stock_entries', 'created_by'],
            ['backups', 'user_id'],
            ['payment_gateway_transactions', 'user_id'],
            ['audit_logs', 'user_id'],
        ];

        foreach ($checks as [$tbl, $col]) {
            try {
                $cnt = (int)$this->db->fetchValue(
                    "SELECT COUNT(*) FROM `{$tbl}` WHERE `{$col}` = :uid",
                    ['uid' => $userId]
                );
                if ($cnt > 0) {
                    return true;
                }
            } catch (\Throwable $e) {
                // Ignore if optional table doesn't exist
            }
        }

        return false;
    }

    private static function decodeIntArray(?string $json): array
    {
        if (empty($json)) {
            return [];
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', $decoded), fn($v) => $v > 0)));
    }

    private static function decodeStringArray(?string $json): array
    {
        if (empty($json)) {
            return [];
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('strval', $decoded), fn($v) => $v !== '')));
    }
}
