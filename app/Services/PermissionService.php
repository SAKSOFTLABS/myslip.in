<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use App\Models\CompanyUser;

/**
 * Centralized RBAC & Access Restriction Authorization Engine
 *
 * Resolution Order:
 *  1. Validate authentication, active user status, and active company membership.
 *  2. Super Admin (platform level) bypasses company-level permission restrictions.
 *  3. Primary Company Admin (owner) retains guaranteed administrative access to prevent lockout.
 *  4. Explicit user-level permission overrides (user_permission_overrides: 'deny' > 'allow').
 *  5. Union of permissions across all assigned roles (company_user_roles -> role_permissions).
 *  6. Default DENY.
 */
class PermissionService
{
    /** @var array<string, array> Per-request in-memory cache keyed by "{userId}:{companyId}" */
    private static array $contextCache = [];

    /** @var array<string, bool> Tracks contexts already force-refreshed once in this request */
    private static array $refreshedCacheKeys = [];

    /**
     * Resolve user ID from int|array|null (defaults to current session user)
     */
    private static function resolveUserId(int|array|null $user): ?int
    {
        if (is_int($user)) {
            return $user > 0 ? $user : null;
        }
        if (is_array($user) && isset($user['id'])) {
            return (int)$user['id'] > 0 ? (int)$user['id'] : null;
        }
        return Session::getUserId();
    }

    private static function resolveCompanyId(?int $companyId): ?int
    {
        return ($companyId !== null && $companyId > 0) ? $companyId : Session::getCompanyId();
    }

