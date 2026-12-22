<?php
namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Database;
use App\Services\PermissionService;
use App\Services\FinancialYearMigrationService;
use App\Services\FinancialYearService;

class TenantMiddleware
{
    public function handle(Request $request): void
    {
        $companyId = Session::getCompanyId();
        $userId = Session::getUserId();
        $isSuperAdmin = Session::isSuperAdmin();
        $db = Database::getInstance();

        $company = null;
        $roleId = null;

        if ($companyId) {
            if ($isSuperAdmin) {
                $company = $db->fetchOne("SELECT * FROM `companies` WHERE `id` = :id LIMIT 1", ['id' => $companyId]);
                $roleId = ROLE_COMPANY_ADMIN;
            } else {
                // Strictly verify BOTH company existence AND active membership in company_users
                $company = $db->fetchOne(
                    "SELECT c.*, cu.role_id, cu.status as membership_status
                     FROM `companies` c
                     JOIN `company_users` cu ON c.id = cu.company_id
                     WHERE c.id = :comp_id AND cu.user_id = :uid AND cu.status = 'active'
                     LIMIT 1",
                    ['comp_id' => $companyId, 'uid' => $userId]
                );
                if ($company) {
                    $roleId = (int)$company['role_id'];
                }
            }
        }

        if (!$company) {
            // Company missing from session, deleted, or membership revoked: locate another active company
            if ($isSuperAdmin) {
                $company = $db->fetchOne("SELECT * FROM `companies` ORDER BY `id` ASC LIMIT 1");
                $roleId = ROLE_COMPANY_ADMIN;
            } else {
                // Prefer an active/trial company; if user only has suspended company(ies), still bind it so they can reach /subscription/plans
                $company = $db->fetchOne(
                    "SELECT c.*, cu.role_id
                     FROM `companies` c
                     JOIN `company_users` cu ON c.id = cu.company_id
                     WHERE cu.user_id = :user_id AND cu.status = 'active'
                     ORDER BY (c.status IN ('active', 'trial')) DESC, c.id ASC LIMIT 1",
                    ['user_id' => $userId]
                );
                $roleId = $company ? (int)$company['role_id'] : null;
            }

            if (!$company) {
                $uri = $request->getUri();
                if ($uri === '/company/create' || $uri === '/company/store' || str_starts_with($uri, '/sakadmin') || str_starts_with($uri, '/admin')) {
                    return;
                }

                // If user has ANY inactive membership, they were deactivated by their admin (do not redirect to create company)
                $hasInactiveMembership = (int)$db->fetchValue(
                    "SELECT COUNT(*) FROM `company_users` WHERE `user_id` = :uid AND `status` != 'active'",
                    ['uid' => $userId]
                );
                if ($hasInactiveMembership > 0) {
                    Session::destroy();
                    Session::start();
                    Session::flash('danger', 'Your access to this company has been deactivated. Please contact your Company Administrator.');
                    Response::redirect('/login');
                    return;
                }

                Session::flash('info', 'Please set up your company details to get started.');
                Response::redirect('/company/create');
                return;
            }

            $fy = self::resolveAllowedFinancialYear($db, (int)$company['id'], (int)$userId, $isSuperAdmin);
            Session::setTenant($company, $fy, $roleId);
            PermissionService::clearCache((int)$userId, (int)$company['id']);
        }

        // Ensure active company is not suspended (for non-super-admins),
        // EXCEPT allow subscription plans, UPI QR & Razorpay subscription checkout/verification so suspended tenants can reactivate
        $uri = $request->getUri();
        $isSubscriptionAllowedRoute = (
            ($request->isGet() && ($uri === '/subscription' || $uri === '/subscription/plans' || str_starts_with($uri, '/subscription/upi-checkout/') || str_starts_with($uri, '/subscription/payments/proof/')))
            || ($request->isPost() && ($uri === '/subscription/upi-submit' || str_starts_with($uri, '/razorpay/order/subscription/') || $uri === '/razorpay/verify'))
        );

        // Auto-heal legacy companies stuck with companies.status = 'trial' -> 'active' (trial state belongs on subscriptions.status)
        if (($company['status'] ?? '') === 'trial') {
            $db->execute("UPDATE `companies` SET `status` = 'active' WHERE `id` = :id", ['id' => (int)$company['id']]);
            $company['status'] = 'active';
            Session::set('company_status', 'active');
        }

        if (!$isSuperAdmin && !in_array($company['status'] ?? 'active', ['active', 'trial'], true)) {
            if (!$isSubscriptionAllowedRoute) {
                if ($request->isAjax() || str_starts_with($uri, '/api/')) {
                    Response::error('This company account is currently suspended. Please review your subscription plan or contact support.', [], 403);
                }
                Session::flash('danger', 'This company account is currently suspended. Please review your subscription plan or contact support to reactivate.');
                Response::redirect('/subscription/plans');
                return;
            }
        } else {
            // Ensure FY schema is ready once per request
            FinancialYearMigrationService::ensureSchemaAndPermissions();

            // Automatic April 1 Provisional Rollover check (once per day per company in session)
            $rolloverCheckKey = '_fy_rollover_checked_' . (int)$company['id'];
            $todayYmd = date('Y-m-d');
            if (Session::get($rolloverCheckKey) !== $todayYmd) {
                $rolledFy = FinancialYearService::autoRolloverIfDue((int)$company['id'], (int)$userId);
                Session::set($rolloverCheckKey, $todayYmd);
                if ($rolledFy) {
                    if ($isSuperAdmin || PermissionService::canAccessFinancialYear((int)$rolledFy['id'], (int)$userId, (int)$company['id'])) {
                        Session::setFinancialYear($rolledFy);
                    }
                    Session::flash('info', "New Financial Year {$rolledFy['fy_name']} started automatically with Provisional Opening Balances. Previous Financial Year remains open for finalization.");
                }
            }

            // Refresh live FY metadata from DB (so LAN / multi-tab close, reopen, or reconciliation reflects immediately)
            $currentFyId = Session::getFinancialYearId();
            $liveFy = $currentFyId ? FinancialYearService::getById((int)$company['id'], $currentFyId) : null;
            if (!$liveFy || (!$isSuperAdmin && !PermissionService::canAccessFinancialYear((int)$liveFy['id'], (int)$userId, (int)$company['id']))) {
                $liveFy = self::resolveAllowedFinancialYear($db, (int)$company['id'], (int)$userId, $isSuperAdmin);
            }
            if ($liveFy) {
                Session::setFinancialYear($liveFy);
            }
        }

        // Hydrate & validate cached RBAC permission context (automatically refreshes if permission_version bumped)
        PermissionService::getContext((int)$userId, (int)$company['id']);
    }

    private static function resolveAllowedFinancialYear(Database $db, int $companyId, int $userId, bool $isSuperAdmin): ?array
    {
        $fys = $db->fetchAll(
            "SELECT * FROM `financial_years` WHERE `company_id` = :comp_id ORDER BY `is_current` DESC, `start_date` DESC",
            ['comp_id' => $companyId]
        );
        if (empty($fys)) {
            return null;
        }
        if ($isSuperAdmin) {
            return $fys[0];
        }

        $restrictions = PermissionService::getRestrictions($userId, $companyId);
        $allowedFys = $restrictions['allowed_financial_year_ids'] ?? [];
        if (empty($allowedFys)) {
            return $fys[0];
        }

        foreach ($fys as $fy) {
            if (in_array((int)$fy['id'], $allowedFys, true)) {
                return $fy;
            }
        }
        return $fys[0];
    }
}
