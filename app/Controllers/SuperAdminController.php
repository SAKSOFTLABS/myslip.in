<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Company;
use App\Models\User;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\AuditLog;

class SuperAdminController extends Controller
{
    private Company $companyModel;
    private User $userModel;
    private Plan $planModel;

    public function __construct()
    {
        parent::__construct();
        $this->companyModel = new Company();
        $this->userModel = new User();
        $this->planModel = new Plan();
    }

    public function dashboard(): void
    {
        $db = Database::getInstance();

        // Normalize any legacy trial-status companies to active (trial state is tracked on subscriptions.status)
        $db->execute("UPDATE `companies` SET `status` = 'active' WHERE `status` = 'trial'");

        $totalCompanies = (int)$db->fetchValue("SELECT COUNT(*) FROM `companies`");
        $activeCompanies = (int)$db->fetchValue("SELECT COUNT(*) FROM `companies` WHERE `status` = 'active'");
        $totalUsers = (int)$db->fetchValue("SELECT COUNT(*) FROM `users`");
        $totalRevenue = (float)$db->fetchValue("SELECT COALESCE(SUM(amount_paid), 0) FROM `subscriptions` WHERE `status` = 'active'");

        $recentCompanies = $db->fetchAll(
            "SELECT c.*, u.full_name as owner_name, u.email as owner_email,
                    p.name as plan_name,
                    p.slug as plan_slug,
                    s.status as subscription_status,
                    s.expiry_date as subscription_expiry
             FROM `companies` c 
             LEFT JOIN `users` u ON c.owner_user_id = u.id 
             LEFT JOIN `subscriptions` s ON s.id = (
                 SELECT MAX(s2.id) FROM `subscriptions` s2 WHERE s2.company_id = c.id
             )
             LEFT JOIN `plans` p ON s.plan_id = p.id
             ORDER BY c.id DESC LIMIT 10"
        );

        $rbacStatus = $this->getRbacSyncStatus($db);

        $this->view('superadmin.dashboard', [
            'pageTitle' => 'Super Admin Portal',
            'totalCompanies' => $totalCompanies,
            'activeCompanies' => $activeCompanies,
            'totalUsers' => $totalUsers,
            'totalRevenue' => $totalRevenue,
            'recentCompanies' => $recentCompanies,
            'rbacStatus' => $rbacStatus
        ], 'superadmin');
    }

    /**
     * One-click idempotent RBAC schema migration & permission/role sync (Super Admin only)
     */
    public function syncRbacDatabase(): void
    {
        $this->validateCsrf();

        try {
            $logs = \App\Services\RbacMigrationService::run();
            $upiLogs = \App\Services\UpiSubscriptionMigrationService::run();
            \App\Services\PermissionService::clearCache();
            $allLogs = array_merge($logs, $upiLogs);
            AuditLog::log('Platform Database Synced (RBAC + UPI)', 'SuperAdmin', null, ['summary' => $allLogs]);
            $this->flash('success', 'Database Sync completed successfully! RBAC permissions/roles and UPI Subscription Payment tables are ready.');
        } catch (\Throwable $e) {
            error_log('Platform DB Sync failed: ' . $e->getMessage());
            $this->flash('danger', 'Database Sync failed: ' . $e->getMessage());
        }

        $this->redirect('/sakadmin');
    }

