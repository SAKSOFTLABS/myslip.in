<?php
namespace App\Models;

use App\Core\Model;

class Permission extends Model
{
    protected string $table = 'permissions';
    protected bool $tenantScoped = false;

    /**
     * Fetch all permissions sorted by sort_order
     */
    public function getAllFlat(): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM `permissions` ORDER BY `sort_order` ASC, `id` ASC"
        );
    }

    /**
     * Fetch all permissions grouped dynamically by module for the Permission Configurator UI
     */
    public function getAllGroupedByModule(): array
    {
        $rows = $this->getAllFlat();
        $groups = [];

        foreach ($rows as $row) {
            $mod = $row['module'];
            if (!isset($groups[$mod])) {
                $groups[$mod] = [
                    'module' => $mod,
                    'label' => $row['module_label'] ?: ucwords(str_replace('_', ' ', $mod)),
                    'permissions' => []
                ];
            }
            $groups[$mod]['permissions'][] = $row;
        }

        return $groups;
    }

    /**
     * Map perm_key => permission row
     */
    public function getMapByKey(): array
    {
        $map = [];
        foreach ($this->getAllFlat() as $row) {
            $key = $row['perm_key'] ?: ($row['module'] . '.' . $row['action']);
            $map[$key] = $row;
        }
        return $map;
    }

    /**
     * Map id => permission row
     */
    public function getMapById(): array
    {
        $map = [];
        foreach ($this->getAllFlat() as $row) {
            $map[(int)$row['id']] = $row;
        }
        return $map;
    }
}
