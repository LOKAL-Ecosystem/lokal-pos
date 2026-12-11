<?php

namespace App\Console\Commands;

use App\Domain\Identity\Actions\SyncAccessControl;
use Illuminate\Console\Command;

class SyncAccessCommand extends Command
{
    protected $signature = 'access:sync';

    protected $description = 'Create missing roles and permissions (run on every deployment)';

    public function handle(SyncAccessControl $sync): int
    {
        $sync();
        $this->info('Roles and permissions are up to date.');

        return self::SUCCESS;
    }
}
