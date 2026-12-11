<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\User;

class EmployeePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::EmployeesView->value);
    }

    public function view(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::EmployeesManage->value);
    }

    public function update(User $actor, Employee $employee): bool
    {
        if (! $actor->can(Permission::EmployeesManage->value) || ! $actor->coversBranchesOf($employee)) {
            return false;
        }

        if ($actor->isOwner() || $employee->user === null) {
            return true;
        }

        $role = $employee->user->roleName();

        return $role !== null && (bool) $actor->roleName()?->canManage($role);
    }

    public function delete(User $actor, Employee $employee): bool
    {
        return $employee->user_id !== $actor->id && $this->update($actor, $employee);
    }
}
