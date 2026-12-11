<?php

namespace App\Domain\Identity\Actions;

use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class UpdateRolePermissions
{
    /**
     * @param  list<string>  $permissions
     */
    public function __invoke(Role $role, array $permissions): Role
    {
        return DB::transaction(function () use ($role, $permissions): Role {
            $before = $role->permissions->pluck('name')->sort()->values()->all();
            $role->syncPermissions($permissions);
            $after = collect($permissions)->sort()->values()->all();

            if ($before !== $after) {
                Audit::record('role.permissions_updated', $role, ['permissions' => $before], ['permissions' => $after]);
            }

            return $role->load('permissions');
        });
    }
}
