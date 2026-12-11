<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

class UpdateAccount
{
    public function __invoke(User $user, string $email, RoleName $role): User
    {
        return DB::transaction(function () use ($user, $email, $role): User {
            $before = ['email' => $user->email, 'role' => $user->roleName()?->value];
            $after = ['email' => $email, 'role' => $role->value];

            if ($before !== $after) {
                $user->update(['email' => $email]);
                $user->syncRoles($role->value);

                Audit::record('user.updated', $user, $before, $after, $user->employee?->soleBranchId());
            }

            return $user->load('employee.branches', 'roles');
        });
    }
}
