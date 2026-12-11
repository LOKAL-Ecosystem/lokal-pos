<?php

namespace Database\Seeders;

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AccessSeeder::class);

        // A known password must never reach a real installation.
        if (! app()->environment('local')) {
            return;
        }

        $organization = Organization::query()->first()
            ?? Organization::query()->create(['name' => 'Lokal Coffee']);

        $owner = User::query()->where('email', 'owner@lokalpos.test')->first()
            ?? User::factory()->for($organization)->create(['name' => 'Owner', 'email' => 'owner@lokalpos.test']);

        $owner->syncRoles(RoleName::Owner->value);
    }
}
