<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;

class InstallOrganization
{
    public function __construct(private SyncAccessControl $syncAccessControl) {}

    public function __invoke(string $organizationName, string $ownerName, string $email, string $password): User
    {
        ($this->syncAccessControl)();

        return DB::transaction(function () use ($organizationName, $ownerName, $email, $password): User {
            $organization = Organization::query()->create(['name' => $organizationName]);

            $owner = new User(['name' => $ownerName, 'email' => $email, 'password' => $password]);
            $owner->organization_id = $organization->id;
            $owner->save();
            $owner->assignRole(RoleName::Owner->value);

            return $owner;
        });
    }
}
