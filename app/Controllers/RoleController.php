<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Role;
use App\Models\Permission;
use App\Models\CompanyUser;
use App\Models\AuditLog;
use App\Services\PermissionService;

class RoleController extends Controller
{
    private Role $roleModel;
    private Permission $permissionModel;
    private CompanyUser $companyUserModel;

    public function __construct()
    {
        parent::__construct();
        $this->roleModel = new Role();
        $this->permissionModel = new Permission();
        $this->companyUserModel = new CompanyUser();
    }

    /**
     * List all available roles (system templates + company custom roles)
     */
    public function index(): void
    {
        $companyId = Session::getCompanyId();
        $roles = $this->roleModel->getRolesForCompany($companyId);
        $totalPermissions = (int)Database::getInstance()->fetchValue("SELECT COUNT(*) FROM `permissions`");

        $this->view('settings.roles.index', [
            'pageTitle' => 'Roles & Permissions Management',
            'roles' => $roles,
            'totalPermissions' => $totalPermissions,
        ]);
    }

    /**
     * Show Create Custom Role form with dynamic permission configurator
     */
    public function create(): void
    {
        $permissionGroups = $this->permissionModel->getAllGroupedByModule();
        $actorPerms = PermissionService::getUserPermissions();
        $isPrimaryOrSuper = Session::isSuperAdmin() || PermissionService::isPrimaryAdmin(Session::getUserId(), Session::getCompanyId());

        $this->view('settings.roles.form', [
            'pageTitle' => 'Create Custom Role',
            'role' => null,
            'selectedPermissionIds' => [],
            'permissionGroups' => $permissionGroups,
            'isReadOnly' => false,
            'actorPerms' => array_flip($actorPerms),
            'isPrimaryOrSuper' => $isPrimaryOrSuper,
        ]);
    }