    private function getRbacSyncStatus(Database $db): array
    {
        try {
            $tablesNeeded = [
                'company_user_roles', 'user_permission_overrides', 'user_access_restrictions',
                'user_sessions', 'user_login_history',
                'subscription_payment_settings', 'subscription_payment_requests'
            ];
            $existingTables = 0;
            foreach ($tablesNeeded as $tbl) {
                $cnt = (int)$db->fetchValue(
                    "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t",
                    ['t' => $tbl]
                );
                if ($cnt > 0) $existingTables++;
            }
            $hasUsernameCol = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'username'"
            ) > 0;
            $permCount = (int)$db->fetchValue("SELECT COUNT(*) FROM `permissions`");
            $roleCount = (int)$db->fetchValue("SELECT COUNT(*) FROM `roles` WHERE `company_id` IS NULL AND `is_system` = 1");
            $expectedPerms = count(\App\Services\RbacMigrationService::getPermissionCatalog());

            $synced = ($existingTables === count($tablesNeeded)) && $hasUsernameCol && ($permCount >= $expectedPerms) && ($roleCount >= 7);

            return [
                'synced' => $synced,
                'tables_ready' => $existingTables,
                'tables_total' => count($tablesNeeded),
                'permissions_count' => $permCount,
                'expected_permissions' => $expectedPerms,
                'roles_count' => $roleCount,
            ];
        } catch (\Throwable $e) {
            return [
                'synced' => false,
                'tables_ready' => 0,
                'tables_total' => 5,
                'permissions_count' => 0,
                'expected_permissions' => 101,
                'roles_count' => 0,
            ];
        }
    }

    public function companies(): void
    {
        $db = Database::getInstance();
        $companies = $db->fetchAll(
            "SELECT c.*, u.full_name as owner_name, u.email as owner_email,
                    (SELECT COUNT(*) FROM `sales` s WHERE s.company_id = c.id) as total_sales_count,
                    (SELECT COALESCE(SUM(s.grand_total), 0) FROM `sales` s WHERE s.company_id = c.id AND s.status = 'active') as total_sales_val,
                    s.id as subscription_id,
                    s.plan_id,
                    p.name as plan_name,
                    p.slug as plan_slug,
                    p.price as plan_price,
                    s.status as subscription_status,
                    s.start_date as subscription_start,
                    s.expiry_date as subscription_expiry,
                    s.payment_method,
                    s.amount_paid,
                    s.notes as subscription_notes
             FROM `companies` c 
             LEFT JOIN `users` u ON c.owner_user_id = u.id 
             LEFT JOIN `subscriptions` s ON s.id = (
                 SELECT MAX(s2.id) FROM `subscriptions` s2 WHERE s2.company_id = c.id
             )
             LEFT JOIN `plans` p ON s.plan_id = p.id
             ORDER BY c.id DESC"
        );

        $plans = $db->fetchAll("SELECT * FROM `plans` WHERE `status` = 'active' ORDER BY `price` ASC");

        $this->view('superadmin.companies', [
            'pageTitle' => 'Tenant Companies Directory',
            'companies' => $companies,
            'plans' => $plans
        ], 'superadmin');
    }

    public function updateCompanySubscription(int $id): void
    {
        $this->validateCsrf();
        $db = Database::getInstance();

        $company = $this->companyModel->find($id);
        if (!$company) {
            $this->flash('danger', 'Tenant company not found.');
            $this->redirect('/sakadmin/companies');
            return;
        }

        $planId = (int)$this->request->input('plan_id', 0);
        $plan = $db->fetchOne("SELECT * FROM `plans` WHERE `id` = :id", ['id' => $planId]);
        if (!$plan) {
            $this->flash('danger', 'Invalid subscription package selected.');
            $this->redirect('/sakadmin/companies');
            return;
        }

        $startDateInput = trim((string)$this->request->input('start_date', ''));
        $startDate = (!empty($startDateInput) && strtotime($startDateInput)) ? date('Y-m-d', strtotime($startDateInput)) : date('Y-m-d');

        $durationPreset = trim((string)$this->request->input('duration_preset', '365'));
        $customExpiryDate = trim((string)$this->request->input('custom_expiry_date', ''));

        if ($durationPreset === 'custom' && !empty($customExpiryDate) && strtotime($customExpiryDate)) {
            $expiryDate = date('Y-m-d', strtotime($customExpiryDate));
        } else {
            $days = is_numeric($durationPreset) ? (int)$durationPreset : (int)($plan['duration_days'] ?? 365);
            if ($days <= 0) {
                $days = 365;
            }
            $expiryDate = date('Y-m-d', strtotime("{$startDate} +{$days} days"));
        }

        $status = trim((string)$this->request->input('status', 'active'));
        $validStatuses = ['active', 'trial', 'expired', 'suspended'];
        if (!in_array($status, $validStatuses, true)) {
            $status = 'active';
        }

        $paymentMethod = trim((string)$this->request->input('payment_method', 'Direct Bank Transfer'));
        $amountPaid = (float)$this->request->input('amount_paid', $plan['price'] ?? 0.00);
        $notes = trim((string)$this->request->input('notes', ''));

        $db->transaction(function(Database $db) use ($id, $planId, $status, $startDate, $expiryDate, $paymentMethod, $amountPaid, $notes) {
            // Expire previous active/trial subscriptions
            $db->execute("UPDATE `subscriptions` SET `status` = 'expired' WHERE `company_id` = :comp_id AND `status` IN ('active', 'trial')", [
                'comp_id' => $id
            ]);

            // Insert new subscription record
            $db->execute(
                "INSERT INTO `subscriptions` 
                 (`company_id`, `plan_id`, `status`, `start_date`, `expiry_date`, `trial_start_date`, `trial_expiry_date`, `payment_method`, `amount_paid`, `notes`, `created_at`, `updated_at`) 
                 VALUES 
                 (:comp_id, :pid, :status, :st, :en, :t_st, :t_en, :pmethod, :amt, :notes, NOW(), NOW())",
                [
                    'comp_id' => $id,
                    'pid' => $planId,
                    'status' => $status,
                    'st' => $startDate,
                    'en' => $expiryDate,
                    't_st' => ($status === 'trial' ? $startDate : null),
                    't_en' => ($status === 'trial' ? $expiryDate : null),
                    'pmethod' => $paymentMethod,
                    'amt' => $amountPaid,
                    'notes' => $notes
                ]
            );

            // Keep company status active when plan is active or trial
            $companyStatus = ($status === 'active' || $status === 'trial') ? 'active' : $status;
            $db->execute("UPDATE `companies` SET `status` = :c_status WHERE `id` = :id", [
                'c_status' => $companyStatus,
                'id' => $id
            ]);

            // If the updated company is currently active in session, update session status and expiry
            if (Session::getCompanyId() === $id) {
                Session::set('is_subscription_expired', ($status === 'expired' || $status === 'suspended' || $expiryDate < date('Y-m-d')));
                Session::set('subscription_expiry_date', $expiryDate);
                Session::set('company_status', $companyStatus);
            }
        });

        AuditLog::log("Assigned package [{$plan['name']}] (Status: {$status}, Valid: {$expiryDate}) to company [{$company['company_name']}]", 'SuperAdmin', $id);

        $this->flash('success', "Paid package [{$plan['name']}] successfully assigned to [{$company['company_name']}]. Valid until " . formatDate($expiryDate) . ".");
        $this->redirect('/sakadmin/companies');
    }

    public function toggleCompanyStatus(int $id): void
    {
        $this->validateCsrf();
        $company = $this->companyModel->find($id);

        if ($company) {
            $newStatus = in_array($company['status'], ['active', 'trial'], true) ? 'suspended' : 'active';
            $this->companyModel->update($id, ['status' => $newStatus]);
            AuditLog::log("Company Status Changed to {$newStatus}", 'SuperAdmin', $id);
            $this->flash('success', "Company [{$company['company_name']}] is now {$newStatus}.");
        }

        $this->redirect('/sakadmin/companies');
    }

    public function deleteCompany(int $id): void
    {
        $this->validateCsrf();
        $db = Database::getInstance();

        $company = $this->companyModel->find($id);
        if (!$company) {
            $this->flash('danger', 'Tenant company not found.');
            $this->redirect('/sakadmin/companies');
        }

        // Security check: confirmation word must be "delete" (case-insensitive)
        $confirmationWord = strtolower(trim((string)$this->request->input('confirmation_word', '')));
        if ($confirmationWord !== 'delete') {
            $this->flash('danger', 'Spelling mistake.');
            $this->redirect('/sakadmin/companies');
        }

        try {
            $tablesWithCompanyId = [
                'sales_items',
                'purchase_items',
                'sales_return_items',
                'purchase_return_items',
                'receipt_allocations',
                'payment_allocations',
                'journal_entries',
                'sales',
                'purchases',
                'sales_returns',
                'purchase_returns',
                'receipts',
                'payments',
                'journals',
                'ledger_entries',
                'stock_movements',
                'items',
                'item_groups',
                'customers',
                'vendors',
                'accounts',
                'numbering_series',
                'invoice_settings',
                'company_settings',
                'company_bill_settings',
                'company_bill_template_access',
                'user_permission_overrides',
                'user_access_restrictions',
                'company_user_roles',
                'user_sessions',
                'user_login_history',
                'roles',
                'company_users',
                'subscriptions',
                'subscription_payment_requests',
                'backups',
                'payment_gateway_transactions',
                'audit_logs',
                'financial_years',
            ];

            $db->execute("SET FOREIGN_KEY_CHECKS = 0");

            try {
                foreach ($tablesWithCompanyId as $table) {
                    try {
                        $db->execute("DELETE FROM `{$table}` WHERE `company_id` = :id", ['id' => $id]);
                    } catch (\Throwable $e) {
                        // Skip if table does not exist or column differs
                    }
                }

                // Delete company record
                $db->execute("DELETE FROM `companies` WHERE `id` = :id", ['id' => $id]);

                AuditLog::log("Tenant [{$company['company_name']}] (ID: {$id}) permanently deleted", 'SuperAdmin', $id);
            } finally {
                $db->execute("SET FOREIGN_KEY_CHECKS = 1");
            }

            // If the deleted company was currently active in session, clear it
            if (Session::getCompanyId() === $id) {
                Session::remove('company_id');
                Session::remove('company_name');
                Session::remove('gst_enabled');
                Session::remove('currency_symbol');
                Session::remove('company_status');
                Session::remove('company_state');
                Session::remove('company_state_code');
                Session::remove('financial_year_id');
                Session::remove('financial_year_name');
            }

            $this->flash('success', "Tenant company [{$company['company_name']}] and all associated data have been permanently deleted.");
        } catch (\Throwable $e) {
            error_log("Failed to delete company {$id}: " . $e->getMessage());
            $this->flash('danger', 'Failed to delete tenant company: ' . $e->getMessage());
        }

        $this->redirect('/sakadmin/companies');
    }

    public function plans(): void
    {
        $plans = $this->planModel->all([], 'price ASC');

        $this->view('superadmin.plans', [
            'pageTitle' => 'SaaS Subscription Plans',
            'plans' => $plans
        ], 'superadmin');
    }

    public function updatePlan(int $id): void
    {
        $this->validateCsrf();
        $plan = $this->planModel->find($id);

        if ($plan) {
            $price = (float)$this->request->input('price', $plan['price']);
            $maxUsers = max(0, (int)$this->request->input('max_users', $plan['max_users'] ?? 2));
            $maxInvoices = (int)$this->request->input('max_invoices_month', $plan['max_invoices_month']);
            $maxItems = (int)$this->request->input('max_items', $plan['max_items']);

            $this->planModel->update($id, [
                'price' => $price,
                'max_users' => $maxUsers,
                'max_invoices_month' => $maxInvoices,
                'max_items' => $maxItems
            ]);

            $this->flash('success', "Plan [{$plan['name']}] updated successfully.");
        }

        $this->redirect('/sakadmin/plans');
    }

    public function users(): void
    {
        $db = Database::getInstance();
        $users = $db->fetchAll(
            "SELECT u.*, 
                    (SELECT COUNT(*) FROM `company_users` cu WHERE cu.user_id = u.id) as company_count 
             FROM `users` u 
             ORDER BY u.id DESC"
        );

        $this->view('superadmin.users', [
            'pageTitle' => 'Registered Users Directory',
            'users' => $users
        ], 'superadmin');
    }

    /**
     * Super Admin manual password reset for any registered user account
     */
    public function resetUserPassword(int $id): void
    {
        $this->validateCsrf();

        $user = $this->userModel->find($id);
        if (!$user) {
            $this->flash('danger', 'User account not found.');
            $this->redirect('/sakadmin/users');
            return;
        }

        $newPassword = (string)$this->request->input('new_password', '');
        $confirmPassword = (string)$this->request->input('confirm_password', '');

        if (strlen($newPassword) < 6) {
            $this->flash('danger', 'New password must be at least 6 characters long.');
            $this->redirect('/sakadmin/users');
            return;
        }

        if ($confirmPassword !== '' && $newPassword !== $confirmPassword) {
            $this->flash('danger', 'New password and confirm password do not match.');
            $this->redirect('/sakadmin/users');
            return;
        }

        $db = Database::getInstance();
        $hash = \App\Core\Security::hashPassword($newPassword);

        try {
            $db->execute(
                "UPDATE `users` SET `password_hash` = :hash, `password_changed_at` = NOW() WHERE `id` = :id",
                ['hash' => $hash, 'id' => $id]
            );
        } catch (\Throwable $e) {
            // Fallback if password_changed_at column not migrated yet
            $db->execute(
                "UPDATE `users` SET `password_hash` = :hash WHERE `id` = :id",
                ['hash' => $hash, 'id' => $id]
            );
        }

        // Revoke active sessions of the reset user (preserve Super Admin's own current session if self-resetting)
        $actorId = (int)Session::getUserId();
        $exceptSid = ($id === $actorId) ? session_id() : null;
        \App\Services\UserSessionService::revokeAllUserSessions($id, $actorId, $exceptSid);

        AuditLog::log('Super Admin Password Reset', 'SuperAdmin', $id, [
            'target_user' => $user['full_name'],
            'target_email' => $user['email']
        ]);

        $this->flash('success', "Password updated successfully for {$user['full_name']} ({$user['email']}).");
        $this->redirect('/sakadmin/users');
    }

    public function logs(): void
    {
        $db = Database::getInstance();
        $logs = $db->fetchAll(
            "SELECT al.*, u.full_name as user_name, c.company_name 
             FROM `audit_logs` al 
             LEFT JOIN `users` u ON al.user_id = u.id 
             LEFT JOIN `companies` c ON al.company_id = c.id 
             ORDER BY al.id DESC LIMIT 100"
        );

        $this->view('superadmin.logs', [
            'pageTitle' => 'System Audit Logs',
            'logs' => $logs
        ], 'superadmin');
    }
}
