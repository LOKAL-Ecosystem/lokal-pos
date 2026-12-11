<?php

namespace Database\Seeders;

use App\Domain\Identity\Actions\SyncAccessControl;
use Illuminate\Database\Seeder;

class AccessSeeder extends Seeder
{
    public function run(SyncAccessControl $sync): void
    {
        $sync();
    }
}
