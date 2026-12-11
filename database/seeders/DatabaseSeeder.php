<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // A known password must never reach a real installation.
        if (! app()->environment('local')) {
            return;
        }

        User::query()->where('email', 'owner@lokalpos.test')->exists()
            || User::factory()->create([
                'name' => 'Owner',
                'email' => 'owner@lokalpos.test',
            ]);
    }
}
