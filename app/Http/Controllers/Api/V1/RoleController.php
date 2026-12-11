<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Actions\UpdateRolePermissions;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RolePermissionsRequest;
use App\Http\Requests\Api\V1\StoreUserRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->can(Permission::UsersManage->value) || $actor->can(Permission::RolesManage->value), 403);

        $assignable = StoreUserRequest::assignableRoles($actor);
        $roles = Role::query()->with('permissions')->get()->keyBy('name');

        return response()->json([
            'data' => array_map(fn (RoleName $name): array => [
                'name' => $name->value,
                'label' => $name->label(),
                'assignable' => in_array($name->value, $assignable, true),
                'permissions' => $roles->get($name->value)?->permissions->pluck('name')->sort()->values() ?? [],
            ], RoleName::cases()),
            'permissions' => array_map(fn (Permission $permission): array => [
                'name' => $permission->value,
                'label' => $permission->label(),
                'owner_only' => $permission->isOwnerOnly(),
            ], Permission::cases()),
        ]);
    }

    public function update(RolePermissionsRequest $request, string $role, UpdateRolePermissions $update): JsonResponse
    {
        // The owner role always holds everything and cannot be edited.
        $name = RoleName::tryFrom($role);
        abort_if($name === null, 404);
        abort_if($name === RoleName::Owner, 403);

        $updated = $update(
            Role::query()->where('name', $name->value)->where('guard_name', 'web')->firstOrFail(),
            array_values((array) $request->validated('permissions')),
        );

        return response()->json(['data' => [
            'name' => $name->value,
            'permissions' => $updated->permissions->pluck('name')->sort()->values(),
        ]]);
    }
}
