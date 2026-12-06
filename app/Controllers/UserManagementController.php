<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Security;
use App\Core\Database;
use App\Models\User;
use App\Models\Role;
use App\Models\Permission;
use App\Models\CompanyUser;
use App\Models\AuditLog;
use App\Services\PermissionService;
use App\Services\UserSessionService;
use App\Services\SubscriptionEngine;

class UserManagementController extends Controller
{
    private User $userModel;
    private Role $roleModel;
    private Permission $permissionModel;
    private CompanyUser $companyUserModel;

    public function __construct()
    {
        parent::__construct();
        $this->userModel = new User();
        $this->roleModel = new Role();
        $this->permissionModel = new Permission();
        $this->companyUserModel = new CompanyUser();
    }

    /**
     * List all users assigned to the active company
     */
    public function index(): void
    {
        $companyId = Session::getCompanyId();
        $users = $this->companyUserModel->getCompanyUsersWithDetails($companyId);
        $sub = SubscriptionEngine::getCompanySubscription($companyId);
        $maxUsers = $sub ? (int)($sub['max_users'] ?? 0) : 0;
        $activeCount = $this->companyUserModel->countActiveCompanyUsers($companyId);

        $this->view('settings.users.index', [
            'pageTitle' => 'Team & User Management',
            'users' => $users,
            'activeUserCount' => $activeCount,
            'maxUsers' => $maxUsers,
            'planName' => $sub['plan_name'] ?? 'Current Plan',
            'currentUserId' => Session::getUserId(),
        ]);
    }

    /**
     * Show Add User form
     */
    public function create(): void
    {
        $companyId = Session::getCompanyId();
        $actorId = Session::getUserId();

        $seatError = $this->checkSeatLimit($companyId);
        if ($seatError !== null) {
            $this->flash('warning', $seatError);
            $this->redirect('/settings/users');
            return;
        }

        $this->renderUserForm(null, $companyId, $actorId);
    }

    /**
     * Store new company user
     */
    public function store(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $actorId = Session::getUserId();

        $fullName = trim((string)$this->request->input('full_name', ''));
        $username = trim((string)$this->request->input('username', ''));
        $email = strtolower(trim((string)$this->request->input('email', '')));
        $mobile = trim((string)$this->request->input('mobile', ''));
        $password = (string)$this->request->input('password', '');
        $confirmPassword = (string)$this->request->input('confirm_password', '');
        $status = $this->request->input('status', 'active') === 'inactive' ? 'inactive' : 'active';

        $roleIds = $this->request->input('role_ids', []);
        if (!is_array($roleIds)) {
            $roleIds = [];
        }
        $roleIds = $this->sanitizeCompanyRoleIds($roleIds, $companyId, $actorId);

        if ($fullName === '' || $email === '' || $password === '') {
            $this->flash('danger', 'Full Name, Email, and Password are required.');
            $this->redirect('/settings/users/create');
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('danger', 'Please enter a valid email address.');
            $this->redirect('/settings/users/create');
            return;
        }

        if ($username !== '' && !preg_match('/^[a-zA-Z0-9._-]{3,40}$/', $username)) {
            $this->flash('danger', 'Username must be 3–40 characters and contain only letters, numbers, dots, hyphens, or underscores.');
            $this->redirect('/settings/users/create');
            return;
        }

        if (strlen($password) < 6) {
            $this->flash('danger', 'Password must be at least 6 characters long.');
            $this->redirect('/settings/users/create');
            return;
        }

        if ($confirmPassword !== '' && $password !== $confirmPassword) {
            $this->flash('danger', 'Passwords do not match.');
            $this->redirect('/settings/users/create');
            return;
        }

        if (empty($roleIds)) {
            $this->flash('danger', 'Please assign at least one valid role to this user.');
            $this->redirect('/settings/users/create');
            return;
        }

        if ($status === 'active') {
            $seatError = $this->checkSeatLimit($companyId);
            if ($seatError !== null) {
                $this->flash('danger', $seatError);
                $this->redirect('/settings/users');
                return;
            }
        }

        if ($this->userModel->findByEmail($email)) {
            $this->flash('danger', 'A user with this email address already exists.');
            $this->redirect('/settings/users/create');
            return;
        }

        if ($username !== '' && $this->userModel->findByUsername($username)) {
            $this->flash('danger', 'This username is already taken.');
            $this->redirect('/settings/users/create');
            return;
        }

        // Validate multi-company access selection (strictly restricted to companies managed by actor)
        $targetCompanyIds = $this->sanitizeManagedCompanyIds($this->request->input('company_ids', [$companyId]), $companyId, $actorId);
        $restrictionsInput = $this->extractRestrictionsInput();

        $db = Database::getInstance();
        $newUserId = 0;

        try {
            $db->transaction(function (Database $db) use (
                $fullName, $username, $email, $mobile, $password, $status,
                $roleIds, $companyId, $targetCompanyIds, $restrictionsInput, $actorId, &$newUserId
            ) {
                $db->execute(
                    "INSERT INTO `users` (`full_name`, `username`, `email`, `mobile`, `password_hash`, `is_super_admin`, `status`)
                     VALUES (:fname, :uname, :email, :mob, :phash, 0, :status)",
                    [
                        'fname' => $fullName,
                        'uname' => $username !== '' ? $username : null,
                        'email' => $email,
                        'mob' => $mobile !== '' ? $mobile : null,
                        'phash' => Security::hashPassword($password),
                        'status' => $status
                    ]
                );
                $newUserId = (int)$db->lastInsertId();

                foreach ($targetCompanyIds as $cid) {
                    $assignedRolesForComp = ($cid === $companyId) ? $roleIds : $this->mapRolesToCompany($roleIds, $cid);
                    $primaryRoleId = $assignedRolesForComp[0];

                    $db->execute(
                        "INSERT INTO `company_users` (`company_id`, `user_id`, `role_id`, `is_primary_admin`, `status`, `permission_version`)
                         VALUES (:comp_id, :uid, :rid, 0, :status, 1)",
                        [
                            'comp_id' => $cid,
                            'uid' => $newUserId,
                            'rid' => $primaryRoleId,
                            'status' => $status
                        ]
                    );
                    $this->companyUserModel->syncUserRoles($newUserId, $cid, $assignedRolesForComp, $actorId);
                }

                // Save Phase 8 restrictions for the current company
                $this->companyUserModel->saveUserRestrictions($newUserId, $companyId, $restrictionsInput, $actorId);

                AuditLog::log('User Created', 'Users', $newUserId, [
                    'full_name' => $fullName,
                    'email' => $email,
                    'username' => $username ?: null,
                    'role_ids' => $roleIds,
                    'company_ids' => $targetCompanyIds,
                    'status' => $status
                ]);
            });
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to create user: ' . $e->getMessage());
            $this->redirect('/settings/users/create');
            return;
        }

        $this->flash('success', "User \"{$fullName}\" created successfully.");
        $this->redirect('/settings/users');
    }

