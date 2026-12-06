<?php
namespace App\Models;

use App\Core\Model;

class Role extends Model
{
    protected string $table = 'roles';
    protected bool $tenantScoped = false;

    /**
     * Fetch all roles available to a company:
     * - Company custom roles (company_id = $companyId)
     * - Global system templates (company_id IS NULL) NOT shadowed by a company override (parent_template_id)
     */
    public function getRolesForCompany(int $companyId): array
    {
        $companyRoles = $this->db->fetchAll(
            "SELECT r.*,
                    (SELECT COUNT(DISTINCT cur.user_id)
                     FROM `company_user_roles` cur
                     JOIN `company_users` cu ON cu.company_id = cur.company_id AND cu.user_id = cur.user_id
                     WHERE cur.role_id = r.id AND cur.company_id = :comp1) as assigned_users_count,
                    (SELECT COUNT(*) FROM `role_permissions` rp WHERE rp.role_id = r.id) as permissions_count
             FROM `roles` r
             WHERE r.company_id = :comp2
             ORDER BY r.is_protected DESC, r.role_name ASC",
            ['comp1' => $companyId, 'comp2' => $companyId]
        );

        $shadowedTemplateIds = [];
        foreach ($companyRoles as $cr) {
            if (!empty($cr['parent_template_id'])) {
                $shadowedTemplateIds[(int)$cr['parent_template_id']] = true;
            }
        }

        $systemRoles = $this->db->fetchAll(
            "SELECT r.*,
                    (SELECT COUNT(DISTINCT cur.user_id)
                     FROM `company_user_roles` cur
                     JOIN `company_users` cu ON cu.company_id = cur.company_id AND cu.user_id = cur.user_id
                     WHERE cur.role_id = r.id AND cur.company_id = :comp1) as assigned_users_count,
                    (SELECT COUNT(*) FROM `role_permissions` rp WHERE rp.role_id = r.id) as permissions_count
             FROM `roles` r
             WHERE r.company_id IS NULL
             ORDER BY r.is_protected DESC, r.id ASC",
            ['comp1' => $companyId]
        );

        $merged = [];
        foreach ($systemRoles as $sr) {
            if (isset($shadowedTemplateIds[(int)$sr['id']])) {
                continue;
            }
            $merged[] = $sr;
        }
        foreach ($companyRoles as $cr) {
            $merged[] = $cr;
        }

        return $merged;
    }

    /**
     * Find a role accessible to the given company (either global template or owned by this company)
     */
    public function findForCompany(int $roleId, int $companyId): ?array
    {
        return $this->db->fetchOne(
            "SELECT * FROM `roles`
             WHERE `id` = :id AND (`company_id` IS NULL OR `company_id` = :comp_id)
             LIMIT 1",
            ['id' => $roleId, 'comp_id' => $companyId]
        );
    }

