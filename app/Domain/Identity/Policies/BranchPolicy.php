<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;

class BranchPolicy
{
    public function create(User $actor): bool
    {
        return $actor->can(Permission::BranchesCreate->value);
    }

    public function update(User $actor, Branch $branch): bool
    {
        return $actor->can(Permission::BranchesUpdate->value)
            && Branch::query()->visibleTo($actor)->whereKey($branch->getKey())->exists();
    }
}