    /**
     * Load (and cache) full authorization context for (userId, companyId)
     */
    public static function getContext(int|array|null $user = null, ?int $companyId = null, bool $forceRefresh = false): array
    {
        $userId = self::resolveUserId($user);
        $compId = self::resolveCompanyId($companyId);

        if (!$userId) {
            return self::emptyContext();
        }

        $cacheKey = "{$userId}:" . ($compId ?? 0);
        if (!$forceRefresh && isset(self::$contextCache[$cacheKey])) {
            return self::$contextCache[$cacheKey];
        }

        $db = Database::getInstance();

        // Check if current session user & can reuse session cache if permission_version matches
        $isCurrentSessionUser = ($userId === Session::getUserId() && $compId === Session::getCompanyId());

        // 1. Validate user record
        $userRow = $db->fetchOne(
            "SELECT `id`, `status`, `is_super_admin` FROM `users` WHERE `id` = :uid LIMIT 1",
            ['uid' => $userId]
        );
        if (!$userRow || $userRow['status'] !== 'active') {
            return self::$contextCache[$cacheKey] = self::emptyContext();
        }

        $isSuperAdmin = !empty($userRow['is_super_admin']);
        if ($isSuperAdmin) {
            $ctx = [
                'authenticated' => true,
                'is_super_admin' => true,
                'is_member' => true,
                'is_primary_admin' => true,
                'is_company_admin' => true,
                'role_ids' => [ROLE_COMPANY_ADMIN],
                'role_slugs' => ['company_admin'],
                'role_names' => ['Super Admin'],
                'permissions' => ['*' => true],
                'restrictions' => self::defaultRestrictions(),
                'permission_version' => 0,
            ];
            return self::$contextCache[$cacheKey] = $ctx;
        }

        if (!$compId) {
            return self::$contextCache[$cacheKey] = self::emptyContext(true);
        }

        // 2. Validate active company membership
        $membership = $db->fetchOne(
            "SELECT cu.*, c.owner_user_id, c.status as company_status
             FROM `company_users` cu
             JOIN `companies` c ON c.id = cu.company_id
             WHERE cu.user_id = :uid AND cu.company_id = :comp_id AND cu.status = 'active'
             LIMIT 1",
            ['uid' => $userId, 'comp_id' => $compId]
        );

        if (!$membership) {
            return self::$contextCache[$cacheKey] = self::emptyContext(true);
        }

        $permVersion = (int)($membership['permission_version'] ?? 1);
        $currentAppVer = function_exists('app_version') ? (string)app_version() : 'cloud';

        // Reuse session cache only if user, company, permission_version, and app_version match,
        // and never trust a stale admin cache missing core `dashboard.view`.
        if (!$forceRefresh && $isCurrentSessionUser && !empty($_SESSION['_rbac_cache'])) {
            $sc = $_SESSION['_rbac_cache'];
            $cachedCtx = $sc['context'] ?? [];
            $isStaleAdminCache = (!empty($cachedCtx['is_company_admin']) || !empty($cachedCtx['is_primary_admin']))
                && empty($cachedCtx['permissions']['dashboard.view']);
            if (
                !$isStaleAdminCache &&
                ($sc['cache_schema'] ?? 0) === 2 &&
                ($sc['app_version'] ?? '') === $currentAppVer &&
                ($sc['user_id'] ?? 0) === $userId &&
                ($sc['company_id'] ?? 0) === $compId &&
                ($sc['permission_version'] ?? -1) === $permVersion
            ) {
                return self::$contextCache[$cacheKey] = $cachedCtx;
            }
        }

        $isPrimaryAdmin = ((int)$membership['owner_user_id'] === $userId) || !empty($membership['is_primary_admin']);

        // 3. Load all assigned roles for this user in this company
        $roleRows = $db->fetchAll(
            "SELECT r.id, r.role_name, r.slug, r.is_protected
             FROM `company_user_roles` cur
             JOIN `roles` r ON r.id = cur.role_id
             WHERE cur.company_id = :comp_id AND cur.user_id = :uid",
            ['comp_id' => $compId, 'uid' => $userId]
        );

        // Backward-compatibility fallback if company_user_roles has no row yet
        if (empty($roleRows) && !empty($membership['role_id'])) {
            $fallbackRole = $db->fetchOne(
                "SELECT `id`, `role_name`, `slug`, `is_protected` FROM `roles` WHERE `id` = :rid LIMIT 1",
                ['rid' => (int)$membership['role_id']]
            );
            if ($fallbackRole) {
                $roleRows[] = $fallbackRole;
            }
        }

        $roleIds = [];
        $roleSlugs = [];
        $roleNames = [];
        $hasAdminRole = $isPrimaryAdmin;

        foreach ($roleRows as $rr) {
            $rid = (int)$rr['id'];
            $roleIds[] = $rid;
            if (!empty($rr['slug'])) {
                $roleSlugs[] = strtolower($rr['slug']);
            }
            $roleNames[] = $rr['role_name'];
            if ($rid === ROLE_COMPANY_ADMIN || ($rr['slug'] ?? '') === 'company_admin' || !empty($rr['is_protected'])) {
                $hasAdminRole = true;
            }
        }

        // 4. Compute union of role-derived permissions
        $effective = [];
        if ($hasAdminRole) {
            // Company Admin role grants all permissions by default (subject to explicit deny overrides for non-primary admins)
            $allPerms = $db->fetchAll("SELECT `perm_key`, `module`, `action` FROM `permissions`");
            foreach ($allPerms as $p) {
                $key = $p['perm_key'] ?: ($p['module'] . '.' . $p['action']);
                $effective[$key] = true;
            }
            // Self-heal fresh databases where seeds.sql ran without RbacMigrationService::run()
            if (empty($effective['dashboard.view']) && !$db->getConnection()->inTransaction() && class_exists('\App\Services\RbacMigrationService')) {
                try {
                    RbacMigrationService::run();
                    $allPerms = $db->fetchAll("SELECT `perm_key`, `module`, `action` FROM `permissions`");
                    foreach ($allPerms as $p) {
                        $key = $p['perm_key'] ?: ($p['module'] . '.' . $p['action']);
                        $effective[$key] = true;
                    }
                } catch (\Throwable $e) {
                    error_log('PermissionService auto-RBAC sync warning: ' . $e->getMessage());
                }
            }
        } elseif (!empty($roleIds)) {
            $placeholders = [];
            $params = [];
            foreach ($roleIds as $idx => $rid) {
                $ph = "r{$idx}";
                $placeholders[] = ":{$ph}";
                $params[$ph] = $rid;
            }
            $inList = implode(',', $placeholders);
            $permRows = $db->fetchAll(
                "SELECT DISTINCT p.perm_key, p.module, p.action
                 FROM `role_permissions` rp
                 JOIN `permissions` p ON p.id = rp.permission_id
                 WHERE rp.role_id IN ({$inList})",
                $params
            );
            foreach ($permRows as $p) {
                $key = $p['perm_key'] ?: ($p['module'] . '.' . $p['action']);
                $effective[$key] = true;
            }
        }

        // 5. Apply explicit user-level overrides (overrides ALWAYS take precedence over roles!)
        $overrides = $db->fetchAll(
            "SELECT upo.effect, p.perm_key, p.module, p.action
             FROM `user_permission_overrides` upo
             JOIN `permissions` p ON p.id = upo.permission_id
             WHERE upo.company_id = :comp_id AND upo.user_id = :uid",
            ['comp_id' => $compId, 'uid' => $userId]
        );

        foreach ($overrides as $ov) {
            $key = $ov['perm_key'] ?: ($ov['module'] . '.' . $ov['action']);
            if ($ov['effect'] === 'allow') {
                $effective[$key] = true;
            } elseif ($ov['effect'] === 'deny') {
                unset($effective[$key]);
            }
        }

        // 6. Primary Company Admin lockout protection: always retain core dashboard & user/role administration
        if ($isPrimaryAdmin) {
            foreach (['dashboard.view', 'users.view', 'users.create', 'users.edit', 'users.deactivate', 'users.reset_password', 'users.manage_overrides', 'users.view_history', 'users.revoke_sessions', 'users.manage_roles', 'users.manage', 'settings.manage'] as $protectedKey) {
                $effective[$protectedKey] = true;
            }
        }

        // 7. Load Phase 8 Access Restrictions
        $cuModel = new CompanyUser();
        $restrictions = $isPrimaryAdmin ? self::defaultRestrictions() : $cuModel->getUserRestrictions($userId, $compId);

        $ctx = [
            'authenticated' => true,
            'is_super_admin' => false,
            'is_member' => true,
            'is_primary_admin' => $isPrimaryAdmin,
            'is_company_admin' => $hasAdminRole,
            'role_ids' => $roleIds,
            'role_slugs' => $roleSlugs,
            'role_names' => $roleNames,
            'permissions' => $effective,
            'restrictions' => $restrictions,
            'permission_version' => $permVersion,
        ];

        if ($forceRefresh) {
            self::$refreshedCacheKeys[$cacheKey] = true;
        }
        self::$contextCache[$cacheKey] = $ctx;

        if ($isCurrentSessionUser) {
            $_SESSION['_rbac_cache'] = [
                'cache_schema' => 2,
                'app_version' => $currentAppVer,
                'user_id' => $userId,
                'company_id' => $compId,
                'permission_version' => $permVersion,
                'context' => $ctx
            ];
            if (!empty($roleIds)) {
                $_SESSION['role_id'] = $roleIds[0];
                $_SESSION['role_ids'] = $roleIds;
                $_SESSION['role_names'] = $roleNames;
            }
        }

        return $ctx;
    }