    /**
     * Get all permission IDs assigned to a role
     */
    public function getPermissionIds(int $roleId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT `permission_id` FROM `role_permissions` WHERE `role_id` = :rid",
            ['rid' => $roleId]
        );
        return array_map(static fn($r) => (int)$r['permission_id'], $rows);
    }

    /**
     * Replace role's permissions inside a transaction
     */
    public function syncPermissions(int $roleId, array $permissionIds): void
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $permissionIds), fn($v) => $v > 0)));

        $this->db->execute("DELETE FROM `role_permissions` WHERE `role_id` = :rid", ['rid' => $roleId]);

        foreach ($cleanIds as $pid) {
            $this->db->execute(
                "INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`) VALUES (:rid, :pid)",
                ['rid' => $roleId, 'pid' => $pid]
            );
        }
    }

    /**
     * Clone a global system template into a company-scoped customizable role
     * and migrate this company's assignments from the global template to the new company role.
     * This ensures editing a default role in Company A NEVER affects Company B.
     */
    public function customizeTemplateForCompany(int $templateRoleId, int $companyId, string $roleName, string $description, array $permissionIds): int
    {
        $template = $this->find($templateRoleId);
        if (!$template) {
            throw new \RuntimeException('Source role template not found.');
        }

        $slug = $template['slug'] ?: strtolower(preg_replace('/[^a-z0-9]+/i', '_', trim($roleName)));

        $this->db->execute(
            "INSERT INTO `roles` (`company_id`, `role_name`, `slug`, `description`, `is_system`, `is_protected`, `parent_template_id`)
             VALUES (:comp_id, :rname, :slug, :descr, 0, 0, :parent_id)",
            [
                'comp_id' => $companyId,
                'rname' => $roleName,
                'slug' => $slug,
                'descr' => $description,
                'parent_id' => $templateRoleId
            ]
        );
        $newRoleId = (int)$this->db->lastInsertId();

        $this->syncPermissions($newRoleId, $permissionIds);

        // Migrate existing assignments in THIS company from templateRoleId -> newRoleId
        $this->db->execute(
            "UPDATE IGNORE `company_user_roles` SET `role_id` = :new_rid WHERE `company_id` = :comp_id AND `role_id` = :old_rid",
            ['new_rid' => $newRoleId, 'comp_id' => $companyId, 'old_rid' => $templateRoleId]
        );
        $this->db->execute(
            "DELETE FROM `company_user_roles` WHERE `company_id` = :comp_id AND `role_id` = :old_rid",
            ['comp_id' => $companyId, 'old_rid' => $templateRoleId]
        );
        $this->db->execute(
            "UPDATE `company_users` SET `role_id` = :new_rid WHERE `company_id` = :comp_id AND `role_id` = :old_rid",
            ['new_rid' => $newRoleId, 'comp_id' => $companyId, 'old_rid' => $templateRoleId]
        );

        return $newRoleId;
    }

    /**
     * Duplicate an existing role (global or company-scoped) into a brand-new custom company role
     */
    public function duplicateForCompany(int $sourceRoleId, int $companyId, string $newName, ?string $newDescription = null): int
    {
        $source = $this->findForCompany($sourceRoleId, $companyId);
        if (!$source) {
            throw new \RuntimeException('Source role not found.');
        }

        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $newName), '_')) . '_' . substr(md5((string)microtime(true)), 0, 6);
        $desc = $newDescription !== null && $newDescription !== '' ? $newDescription : ($source['description'] ?? '');

        $this->db->execute(
            "INSERT INTO `roles` (`company_id`, `role_name`, `slug`, `description`, `is_system`, `is_protected`, `parent_template_id`)
             VALUES (:comp_id, :rname, :slug, :descr, 0, 0, NULL)",
            [
                'comp_id' => $companyId,
                'rname' => $newName,
                'slug' => $slug,
                'descr' => $desc
            ]
        );
        $newRoleId = (int)$this->db->lastInsertId();

        $permIds = $this->getPermissionIds($sourceRoleId);
        $this->syncPermissions($newRoleId, $permIds);

        return $newRoleId;
    }

    /**
     * Get users assigned to a role within a specific company
     */
    public function getAssignedUsers(int $roleId, int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT u.id, u.full_name, u.username, u.email, u.mobile, u.status as user_status,
                    cu.status as membership_status, cu.is_primary_admin, u.last_login_at
             FROM `company_user_roles` cur
             JOIN `company_users` cu ON cu.company_id = cur.company_id AND cu.user_id = cur.user_id
             JOIN `users` u ON u.id = cur.user_id
             WHERE cur.role_id = :rid AND cur.company_id = :comp_id
             ORDER BY u.full_name ASC",
            ['rid' => $roleId, 'comp_id' => $companyId]
        );
    }

    public function countAssignedUsers(int $roleId, int $companyId): int
    {
        return (int)$this->db->fetchValue(
            "SELECT COUNT(DISTINCT cur.user_id)
             FROM `company_user_roles` cur
             JOIN `company_users` cu ON cu.company_id = cur.company_id AND cu.user_id = cur.user_id
             WHERE cur.role_id = :rid AND cur.company_id = :comp_id",
            ['rid' => $roleId, 'comp_id' => $companyId]
        );
    }

    /**
     * Check if a role name already exists within the company
     */
    public function nameExistsInCompany(string $roleName, int $companyId, ?int $ignoreRoleId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM `roles`
                WHERE LOWER(`role_name`) = LOWER(:rname)
                  AND (`company_id` = :comp_id OR `company_id` IS NULL)";
        $params = ['rname' => trim($roleName), 'comp_id' => $companyId];

        if ($ignoreRoleId !== null) {
            $sql .= " AND `id` != :ignore_id";
            $params['ignore_id'] = $ignoreRoleId;
        }

        return (int)$this->db->fetchValue($sql, $params) > 0;
    }
}
