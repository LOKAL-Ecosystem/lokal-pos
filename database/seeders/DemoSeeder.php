<?php

namespace Database\Seeders;

use App\Domain\Identity\Models\Branch;
use Database\Seeders\Demo\ApiClient;
use Database\Seeders\Demo\BackOffice;
use Database\Seeders\Demo\Clock;
use Database\Seeders\Demo\Dice;
use Database\Seeders\Demo\History;
use Database\Seeders\Demo\Setup;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * A believable business to look at and try things on: three cafés with staff,
 * a menu with recipes, suppliers, stock, customers and a month of trading that
 * includes purchases, transfers, refunds, expenses and shifts.
 *
 *     php artisan db:seed --class=DemoSeeder
 *
 * Everything goes through the application's own API, as the people who would do
 * it, with the clock set to when it would have happened, so stock, drawers,
 * loyalty points and costs are as consistent as real use leaves them. The
 * data is the same on every run. DEMO_DAYS sets how many days of trading to
 * build (default 30, about nine minutes) and DEMO_SCALE how busy they are
 * (default 1). Needs an empty database: run `migrate:fresh --seed` first.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->fail('Data demo hanya boleh dibuat di lingkungan local.');

            return;
        }

        $this->call(DatabaseSeeder::class);

        if (Branch::query()->exists()) {
            $this->fail('Sudah ada cabang di database ini. Jalankan "php artisan migrate:fresh --seed" lebih dulu, lalu seed demo.');

            return;
        }

        $days = max(1, min(120, (int) (getenv('DEMO_DAYS') ?: 30)));
        $clock = new Clock;
        $started = microtime(true);

        try {
            $api = new ApiClient(app(Kernel::class));
            $dice = new Dice(20261212);
            $first = $clock->today()->subDays($days - 1);

            $clock->travel($first->setTime(5, 30));
            $world = (new Setup($api))->build($first);

            $office = new BackOffice($api, $dice, $clock, $world);
            $history = new History($api, $dice, $clock, $world, $office, max(0.05, (float) (getenv('DEMO_SCALE') ?: 1)));
            $history->run($days);
        } finally {
            $clock->restore();
            Auth::forgetGuards();
        }

        $this->report($days, $api, $history, $office, microtime(true) - $started);
    }

    private function report(int $days, ApiClient $api, History $history, BackOffice $office, float $seconds): void
    {
        $command = $this->command;

        if ($command === null) {
            return;
        }

        $command->newLine();
        $command->info(sprintf('Data demo siap: %d hari, %d permintaan, %.0f detik.', $days, $api->calls, $seconds));
        $command->table(['Yang dibuat', 'Jumlah'], collect([...$history->stats, ...$office->stats])->map(fn (int $count, string $what): array => [$what, $count])->values()->all());

        if ($api->refused !== []) {
            $command->warn('Permintaan yang ditolak (biasanya wajar, mis. stok habis):');
            $command->table(['Permintaan', 'Jumlah', 'Pesan pertama'], collect($api->refused)->map(fn (int $count, string $key): array => [$key, $count, mb_substr($api->examples[$key], 0, 90)])->values()->all());
        }

        $command->newLine();
        $command->info('Akun (kata sandi semuanya "password"):');
        $rows = [['owner@lokalpos.test', 'Pemilik, semua cabang'], ['admin@lokalpos.test', 'Admin, semua cabang']];

        foreach (['menteng', 'kemang', 'dago'] as $key) {
            $rows[] = ["manager.{$key}@lokalpos.test", "Manajer {$key}"];
            $rows[] = ["kasir1.{$key}@lokalpos.test, kasir2.{$key}@lokalpos.test", "Kasir {$key}"];
            $rows[] = ["barista1.{$key}@lokalpos.test, barista2.{$key}@lokalpos.test", "Barista {$key}"];
        }

        $command->table(['Email', 'Peran'], $rows);
    }

    private function fail(string $message): void
    {
        if ($this->command !== null) {
            $this->command->error($message);

            return;
        }

        throw new \RuntimeException($message);
    }
}
