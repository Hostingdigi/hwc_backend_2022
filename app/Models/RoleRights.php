<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A role for back-office admins (admins.priority = role_rights.id; priority 0 = super admin, no role).
 * rights is a comma list: a module id gives the page ("20"), "<module>_<action>" the action ("20_Edit").
 *
 * The form lists the modules table (modules()): groups have parent_id 0, each module lists its actions
 * in its rights column ("Add,Edit,Delete").
 */
class RoleRights extends Model
{
    protected $table = 'role_rights';

    /**
     * Menu group => [module id => [name, actions]], from the modules table in one query
     * (once per request).
     */
    public static function modules(): array
    {
        return once(function () {
            $rows = Modules::orderBy('id')->get(['id', 'module_name', 'parent_id', 'rights']);
            $groups = $rows->where('parent_id', 0)->pluck('module_name', 'id');

            $modules = array_fill_keys($groups->all(), []);
            foreach ($rows->where('parent_id', '>', 0) as $row) {
                $actions = array_values(array_filter(array_map('trim', explode(',', (string) $row->rights)), 'strlen'));
                $modules[$groups[$row->parent_id] ?? 'Other'][(int) $row->id] = [$row->module_name, $actions];
            }

            return array_filter($modules);
        });
    }

    /** Module ids (not groups) */
    public static function moduleIds(): array
    {
        return array_map('strval', array_merge(...array_map('array_keys', array_values(self::modules())) ?: [[]]));
    }

    /** Every right a role can be given, in the form's order. */
    public static function allRights(): array
    {
        $rights = [];
        foreach (self::modules() as $modules) {
            foreach ($modules as $id => [, $actions]) {
                $rights[] = (string) $id;
                foreach ($actions as $action) {
                    $rights[] = $id . '_' . $action;
                }
            }
        }

        return $rights;
    }

    /** The role's rights as a list (no empty entries, no repeats). */
    public function rightsList(): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $this->rights)), 'strlen')));
    }
}