    /**
     * Persist new custom role
     */
    public function store(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $actorId = Session::getUserId();

        $roleName = trim((string)$this->request->input('role_name', ''));
        $description = trim((string)$this->request->input('description', ''));
        $permIds = $this->request->input('permissions', []);
        if (!is_array($permIds)) {
            $permIds = [];
        }

        if ($roleName === '' || mb_strlen($roleName) > 50) {
            $this->flash('danger', 'Role name is required and must be 50 characters or fewer.');
            $this->redirect('/settings/roles/create');
            return;
        }

        if ($this->roleModel->nameExistsInCompany($roleName, $companyId)) {
            $this->flash('danger', "A role named \"{$roleName}\" already exists.");
            $this->redirect('/settings/roles/create');
            return;
        }

        $safePermIds = $this->filterPrivilegeEscalation($permIds, $actorId, $companyId);
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $roleName), '_')) . '_' . substr(md5((string)microtime(true)), 0, 5);

        $db = Database::getInstance();
        $newRoleId = 0;

        $db->transaction(function (Database $db) use ($companyId, $roleName, $slug, $description, $safePermIds, &$newRoleId) {
            $db->execute(
                "INSERT INTO `roles` (`company_id`, `role_name`, `slug`, `description`, `is_system`, `is_protected`, `parent_template_id`)
                 VALUES (:comp_id, :rname, :slug, :descr, 0, 0, NULL)",
                [
                    'comp_id' => $companyId,
                    'rname' => $roleName,
                    'slug' => $slug,
                    'descr' => $description !== '' ? $description : null
                ]
            );
            $newRoleId = (int)$db->lastInsertId();
            $this->roleModel->syncPermissions($newRoleId, $safePermIds);

            AuditLog::log('Role Created', 'RBAC', $newRoleId, [
                'role_name' => $roleName,
                'permissions_count' => count($safePermIds)
            ]);
        });

        $this->flash('success', "Custom role \"{$roleName}\" created with " . count($safePermIds) . " permissions.");
        $this->redirect('/settings/roles');
    }

    /**
     * Show Edit Role form with dynamic permission configurator
     */
    public function edit(int $id): void
    {
        $companyId = Session::getCompanyId();
        $role = $this->roleModel->findForCompany($id, $companyId);

        if (!$role) {
            $this->flash('danger', 'Role not found or access denied.');
            $this->redirect('/settings/roles');
            return;
        }

        $permissionGroups = $this->permissionModel->getAllGroupedByModule();
        $selectedPermissionIds = $this->roleModel->getPermissionIds($id);
        $isReadOnly = !empty($role['is_protected']) || (int)$role['id'] === ROLE_COMPANY_ADMIN;
        $actorPerms = PermissionService::getUserPermissions();
        $isPrimaryOrSuper = Session::isSuperAdmin() || PermissionService::isPrimaryAdmin(Session::getUserId(), $companyId);

        $this->view('settings.roles.form', [
            'pageTitle' => ($isReadOnly ? 'View Role: ' : 'Edit Role: ') . $role['role_name'],
            'role' => $role,
            'selectedPermissionIds' => $selectedPermissionIds,
            'permissionGroups' => $permissionGroups,
            'isReadOnly' => $isReadOnly,
            'actorPerms' => array_flip($actorPerms),
            'isPrimaryOrSuper' => $isPrimaryOrSuper,
        ]);
    }

    /**
     * Update role details & permissions (auto-clones customizable global templates to company scope)
     */
    public function update(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $actorId = Session::getUserId();

        $role = $this->roleModel->findForCompany($id, $companyId);
        if (!$role) {
            $this->flash('danger', 'Role not found.');
            $this->redirect('/settings/roles');
            return;
        }

        if (!empty($role['is_protected']) || (int)$role['id'] === ROLE_COMPANY_ADMIN) {
            $this->flash('warning', 'The protected Company Admin role cannot be modified. Duplicate it to create a custom administrative variant.');
            $this->redirect('/settings/roles');
            return;
        }

        $roleName = trim((string)$this->request->input('role_name', $role['role_name']));
        $description = trim((string)$this->request->input('description', ''));
        $permIds = $this->request->input('permissions', []);
        if (!is_array($permIds)) {
            $permIds = [];
        }

        if ($roleName === '' || mb_strlen($roleName) > 50) {
            $this->flash('danger', 'Role name is required and must be 50 characters or fewer.');
            $this->redirect('/settings/roles/edit/' . $id);
            return;
        }

        $safePermIds = $this->filterPrivilegeEscalation($permIds, $actorId, $companyId);
        $db = Database::getInstance();

        if ($role['company_id'] === null) {
            // Customizing a global default template -> clone into a company-scoped override so other companies are unaffected!
            $db->transaction(function (Database $db) use ($id, $companyId, $roleName, $description, $safePermIds) {
                $newId = $this->roleModel->customizeTemplateForCompany($id, $companyId, $roleName, $description, $safePermIds);
                $this->companyUserModel->bumpPermissionVersionForRole($newId, $companyId);
                AuditLog::log('Default Role Template Customized', 'RBAC', $newId, [
                    'template_id' => $id,
                    'role_name' => $roleName,
                    'permissions_count' => count($safePermIds)
                ]);
            });
            PermissionService::clearCache();
            $this->flash('success', "Role \"{$roleName}\" customized for your company with " . count($safePermIds) . " permissions.");
            $this->redirect('/settings/roles');
            return;
        }

        // Updating an existing company-scoped role
        if ((int)$role['company_id'] !== $companyId) {
            $this->flash('danger', 'Access denied.');
            $this->redirect('/settings/roles');
            return;
        }

        if ($this->roleModel->nameExistsInCompany($roleName, $companyId, $id)) {
            $this->flash('danger', "Another role named \"{$roleName}\" already exists.");
            $this->redirect('/settings/roles/edit/' . $id);
            return;
        }

        $db->transaction(function (Database $db) use ($id, $companyId, $roleName, $description, $safePermIds) {
            $db->execute(
                "UPDATE `roles` SET `role_name` = :rname, `description` = :descr WHERE `id` = :id AND `company_id` = :comp_id",
                [
                    'rname' => $roleName,
                    'descr' => $description !== '' ? $description : null,
                    'id' => $id,
                    'comp_id' => $companyId
                ]
            );
            $this->roleModel->syncPermissions($id, $safePermIds);
            $this->companyUserModel->bumpPermissionVersionForRole($id, $companyId);

            AuditLog::log('Role Updated', 'RBAC', $id, [
                'role_name' => $roleName,
                'permissions_count' => count($safePermIds)
            ]);
        });

        PermissionService::clearCache();
        $this->flash('success', "Role \"{$roleName}\" updated (" . count($safePermIds) . " permissions). Active sessions updated automatically.");
        $this->redirect('/settings/roles');
    }

    /**
     * Duplicate an existing role into a new custom company role
     */
    public function duplicate(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $source = $this->roleModel->findForCompany($id, $companyId);

        if (!$source) {
            $this->flash('danger', 'Source role not found.');
            $this->redirect('/settings/roles');
            return;
        }

        $requestedName = trim((string)$this->request->input('new_role_name', ''));
        $newName = $requestedName !== '' ? $requestedName : ($source['role_name'] . ' (Copy)');

        $suffix = 2;
        $baseName = $newName;
        while ($this->roleModel->nameExistsInCompany($newName, $companyId)) {
            $newName = mb_substr($baseName, 0, 42) . " ({$suffix})";
            $suffix++;
        }

        $newId = $this->roleModel->duplicateForCompany($id, $companyId, $newName);
        AuditLog::log('Role Duplicated', 'RBAC', $newId, [
            'source_role_id' => $id,
            'source_role_name' => $source['role_name'],
            'new_role_name' => $newName
        ]);

        $this->flash('success', "Role duplicated as \"{$newName}\". You can now customize its permissions.");
        $this->redirect('/settings/roles/edit/' . $newId);
    }

    /**
     * Delete an unused custom company role
     */
    public function delete(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $role = $this->roleModel->findForCompany($id, $companyId);

        if (!$role) {
            $this->flash('danger', 'Role not found.');
            $this->redirect('/settings/roles');
            return;
        }

        if (!empty($role['is_protected']) || !empty($role['is_system']) || $role['company_id'] === null) {
            $this->flash('danger', 'System and default template roles cannot be deleted.');
            $this->redirect('/settings/roles');
            return;
        }

        if ((int)$role['company_id'] !== $companyId) {
            $this->flash('danger', 'Access denied.');
            $this->redirect('/settings/roles');
            return;
        }

        $assignedCount = $this->roleModel->countAssignedUsers($id, $companyId);
        if ($assignedCount > 0) {
            $this->flash('danger', "Cannot delete role \"{$role['role_name']}\" because {$assignedCount} user(s) are currently assigned to it. Reassign those users first.");
            $this->redirect('/settings/roles');
            return;
        }

        $db = Database::getInstance();
        $db->execute("DELETE FROM `roles` WHERE `id` = :id AND `company_id` = :comp_id", ['id' => $id, 'comp_id' => $companyId]);
        AuditLog::log('Role Deleted', 'RBAC', $id, ['role_name' => $role['role_name']]);

        $this->flash('success', "Custom role \"{$role['role_name']}\" deleted successfully.");
        $this->redirect('/settings/roles');
    }

    /**
     * JSON endpoint: return users assigned to a role within this company
     */
    public function assignedUsers(int $id): void
    {
        $companyId = Session::getCompanyId();
        $role = $this->roleModel->findForCompany($id, $companyId);

        if (!$role) {
            $this->jsonError('Role not found.', [], 404);
            return;
        }

        $users = $this->roleModel->getAssignedUsers($id, $companyId);
        $this->jsonSuccess('Assigned users loaded.', [
            'role' => [
                'id' => (int)$role['id'],
                'role_name' => $role['role_name'],
                'description' => $role['description']
            ],
            'users' => $users
        ]);
    }

    /**
     * Prevent privilege escalation: non-primary admins cannot assign permissions they don't possess
     */
    private function filterPrivilegeEscalation(array $permIds, int $actorId, int $companyId): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $permIds), fn($v) => $v > 0)));
        if (Session::isSuperAdmin() || PermissionService::isPrimaryAdmin($actorId, $companyId)) {
            return $cleanIds;
        }

        $permMapById = $this->permissionModel->getMapById();
        $actorAllowedKeys = array_flip(PermissionService::getUserPermissions($actorId, $companyId));

        $filtered = [];
        foreach ($cleanIds as $pid) {
            if (!isset($permMapById[$pid])) {
                continue;
            }
            $key = $permMapById[$pid]['perm_key'];
            if (isset($actorAllowedKeys[$key])) {
                $filtered[] = $pid;
            }
        }
        return $filtered;
    }
}