    /**
     * Show Edit User form
     */
    public function edit(int $id): void
    {
        $companyId = Session::getCompanyId();
        $actorId = Session::getUserId();

        $membership = $this->companyUserModel->getMembership($id, $companyId);
        if (!$membership) {
            $this->flash('danger', 'User not found in this company.');
            $this->redirect('/settings/users');
            return;
        }

        $this->renderUserForm($membership, $companyId, $actorId);
    }

    /**
     * Update user profile, roles, company access, and Phase 8 restrictions
     */
    public function update(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $actorId = Session::getUserId();

        $membership = $this->companyUserModel->getMembership($id, $companyId);
        if (!$membership) {
            $this->flash('danger', 'User not found in this company.');
            $this->redirect('/settings/users');
            return;
        }

        $isTargetOwner = ((int)$membership['owner_user_id'] === $id) || !empty($membership['is_primary_admin']);
        if (!empty($membership['is_super_admin']) && !Session::isSuperAdmin()) {
            $this->flash('danger', 'Platform Super Admin accounts cannot be modified here.');
            $this->redirect('/settings/users');
            return;
        }

        $fullName = trim((string)$this->request->input('full_name', ''));
        $username = trim((string)$this->request->input('username', ''));
        $email = strtolower(trim((string)$this->request->input('email', '')));
        $mobile = trim((string)$this->request->input('mobile', ''));
        $status = $this->request->input('status', 'active') === 'inactive' ? 'inactive' : 'active';

        if ($isTargetOwner) {
            $status = 'active'; // Primary Company Admin cannot be deactivated
        }

        if ($fullName === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('danger', 'Valid Full Name and Email are required.');
            $this->redirect('/settings/users/edit/' . $id);
            return;
        }

        if ($username !== '' && !preg_match('/^[a-zA-Z0-9._-]{3,40}$/', $username)) {
            $this->flash('danger', 'Username must be 3–40 characters (letters, numbers, dots, hyphens, underscores).');
            $this->redirect('/settings/users/edit/' . $id);
            return;
        }

        // Uniqueness checks
        $dupEmail = $this->userModel->findByEmail($email);
        if ($dupEmail && (int)$dupEmail['id'] !== $id) {
            $this->flash('danger', 'That email address is already registered to another user.');
            $this->redirect('/settings/users/edit/' . $id);
            return;
        }
        if ($username !== '') {
            $dupUser = $this->userModel->findByUsername($username);
            if ($dupUser && (int)$dupUser['id'] !== $id) {
                $this->flash('danger', 'That username is already taken.');
                $this->redirect('/settings/users/edit/' . $id);
                return;
            }
        }

        // Seat limit check if reactivating an inactive user
        if ($status === 'active' && ($membership['status'] !== 'active' || $membership['user_status'] !== 'active')) {
            $seatError = $this->checkSeatLimit($companyId);
            if ($seatError !== null) {
                $this->flash('danger', $seatError);
                $this->redirect('/settings/users/edit/' . $id);
                return;
            }
        }

        $roleIds = $this->request->input('role_ids', []);
        if (!is_array($roleIds)) {
            $roleIds = [];
        }
        if ($isTargetOwner) {
            $roleIds[] = ROLE_COMPANY_ADMIN;
        }
        $roleIds = $this->sanitizeCompanyRoleIds($roleIds, $companyId, $actorId);
        if (empty($roleIds)) {
            $this->flash('danger', 'At least one valid role must be assigned.');
            $this->redirect('/settings/users/edit/' . $id);
            return;
        }

        $managedCompanyIds = array_map(
            static fn($c) => (int)$c['id'],
            $this->companyUserModel->getAdminCompaniesForUser($actorId, Session::isSuperAdmin())
        );
        $requestedCompanyIds = $this->sanitizeManagedCompanyIds($this->request->input('company_ids', [$companyId]), $companyId, $actorId);
        $restrictionsInput = $this->extractRestrictionsInput();

        $db = Database::getInstance();

        try {
            $db->transaction(function (Database $db) use (
                $id, $companyId, $actorId, $isTargetOwner,
                $fullName, $username, $email, $mobile, $status,
                $roleIds, $managedCompanyIds, $requestedCompanyIds, $restrictionsInput
            ) {
                $db->execute(
                    "UPDATE `users`
                     SET `full_name` = :fname, `username` = :uname, `email` = :email, `mobile` = :mob
                     WHERE `id` = :id",
                    [
                        'fname' => $fullName,
                        'uname' => $username !== '' ? $username : null,
                        'email' => $email,
                        'mob' => $mobile !== '' ? $mobile : null,
                        'id' => $id
                    ]
                );

                // Update membership status in current company
                $db->execute(
                    "UPDATE `company_users` SET `status` = :status, `permission_version` = `permission_version` + 1
                     WHERE `company_id` = :comp_id AND `user_id` = :uid",
                    ['status' => $status, 'comp_id' => $companyId, 'uid' => $id]
                );

                // Sync multi-role assignment for current company
                $this->companyUserModel->syncUserRoles($id, $companyId, $roleIds, $actorId);

                // Sync multi-company access strictly within companies managed by this admin
                if (!$isTargetOwner && count($managedCompanyIds) > 1) {
                    foreach ($managedCompanyIds as $mcid) {
                        if ($mcid === $companyId) {
                            continue;
                        }
                        $existingMem = $db->fetchOne(
                            "SELECT `id`, `is_primary_admin` FROM `company_users` WHERE `company_id` = :cid AND `user_id` = :uid LIMIT 1",
                            ['cid' => $mcid, 'uid' => $id]
                        );
                        $shouldHave = in_array($mcid, $requestedCompanyIds, true);
                        if ($shouldHave && !$existingMem) {
                            $mappedRoles = $this->mapRolesToCompany($roleIds, $mcid);
                            $db->execute(
                                "INSERT INTO `company_users` (`company_id`, `user_id`, `role_id`, `is_primary_admin`, `status`, `permission_version`)
                                 VALUES (:cid, :uid, :rid, 0, 'active', 1)",
                                ['cid' => $mcid, 'uid' => $id, 'rid' => $mappedRoles[0]]
                            );
                            $this->companyUserModel->syncUserRoles($id, $mcid, $mappedRoles, $actorId);
                        } elseif ($shouldHave && $existingMem) {
                            $db->execute(
                                "UPDATE `company_users` SET `status` = 'active', `permission_version` = `permission_version` + 1 WHERE `id` = :id",
                                ['id' => (int)$existingMem['id']]
                            );
                        } elseif (!$shouldHave && $existingMem && empty($existingMem['is_primary_admin'])) {
                            $db->execute(
                                "UPDATE `company_users` SET `status` = 'inactive', `permission_version` = `permission_version` + 1 WHERE `id` = :id",
                                ['id' => (int)$existingMem['id']]
                            );
                        }
                    }
                }

                // Save Phase 8 restrictions (Primary Admin always stays unrestricted)
                if (!$isTargetOwner) {
                    $this->companyUserModel->saveUserRestrictions($id, $companyId, $restrictionsInput, $actorId);
                }

                if ($status === 'inactive') {
                    UserSessionService::revokeAllUserSessions($id, $actorId);
                }

                AuditLog::log('User Updated', 'Users', $id, [
                    'full_name' => $fullName,
                    'email' => $email,
                    'role_ids' => $roleIds,
                    'status' => $status,
                    'record_scope' => $restrictionsInput['record_scope'] ?? 'all'
                ]);
            });
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to update user: ' . $e->getMessage());
            $this->redirect('/settings/users/edit/' . $id);
            return;
        }

        PermissionService::clearCache($id, $companyId);
        $this->flash('success', "User \"{$fullName}\" updated successfully.");
        $this->redirect('/settings/users');
    }

