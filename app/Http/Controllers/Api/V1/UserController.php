<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Actions\CreateAccount;
use App\Domain\Identity\Actions\SetAccountStatus;
use App\Domain\Identity\Actions\UpdateAccount;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUserRequest;
use App\Http\Requests\Api\V1\UpdateUserRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);
        $search = $request->string('search')->trim()->value();
        $branchId = $request->integer('branch_id');

        return UserResource::collection(
            User::query()
                ->visibleTo($this->actor($request))
                ->with('roles', 'employee')
                ->when($search !== '', fn ($query) => $query->whereAny(['name', 'email'], 'like', "%{$search}%"))
                ->when($branchId > 0, fn ($query) => $query->whereRelation('employee.branches', 'branches.id', $branchId))
                ->orderBy('name')
                ->paginate($this->perPage($request)),
        );
    }

    public function store(StoreUserRequest $request, CreateAccount $create): UserResource
    {
        return new UserResource($create(
            Employee::query()->findOrFail($request->integer('employee_id')),
            $request->string('email')->value(),
            RoleName::from($request->string('role')->value()),
        ));
    }

    public function show(User $user): UserResource
    {
        Gate::authorize('view', $user);

        return new UserResource($user);
    }

    public function update(UpdateUserRequest $request, User $user, UpdateAccount $update): UserResource
    {
        return new UserResource($update(
            $user,
            $request->string('email')->value(),
            RoleName::from($request->string('role')->value()),
        ));
    }

    public function activate(User $user, SetAccountStatus $setStatus): UserResource
    {
        Gate::authorize('update', $user);

        return new UserResource($setStatus($user, true));
    }

    public function deactivate(User $user, SetAccountStatus $setStatus): UserResource
    {
        Gate::authorize('update', $user);

        return new UserResource($setStatus($user, false));
    }
}
