<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates missing roles and permissions. Safe to repeat: defaults are granted
 * only when a role or permission is new, so the owner's changes survive.
 */
class SyncAccessControl
{
    public function __invoke(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $roles = [];

        foreach (RoleName::cases() as $name) {
            $roles[$name->value] = Role::findOrCreate($name->value, 'web');
        }

        foreach (Permission::cases() as $permission) {
            $model = PermissionModel::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);

            foreach ($permission->defaultRoles() as $role) {
                if ($model->wasRecentlyCreated || $roles[$role->value]->wasRecentlyCreated || $role === RoleName::Owner) {
                    $roles[$role->value]->givePermissionTo($model);
                }
            }
        }

        $registrar->forgetCachedPermissions();
    }
}