    /**
     * Activate / Deactivate a user safely (revokes active sessions on deactivation)
     */
    public function toggleStatus(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $actorId = Session::getUserId();

        $membership = $this->companyUserModel->getMembership($id, $companyId);
        if (!$membership) {
            $this->flash('danger', 'User not found.');
            $this->redirect('/settings/users');
            return;
        }

        $isTargetOwner = ((int)$membership['owner_user_id'] === $id) || !empty($membership['is_primary_admin']);
        if ($isTargetOwner) {
            $this->flash('danger', 'The Primary Company Admin cannot be deactivated.');
            $this->redirect('/settings/users');
            return;
        }

        if ($id === $actorId) {
            $this->flash('danger', 'You cannot deactivate your own active account.');
            $this->redirect('/settings/users');
            return;
        }

        $newStatus = ($membership['status'] === 'active') ? 'inactive' : 'active';
        if ($newStatus === 'active') {
            $seatError = $this->checkSeatLimit($companyId);
            if ($seatError !== null) {
                $this->flash('danger', $seatError);
                $this->redirect('/settings/users');
                return;
            }
        }

        $db = Database::getInstance();
        $db->execute(
            "UPDATE `company_users` SET `status` = :st, `permission_version` = `permission_version` + 1
             WHERE `company_id` = :comp_id AND `user_id` = :uid",
            ['st' => $newStatus, 'comp_id' => $companyId, 'uid' => $id]
        );

        // If user has no active memberships anywhere, also mark user account inactive; on activate, ensure user account is active
        if ($newStatus === 'active') {
            $db->execute("UPDATE `users` SET `status` = 'active' WHERE `id` = :uid AND `status` != 'banned'", ['uid' => $id]);
        } else {
            UserSessionService::revokeAllUserSessions($id, $actorId);
            $otherActive = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `company_users` WHERE `user_id` = :uid AND `status` = 'active'",
                ['uid' => $id]
            );
            if ($otherActive === 0) {
                $db->execute("UPDATE `users` SET `status` = 'inactive' WHERE `id` = :uid AND `is_super_admin` = 0", ['uid' => $id]);
            }
        }

