<?php

/*
 * Wipes and reseeds the database behind the browser tests (frontend/e2e).
 * "staffed" adds two branches, and a manager and a cashier of the first one.
 */

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) config('database.connections.'.config('database.default').'.database');

// Checked against what Laravel will really use: a cached config ignores the environment.
if (! app()->environment('local') || preg_match('/_(test|e2e)$/', $database) !== 1) {
    fwrite(STDERR, "Refusing to wipe database \"{$database}\": its name must end in _test or _e2e.\n");
    exit(1);
}

Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);

if (! file_exists(public_path('storage'))) {
    Artisan::call('storage:link');
}

if (($argv[1] ?? '') === 'staffed') {
    $organization = Organization::query()->firstOrFail();
    $menteng = Branch::factory()->for($organization)->create(['code' => 'JKT01', 'name' => 'Cabang Menteng']);
    Branch::factory()->for($organization)->create(['code' => 'BDG01', 'name' => 'Cabang Dago']);

    foreach ([['Mira Manajer', 'mira', 'manager'], ['Kiki Kasir', 'kiki', 'cashier']] as [$name, $login, $role]) {
        $user = User::factory()->for($organization)->create(['name' => $name, 'email' => "{$login}@lokalpos.test"]);
        $user->assignRole($role);
        $employee = Employee::factory()->make(['organization_id' => $organization->id, 'name' => $name]);
        $employee->user_id = $user->id;
        $employee->save();
        $employee->branches()->sync([$menteng->id]);
    }
}
