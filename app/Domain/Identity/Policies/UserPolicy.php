<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::UsersManage->value);
    }

    public function view(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    /**
     * Nobody changes their own role or status here, which also guarantees
     * that at least one active owner always remains.
     */
    public function update(User $actor, User $target): bool
    {
        if (! $this->viewAny($actor) || $actor->is($target)) {
            return false;
        }

        if ($actor->isOwner()) {
            return true;
        }

        $role = $target->roleName();

        return $role !== null
            && (bool) $actor->roleName()?->canManage($role)
            && $target->employee !== null
            && $actor->coversBranchesOf($target->employee);
    }
}
