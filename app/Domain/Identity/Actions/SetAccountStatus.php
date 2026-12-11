<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SetAccountStatus
{
    public function __invoke(User $user, bool $active): User
    {
        return DB::transaction(function () use ($user, $active): User {
            if ($user->is_active === $active) {
                return $user;
            }

            $user->is_active = $active;

            if (! $active) {
                // Ends "remember me" logins and open sessions right away.
                $user->setRememberToken(Str::random(60));

                if (config('session.driver') === 'database') {
                    DB::table(config()->string('session.table'))->where('user_id', $user->id)->delete();
                }
            }

            $user->save();

            Audit::record($active ? 'user.activated' : 'user.deactivated', $user, branchId: $user->employee?->soleBranchId());

            return $user;
        });
    }
}