    /**
     * Check if user has a specific permission (e.g., 'sales.create')
     */
    public static function can(int|array|null $user, string $permission, ?int $companyId = null): bool
    {
        $ctx = self::getContext($user, $companyId);
        if (!$ctx['authenticated'] || !$ctx['is_member']) {
            return false;
        }
        if ($ctx['is_super_admin'] || !empty($ctx['permissions']['*'])) {
            return true;
        }

        $permission = strtolower(trim($permission));

        // Direct match
        if (!empty($ctx['permissions'][$permission])) {
            // Also check Phase 8 allowed_report_keys if checking a specific report permission
            if (str_starts_with($permission, 'reports.view_') || str_starts_with($permission, 'gst_reports.view')) {
                $allowedReports = $ctx['restrictions']['allowed_report_keys'] ?? [];
                if (!empty($allowedReports) && !in_array($permission, $allowedReports, true)) {
                    return false;
                }
            }
            return true;
        }

        // Auto-refresh stale session RBAC cache once when a Company Admin / Primary Admin misses a permission
        if (!empty($ctx['is_company_admin']) || !empty($ctx['is_primary_admin'])) {
            $userIdForKey = self::resolveUserId($user);
            $compIdForKey = self::resolveCompanyId($companyId);
            $cKey = ($userIdForKey ?? 0) . ':' . ($compIdForKey ?? 0);
            if (str_starts_with($permission, 'barcode.')) {
                BarcodeService::ensureSchemaAndPermissions();
            } elseif (str_starts_with($permission, 'pre_order.')) {
                PreOrderService::ensureSchemaAndPermissions();
            } elseif (str_starts_with($permission, 'delivery_status.')) {
                DeliveryStatusService::ensureSchemaAndPermissions();
            } elseif (str_starts_with($permission, 'sales_pos.')) {
                \App\Controllers\SalesPosController::ensurePermissions();
            } elseif (
                str_starts_with($permission, 'adjustments.') ||
                $permission === 'sales.use_bill_adjustments' ||
                $permission === 'purchases.use_bill_adjustments'
            ) {
                BillAdjustmentService::ensureSchemaAndPermissions();
            }
            if (empty(self::$refreshedCacheKeys[$cKey])) {
                $freshCtx = self::getContext($user, $companyId, true);
                if (!empty($freshCtx['permissions'][$permission])) {
                    return true;
                }
            }
        }

        // Legacy `users.manage` grants sub-permissions under `users.*` if not explicitly denied
        if (str_starts_with($permission, 'users.') && $permission !== 'users.manage' && !empty($ctx['permissions']['users.manage'])) {
            // Verify it wasn't explicitly denied
            $userId = self::resolveUserId($user);
            $compId = self::resolveCompanyId($companyId);
            if ($userId && $compId && !self::isExplicitlyDenied($userId, $compId, $permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if user has ANY of the provided permissions
     */
    public static function canAny(int|array|null $user, array $permissions, ?int $companyId = null): bool
    {
        foreach ($permissions as $perm) {
            if (self::can($user, $perm, $companyId)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if user holds a specific role (by ID, slug, or role_name)
     */
    public static function hasRole(int|array|null $user, int|string $role, ?int $companyId = null): bool
    {
        $ctx = self::getContext($user, $companyId);
        if (!$ctx['authenticated'] || !$ctx['is_member']) {
            return false;
        }
        if ($ctx['is_super_admin']) {
            return true;
        }

        if (is_int($role) || ctype_digit((string)$role)) {
            return in_array((int)$role, $ctx['role_ids'], true);
        }

        $needle = strtolower(trim((string)$role));
        if (in_array($needle, $ctx['role_slugs'], true)) {
            return true;
        }
        foreach ($ctx['role_names'] as $rname) {
            if (strtolower($rname) === $needle) {
                return true;
            }
        }
        return false;
    }

    /**
     * Return list of all effective permission keys granted to user
     */
    public static function getUserPermissions(int|array|null $user = null, ?int $companyId = null): array
    {
        $ctx = self::getContext($user, $companyId);
        if (!$ctx['authenticated'] || !$ctx['is_member']) {
            return [];
        }
        if ($ctx['is_super_admin']) {
            $db = Database::getInstance();
            $rows = $db->fetchAll("SELECT `perm_key` FROM `permissions` ORDER BY `sort_order` ASC");
            return array_column($rows, 'perm_key');
        }
        return array_keys($ctx['permissions']);
    }

    /**
     * Detailed breakdown of every permission for the Individual User Permission Override UI (Phase 5 & 7)
     * Returns [permission_id => ['inherited' => bool, 'override' => 'allow'|'deny'|null, 'effective' => bool, 'state' => 'inherited'|'explicit_allow'|'explicit_deny'|'not_assigned']]
     */
    public static function getPermissionBreakdown(int $userId, int $companyId): array
    {
        $db = Database::getInstance();
        $cuModel = new CompanyUser();

        $membership = $cuModel->getMembership($userId, $companyId);
        $roleIds = $cuModel->getUserRoleIds($userId, $companyId);
        $overrides = $cuModel->getUserOverrides($userId, $companyId);

        $isPrimaryAdmin = $membership && (((int)$membership['owner_user_id'] === $userId) || !empty($membership['is_primary_admin']));

        // Determine if any assigned role is Company Admin (protected / id=1)
        $hasAdminRole = $isPrimaryAdmin;
        if (!$hasAdminRole && !empty($roleIds)) {
            $ph = implode(',', array_map('intval', $roleIds));
            $cnt = (int)$db->fetchValue("SELECT COUNT(*) FROM `roles` WHERE `id` IN ({$ph}) AND (`id` = 1 OR `slug` = 'company_admin' OR `is_protected` = 1)");
            if ($cnt > 0) {
                $hasAdminRole = true;
            }
        }

        // Collect role-inherited permission IDs
        $inheritedIds = [];
        if ($hasAdminRole) {
            $allIds = $db->fetchAll("SELECT `id` FROM `permissions`");
            foreach ($allIds as $row) {
                $inheritedIds[(int)$row['id']] = true;
            }
        } elseif (!empty($roleIds)) {
            $ph = implode(',', array_map('intval', $roleIds));
            $rows = $db->fetchAll("SELECT DISTINCT `permission_id` FROM `role_permissions` WHERE `role_id` IN ({$ph})");
            foreach ($rows as $row) {
                $inheritedIds[(int)$row['permission_id']] = true;
            }
        }

        $allPermissions = $db->fetchAll("SELECT `id`, `perm_key` FROM `permissions`");
        $breakdown = [];

        foreach ($allPermissions as $p) {
            $pid = (int)$p['id'];
            $inherited = !empty($inheritedIds[$pid]);
            $override = $overrides[$pid] ?? null;

            if ($override === 'allow') {
                $effective = true;
                $state = 'explicit_allow';
            } elseif ($override === 'deny') {
                $effective = false;
                $state = 'explicit_deny';
            } elseif ($inherited) {
                $effective = true;
                $state = 'inherited';
            } else {
                $effective = false;
                $state = 'not_assigned';
            }

            $breakdown[$pid] = [
                'permission_id' => $pid,
                'perm_key' => $p['perm_key'],
                'inherited' => $inherited,
                'override' => $override,
                'effective' => $effective,
                'state' => $state,
            ];
        }

        return $breakdown;
    }

    /**
     * Return accessible high-level module names for dynamic navigation rendering
     */
    public static function getAccessibleModules(int|array|null $user = null, ?int $companyId = null): array
    {
        $perms = self::getUserPermissions($user, $companyId);
        $modules = [];
        foreach ($perms as $key) {
            if (str_contains($key, '.')) {
                [$mod] = explode('.', $key, 2);
                $modules[$mod] = true;
            }
        }
        return array_keys($modules);
    }

    /**
     * Validate whether a user is allowed to access a given company
     */
    public static function canAccessCompany(int|array|null $user, int $companyId): bool
    {
        $userId = self::resolveUserId($user);
        if (!$userId || $companyId <= 0) {
            return false;
        }

        $db = Database::getInstance();
        $userRow = $db->fetchOne("SELECT `status`, `is_super_admin` FROM `users` WHERE `id` = :uid LIMIT 1", ['uid' => $userId]);
        if (!$userRow || $userRow['status'] !== 'active') {
            return false;
        }
        if (!empty($userRow['is_super_admin'])) {
            return true;
        }

        $cnt = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `company_users` cu
             JOIN `companies` c ON c.id = cu.company_id
             WHERE cu.user_id = :uid AND cu.company_id = :comp_id AND cu.status = 'active'",
            ['uid' => $userId, 'comp_id' => $companyId]
        );
        return $cnt > 0;
    }

    public static function isPrimaryAdmin(int $userId, int $companyId): bool
    {
        $ctx = self::getContext($userId, $companyId);
        return !empty($ctx['is_primary_admin']);
    }

    public static function getRestrictions(int|array|null $user = null, ?int $companyId = null): array
    {
        $ctx = self::getContext($user, $companyId);
        return $ctx['restrictions'] ?? self::defaultRestrictions();
    }

    public static function isOwnRecordsOnly(int|array|null $user = null, ?int $companyId = null): bool
    {
        $r = self::getRestrictions($user, $companyId);
        return ($r['record_scope'] ?? 'all') === 'own';
    }

    /**
     * Verify record ownership when record_scope = 'own'
     */
    public static function canAccessRecord(?int $recordCreatedBy, int|array|null $user = null, ?int $companyId = null): bool
    {
        $ctx = self::getContext($user, $companyId);
        if (!$ctx['authenticated'] || !$ctx['is_member']) {
            return false;
        }
        if ($ctx['is_super_admin'] || $ctx['is_primary_admin']) {
            return true;
        }
        if (($ctx['restrictions']['record_scope'] ?? 'all') !== 'own') {
            return true;
        }
        $userId = self::resolveUserId($user);
        return $recordCreatedBy !== null && (int)$recordCreatedBy === (int)$userId;
    }

    /**
     * Verify customer access when allowed_customer_ids restriction is configured
     */
    public static function canAccessCustomer(int $customerId, int|array|null $user = null, ?int $companyId = null): bool
    {
        $ctx = self::getContext($user, $companyId);
        if (!$ctx['authenticated'] || !$ctx['is_member']) {
            return false;
        }
        if ($ctx['is_super_admin'] || $ctx['is_primary_admin']) {
            return true;
        }
        $allowed = $ctx['restrictions']['allowed_customer_ids'] ?? [];
        if (empty($allowed)) {
            return true;
        }
        return in_array($customerId, $allowed, true);
    }

    /**
     * Verify financial year access restriction
     */
    public static function canAccessFinancialYear(int $fyId, int|array|null $user = null, ?int $companyId = null): bool
    {
        $ctx = self::getContext($user, $companyId);
        if (!$ctx['authenticated'] || !$ctx['is_member']) {
            return false;
        }
        if ($ctx['is_super_admin'] || $ctx['is_primary_admin']) {
            return true;
        }
        $allowed = $ctx['restrictions']['allowed_financial_year_ids'] ?? [];
        if (empty($allowed)) {
            return true;
        }
        return in_array($fyId, $allowed, true);
    }

    /**
     * Validate sales invoice limits (Phase 8): apply_discount permission, max_discount_percent, max_invoice_amount
     * Returns null if valid, or a user-facing violation message if blocked.
     */
    public static function validateSalesLimits(
        float $grandTotal,
        float $maxLineDiscountPct,
        bool $hasAnyDiscount,
        int|array|null $user = null,
        ?int $companyId = null
    ): ?string {
        $ctx = self::getContext($user, $companyId);
        if ($ctx['is_super_admin'] || $ctx['is_primary_admin']) {
            return null;
        }

        if ($hasAnyDiscount && !self::can($user, 'sales.apply_discount', $companyId)) {
            return 'You do not have permission to apply discounts on sales invoices.';
        }

        $restrictions = $ctx['restrictions'] ?? self::defaultRestrictions();

        if ($restrictions['max_discount_percent'] !== null && $maxLineDiscountPct > (float)$restrictions['max_discount_percent'] + 0.0001) {
            return 'Maximum allowed discount for your account is ' . number_format((float)$restrictions['max_discount_percent'], 2) . '%.';
        }

        if ($restrictions['max_invoice_amount'] !== null && $grandTotal > (float)$restrictions['max_invoice_amount'] + 0.0001) {
            // Users with `sales.approve` may exceed their standard limit if explicitly allowed
            if (!self::can($user, 'sales.approve', $companyId)) {
                return 'Invoice total exceeds your maximum allowed invoice limit of ₹' . number_format((float)$restrictions['max_invoice_amount'], 2) . '.';
            }
        }

        return null;
    }

    /**
     * Clear in-memory and session permission caches
     */
    public static function clearCache(?int $userId = null, ?int $companyId = null): void
    {
        if ($userId !== null && $companyId !== null) {
            unset(self::$contextCache["{$userId}:{$companyId}"]);
        } else {
            self::$contextCache = [];
        }
        unset($_SESSION['_rbac_cache']);
    }

    private static function isExplicitlyDenied(int $userId, int $companyId, string $permKey): bool
    {
        $db = Database::getInstance();
        $cnt = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `user_permission_overrides` upo
             JOIN `permissions` p ON p.id = upo.permission_id
             WHERE upo.company_id = :comp_id AND upo.user_id = :uid AND p.perm_key = :pkey AND upo.effect = 'deny'",
            ['comp_id' => $companyId, 'uid' => $userId, 'pkey' => $permKey]
        );
        return $cnt > 0;
    }

    private static function emptyContext(bool $authenticated = false): array
    {
        return [
            'authenticated' => $authenticated,
            'is_super_admin' => false,
            'is_member' => false,
            'is_primary_admin' => false,
            'is_company_admin' => false,
            'role_ids' => [],
            'role_slugs' => [],
            'role_names' => [],
            'permissions' => [],
            'restrictions' => self::defaultRestrictions(),
            'permission_version' => 0,
        ];
    }

    private static function defaultRestrictions(): array
    {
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
}