        PermissionService::clearCache($id, $companyId);
        AuditLog::log($newStatus === 'active' ? 'User Activated' : 'User Deactivated', 'Users', $id, [
            'user_name' => $membership['full_name'],
            'new_status' => $newStatus
        ]);

        $this->flash('success', "User \"{$membership['full_name']}\" has been " . ($newStatus === 'active' ? 'activated' : 'deactivated and signed out') . '.');
        $this->redirect('/settings/users');
    }

    /**
     * Safe Delete User — strictly prevented if user owns company or has ANY transaction/accounting history
     */
    public function delete(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $actorId = Session::getUserId();

        $membership = $this->companyUserModel->getMembership($id, $companyId);
        if (!$membership) {
            $this->flash('danger', 'User not found.');
            $this->redirect('/settings/users');
            return;
        }

        $isTargetOwner = ((int)$membership['owner_user_id'] === $id) || !empty($membership['is_primary_admin']);
        if ($isTargetOwner || $id === $actorId || !empty($membership['is_super_admin'])) {
            $this->flash('danger', 'Protected accounts and your own account cannot be deleted.');
            $this->redirect('/settings/users');
            return;
        }

        if ($this->companyUserModel->hasTransactionHistory($id)) {
            $this->flash('warning', "User \"{$membership['full_name']}\" has transaction, accounting, or audit history and cannot be permanently deleted. Use Deactivate instead to safely block access while preserving historical records.");
            $this->redirect('/settings/users');
            return;
        }

        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($id, $companyId, $actorId, $membership) {
            UserSessionService::revokeAllUserSessions($id, $actorId);
            $db->execute("DELETE FROM `user_permission_overrides` WHERE `company_id` = :cid AND `user_id` = :uid", ['cid' => $companyId, 'uid' => $id]);
            $db->execute("DELETE FROM `user_access_restrictions` WHERE `company_id` = :cid AND `user_id` = :uid", ['cid' => $companyId, 'uid' => $id]);
            $db->execute("DELETE FROM `company_user_roles` WHERE `company_id` = :cid AND `user_id` = :uid", ['cid' => $companyId, 'uid' => $id]);
            $db->execute("DELETE FROM `company_users` WHERE `company_id` = :cid AND `user_id` = :uid", ['cid' => $companyId, 'uid' => $id]);

            $remaining = (int)$db->fetchValue("SELECT COUNT(*) FROM `company_users` WHERE `user_id` = :uid", ['uid' => $id]);
            if ($remaining === 0) {
                $db->execute("DELETE FROM `users` WHERE `id` = :uid AND `is_super_admin` = 0", ['uid' => $id]);
            }

            AuditLog::log('User Deleted (Unused Account)', 'Users', $id, [
                'full_name' => $membership['full_name'],
                'email' => $membership['email']
            ]);
        });

        $this->flash('success', "Unused user \"{$membership['full_name']}\" removed successfully.");
        $this->redirect('/settings/users');
    }

    /**
     * Reset a team member's password
     */
    public function resetPassword(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $actorId = Session::getUserId();

        $membership = $this->companyUserModel->getMembership($id, $companyId);
        if (!$membership) {
            $this->flash('danger', 'User not found.');
            $this->redirect('/settings/users');
            return;
        }

        if (!empty($membership['is_super_admin']) && !Session::isSuperAdmin()) {
            $this->flash('danger', 'Cannot reset Super Admin password from tenant portal.');
            $this->redirect('/settings/users');
            return;
        }

        $newPassword = (string)$this->request->input('new_password', '');
        $confirmPassword = (string)$this->request->input('confirm_password', '');

        if (strlen($newPassword) < 6) {
            $this->flash('danger', 'New password must be at least 6 characters.');
            $this->redirect('/settings/users');
            return;
        }
        if ($confirmPassword !== '' && $newPassword !== $confirmPassword) {
            $this->flash('danger', 'New password and confirmation do not match.');
            $this->redirect('/settings/users');
            return;
        }

        $db = Database::getInstance();
        $db->execute(
            "UPDATE `users` SET `password_hash` = :hash, `password_changed_at` = NOW() WHERE `id` = :id",
            ['hash' => Security::hashPassword($newPassword), 'id' => $id]
        );

        // Revoke active sessions of the target user (keep current session if admin reset own password)
        $exceptSid = ($id === $actorId) ? session_id() : null;
        UserSessionService::revokeAllUserSessions($id, $actorId, $exceptSid);

        AuditLog::log('User Password Reset', 'Users', $id, ['target_user' => $membership['full_name']]);

        $this->flash('success', "Password updated for \"{$membership['full_name']}\". Active sessions have been revoked.");
        $this->redirect('/settings/users');
    }

    /**
     * Phase 5 & 7: Individual User Permission Overrides UI
     */
    public function permissions(int $id): void
    {
        $companyId = Session::getCompanyId();
        $membership = $this->companyUserModel->getMembership($id, $companyId);

        if (!$membership) {
            $this->flash('danger', 'User not found in this company.');
            $this->redirect('/settings/users');
            return;
        }

        $isTargetOwner = ((int)$membership['owner_user_id'] === $id) || !empty($membership['is_primary_admin']);
        $permissionGroups = $this->permissionModel->getAllGroupedByModule();
        $breakdown = PermissionService::getPermissionBreakdown($id, $companyId);

        $roleIds = $this->companyUserModel->getUserRoleIds($id, $companyId);
        $assignedRoleNames = [];
        if (!empty($roleIds)) {
            $in = implode(',', array_map('intval', $roleIds));
            $rRows = Database::getInstance()->fetchAll("SELECT `role_name` FROM `roles` WHERE `id` IN ({$in}) ORDER BY `role_name` ASC");
            $assignedRoleNames = array_column($rRows, 'role_name');
        }

        $actorPerms = array_flip(PermissionService::getUserPermissions());
        $isPrimaryOrSuper = Session::isSuperAdmin() || PermissionService::isPrimaryAdmin(Session::getUserId(), $companyId);

        $this->view('settings.users.permissions', [
            'pageTitle' => 'Individual Permissions: ' . $membership['full_name'],
            'member' => $membership,
            'isTargetOwner' => $isTargetOwner,
            'assignedRoleNames' => $assignedRoleNames,
            'permissionGroups' => $permissionGroups,
            'breakdown' => $breakdown,
            'actorPerms' => $actorPerms,
            'isPrimaryOrSuper' => $isPrimaryOrSuper,
        ]);
    }

    /**
     * Save Individual User Permission Overrides
     */
    public function savePermissions(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $actorId = Session::getUserId();

        $membership = $this->companyUserModel->getMembership($id, $companyId);
        if (!$membership) {
            $this->flash('danger', 'User not found.');
            $this->redirect('/settings/users');
            return;
        }

        $isTargetOwner = ((int)$membership['owner_user_id'] === $id) || !empty($membership['is_primary_admin']);
        if ($isTargetOwner) {
            $this->flash('warning', 'Primary Company Admin retains full administrative access and cannot have permissions overridden.');
            $this->redirect('/settings/users/permissions/' . $id);
            return;
        }

        $rawOverrides = $this->request->input('overrides', []);
        if (!is_array($rawOverrides)) {
            $rawOverrides = [];
        }

        // Prevent privilege escalation on 'allow' overrides
        $isPrimaryOrSuper = Session::isSuperAdmin() || PermissionService::isPrimaryAdmin($actorId, $companyId);
        $actorPerms = array_flip(PermissionService::getUserPermissions($actorId, $companyId));
        $permMapById = $this->permissionModel->getMapById();

        $cleanOverrides = [];
        $allowCount = 0;
        $denyCount = 0;

        foreach ($rawOverrides as $pid => $effect) {
            $pidInt = (int)$pid;
            if (!isset($permMapById[$pidInt])) {
                continue;
            }
            if ($effect === 'allow') {
                $pkey = $permMapById[$pidInt]['perm_key'];
                if ($isPrimaryOrSuper || isset($actorPerms[$pkey])) {
                    $cleanOverrides[$pidInt] = 'allow';
                    $allowCount++;
                }
            } elseif ($effect === 'deny') {
                $cleanOverrides[$pidInt] = 'deny';
                $denyCount++;
            }
        }

        $this->companyUserModel->saveUserOverrides($id, $companyId, $cleanOverrides, $actorId);
        PermissionService::clearCache($id, $companyId);

        AuditLog::log('User Permission Overrides Updated', 'RBAC', $id, [
            'target_user' => $membership['full_name'],
            'explicit_allows' => $allowCount,
            'explicit_denies' => $denyCount
        ]);

        $this->flash('success', "Individual permission overrides saved for \"{$membership['full_name']}\" ({$allowCount} allowed, {$denyCount} denied).");
        $this->redirect('/settings/users/permissions/' . $id);
    }

    /**
     * Reset all individual permission overrides for a user back to role defaults
     */
    public function resetPermissions(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();

        $membership = $this->companyUserModel->getMembership($id, $companyId);
        if (!$membership) {
            $this->flash('danger', 'User not found.');
            $this->redirect('/settings/users');
            return;
        }

        $this->companyUserModel->resetUserOverrides($id, $companyId);
        PermissionService::clearCache($id, $companyId);

        AuditLog::log('User Permission Overrides Reset', 'RBAC', $id, [
            'target_user' => $membership['full_name']
        ]);

        $this->flash('success', "All individual overrides cleared for \"{$membership['full_name']}\". Permissions now inherit strictly from assigned roles.");
        $this->redirect('/settings/users/permissions/' . $id);
    }

    /**
     * Phase 6: View Login History, Activity History & Active Sessions
     */
    public function history(int $id): void
    {
        $companyId = Session::getCompanyId();
        $membership = $this->companyUserModel->getMembership($id, $companyId);

        if (!$membership) {
            $this->flash('danger', 'User not found in this company.');
            $this->redirect('/settings/users');
            return;
        }

        $sessions = UserSessionService::getUserSessions($id, 30);
        $loginHistory = UserSessionService::getLoginHistory($id, 50);

        $db = Database::getInstance();
        $activityLogs = $db->fetchAll(
            "SELECT * FROM `audit_logs`
             WHERE `user_id` = :uid AND (`company_id` = :comp_id OR `company_id` IS NULL)
             ORDER BY `id` DESC LIMIT 80",
            ['uid' => $id, 'comp_id' => $companyId]
        );

        $this->view('settings.users.history', [
            'pageTitle' => 'Security & Activity History: ' . $membership['full_name'],
            'member' => $membership,
            'sessions' => $sessions,
            'loginHistory' => $loginHistory,
            'activityLogs' => $activityLogs,
            'currentSessionId' => session_id(),
        ]);
    }

    /**
     * Revoke a single active session
     */
    public function revokeSession(int $userId): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $actorId = Session::getUserId();

        $membership = $this->companyUserModel->getMembership($userId, $companyId);
        if (!$membership) {
            $this->flash('danger', 'User not found.');
            $this->redirect('/settings/users');
            return;
        }

        $sessionRowId = (int)$this->request->input('session_row_id', 0);
        if ($sessionRowId > 0 && UserSessionService::revokeSession($sessionRowId, $userId, $actorId)) {
            AuditLog::log('User Session Revoked', 'Users', $userId, ['session_row_id' => $sessionRowId]);
            $this->flash('success', 'Session revoked successfully.');
        } else {
            $this->flash('warning', 'Session was already inactive or not found.');
        }

        $this->redirect('/settings/users/history/' . $userId);
    }

    /**
     * Revoke all active sessions for a user
     */
    public function revokeAllSessions(int $userId): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $actorId = Session::getUserId();

        $membership = $this->companyUserModel->getMembership($userId, $companyId);
        if (!$membership) {
            $this->flash('danger', 'User not found.');
            $this->redirect('/settings/users');
            return;
        }

        $exceptSid = ($userId === $actorId) ? session_id() : null;
        $count = UserSessionService::revokeAllUserSessions($userId, $actorId, $exceptSid);
        AuditLog::log('All User Sessions Revoked', 'Users', $userId, ['revoked_count' => $count]);

        $this->flash('success', "Revoked {$count} active session(s) for \"{$membership['full_name']}\".");
        $this->redirect('/settings/users/history/' . $userId);
    }

    /**
     * Shared form renderer for Create & Edit User
     */
    private function renderUserForm(?array $membership, int $companyId, int $actorId): void
    {
        $db = Database::getInstance();
        $roles = $this->roleModel->getRolesForCompany($companyId);
        $managedCompanies = $this->companyUserModel->getAdminCompaniesForUser($actorId, Session::isSuperAdmin());
        $financialYears = $db->fetchAll(
            "SELECT `id`, `fy_name`, `start_date`, `end_date`, `is_current` FROM `financial_years` WHERE `company_id` = :comp_id ORDER BY `start_date` DESC",
            ['comp_id' => $companyId]
        );
        $customers = $db->fetchAll(
            "SELECT `id`, `name`, `mobile` FROM `customers` WHERE `company_id` = :comp_id ORDER BY `name` ASC",
            ['comp_id' => $companyId]
        );
        $reportPermissions = $db->fetchAll(
            "SELECT `perm_key`, `display_name` FROM `permissions`
             WHERE (`module` = 'reports' AND `action` LIKE 'view_%') OR (`module` = 'gst_reports' AND `action` = 'view')
             ORDER BY `sort_order` ASC"
        );

        $isEdit = $membership !== null;
        $targetUserId = $isEdit ? (int)$membership['user_id'] : 0;
        $isTargetOwner = $isEdit && (((int)$membership['owner_user_id'] === $targetUserId) || !empty($membership['is_primary_admin']));

        $assignedRoleIds = $isEdit ? $this->companyUserModel->getUserRoleIds($targetUserId, $companyId) : [ROLE_BILLING_STAFF];
        $assignedCompanyIds = $isEdit ? $this->companyUserModel->getAssignedCompanyIds($targetUserId) : [$companyId];
        $restrictions = $isEdit ? $this->companyUserModel->getUserRestrictions($targetUserId, $companyId) : [
            'record_scope' => 'all',
            'max_invoice_amount' => null,
            'max_discount_percent' => null,
            'allowed_financial_year_ids' => [],
            'allowed_customer_ids' => [],
            'allowed_report_keys' => [],
        ];

        $isPrimaryOrSuper = Session::isSuperAdmin() || PermissionService::isPrimaryAdmin($actorId, $companyId);

        $this->view('settings.users.form', [
            'pageTitle' => $isEdit ? 'Edit User: ' . $membership['full_name'] : 'Add Team User',
            'member' => $membership,
            'isTargetOwner' => $isTargetOwner,
            'roles' => $roles,
            'assignedRoleIds' => $assignedRoleIds,
            'managedCompanies' => $managedCompanies,
            'assignedCompanyIds' => $assignedCompanyIds,
            'currentCompanyId' => $companyId,
            'financialYears' => $financialYears,
            'customers' => $customers,
            'reportPermissions' => $reportPermissions,
            'restrictions' => $restrictions,
            'isPrimaryOrSuper' => $isPrimaryOrSuper,
        ]);
    }

    /**
     * Check company plan seat limits (plans.max_users)
     */
    private function checkSeatLimit(int $companyId): ?string
    {
        if (Session::isSuperAdmin()) {
            return null;
        }
        $sub = SubscriptionEngine::getCompanySubscription($companyId);
        if (!$sub) {
            return null;
        }
        $maxUsers = (int)($sub['max_users'] ?? 0);
        if ($maxUsers <= 0) {
            return null;
        }
        $activeCount = $this->companyUserModel->countActiveCompanyUsers($companyId);
        if ($activeCount >= $maxUsers) {
            $planName = $sub['plan_name'] ?? 'current';
            return "Your {$planName} plan allows up to {$maxUsers} active user(s) ({$activeCount} currently active). Please upgrade your subscription or deactivate an unused user.";
        }
        return null;
    }

    /**
     * Validate that every selected role belongs to this company (or global template) and does not escalate privileges
     */
    private function sanitizeCompanyRoleIds(array $rawRoleIds, int $companyId, int $actorId): array
    {
        $isPrimaryOrSuper = Session::isSuperAdmin() || PermissionService::isPrimaryAdmin($actorId, $companyId);
        $validIds = [];
        foreach ($rawRoleIds as $rid) {
            $ridInt = (int)$rid;
            if ($ridInt <= 0) {
                continue;
            }
            $role = $this->roleModel->findForCompany($ridInt, $companyId);
            if (!$role) {
                continue;
            }
            // Prevent non-primary admins from assigning protected Company Admin role
            if (!$isPrimaryOrSuper && (!empty($role['is_protected']) || $ridInt === ROLE_COMPANY_ADMIN)) {
                continue;
            }
            $validIds[] = $ridInt;
        }
        return array_values(array_unique($validIds));
    }

    /**
     * Ensure company access selections only include companies the actor actually administers
     */
    private function sanitizeManagedCompanyIds(mixed $rawIds, int $currentCompanyId, int $actorId): array
    {
        $managed = array_map(
            static fn($c) => (int)$c['id'],
            $this->companyUserModel->getAdminCompaniesForUser($actorId, Session::isSuperAdmin())
        );
        $requested = is_array($rawIds) ? array_map('intval', $rawIds) : [];
        $valid = array_values(array_intersect($requested, $managed));
        if (!in_array($currentCompanyId, $valid, true)) {
            array_unshift($valid, $currentCompanyId);
        }
        return array_values(array_unique($valid));
    }

    /**
     * Map role IDs when assigning a user to another managed company:
     * Global roles stay as-is; company-custom roles fall back to Billing Staff (3) in the secondary company.
     */
    private function mapRolesToCompany(array $roleIds, int $targetCompanyId): array
    {
        $db = Database::getInstance();
        $mapped = [];
        foreach ($roleIds as $rid) {
            $role = $db->fetchOne("SELECT `id`, `company_id`, `parent_template_id` FROM `roles` WHERE `id` = :id LIMIT 1", ['id' => $rid]);
            if (!$role) {
                continue;
            }
            if ($role['company_id'] === null || (int)$role['company_id'] === $targetCompanyId) {
                $mapped[] = (int)$role['id'];
            } elseif (!empty($role['parent_template_id'])) {
                $mapped[] = (int)$role['parent_template_id'];
            }
        }
        return !empty($mapped) ? array_values(array_unique($mapped)) : [ROLE_BILLING_STAFF];
    }

    private function extractRestrictionsInput(): array
    {
        return [
            'record_scope' => $this->request->input('record_scope', 'all'),
            'max_invoice_amount' => $this->request->input('max_invoice_amount'),
            'max_discount_percent' => $this->request->input('max_discount_percent'),
            'allowed_financial_year_ids' => is_array($this->request->input('allowed_financial_year_ids')) ? $this->request->input('allowed_financial_year_ids') : [],
            'allowed_customer_ids' => is_array($this->request->input('allowed_customer_ids')) ? $this->request->input('allowed_customer_ids') : [],
            'allowed_report_keys' => is_array($this->request->input('allowed_report_keys')) ? $this->request->input('allowed_report_keys') : [],
        ];
    }
}
