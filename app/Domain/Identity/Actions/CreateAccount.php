<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class CreateAccount
{
    /**
     * Nobody else ever knows the password: the new user sets it through the
     * emailed link.
     */
    public function __invoke(Employee $employee, string $email, RoleName $role): User
    {
        $user = DB::transaction(function () use ($employee, $email, $role): User {
            $user = new User(['name' => $employee->name, 'email' => $email, 'password' => Str::password(40)]);
            $user->organization_id = $employee->organization_id;
            $user->save();
            $user->assignRole($role->value);

            $employee->user()->associate($user)->save();

            Audit::record('user.created', $user, after: ['email' => $email, 'role' => $role->value], branchId: $employee->soleBranchId());

            return $user;
        });

        Password::sendResetLink(['email' => $user->email]);

        return $user->load('employee.branches', 'roles');
    }
}
