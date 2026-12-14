<?php

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Models\BranchInventory;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Sales\Models\Order;
use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

/** A small but complete run: yesterday is a whole day of trading, and today stops at the present. */
function seedDemo(): void
{
    app()->detectEnvironment(fn (): string => 'local');
    putenv('DEMO_DAYS=2');
    putenv('DEMO_SCALE=0.15');

    try {
        test()->seed(DemoSeeder::class);
    } finally {
        putenv('DEMO_DAYS');
        putenv('DEMO_SCALE');
    }
}

test('the demo seeder builds a business whose books agree, once, and only locally', function () {
    // The testing environment is not a local setup: nothing is built.
    test()->seed(DemoSeeder::class);
    expect(Branch::query()->count())->toBe(0);

    // The seeder stops trading at the present moment, so the present is pinned:
    // a Friday evening. Otherwise an early-morning run has only one day's sales.
    $evening = Carbon::parse('2026-06-19 18:00', 'Asia/Jakarta');
    Carbon::setTestNow($evening);

    seedDemo();

    // The seeder moves the clock about, then puts back what it found.
    expect(Carbon::getTestNow()?->equalTo($evening))->toBeTrue();
    expect(Branch::query()->count())->toBe(3);
    expect(Order::query()->count())->toBeGreaterThan(20);

    // Stock: what the ledger adds up to is what is on the shelf, and nothing went below zero.
    foreach (BranchInventory::query()->get() as $stock) {
        $sum = StockMovement::query()->where('branch_id', $stock->branch_id)->where('ingredient_id', $stock->ingredient_id)->get()
            ->reduce(fn (BigDecimal $total, StockMovement $move): BigDecimal => $total->plus($move->quantity), BigDecimal::of('0.000'));

        expect((string) $sum)->toBe($stock->quantity)->and(BigDecimal::of($stock->quantity)->isNegative())->toBeFalse();
    }

    // Yesterday's drawers are counted and closed; only today's may still be open.
    expect(DB::table('cash_register_sessions')->where('opened_at', '<', now('Asia/Jakarta')->startOfDay())->whereNull('closed_at')->count())->toBe(0);

    // Nothing is dated after the moment of seeding.
    expect(Order::query()->where('created_at', '>', now()->addMinute())->count())->toBe(0);
    expect(DB::table('stock_movements')->where('occurred_at', '>', now()->addMinute())->count())->toBe(0);

    // The reports read it: every sale carries its cost and the profit report answers.
    $owner = DB::table('users')->where('email', 'owner@lokalpos.test')->value('id');
    actingAs(User::query()->findOrFail($owner));
    $from = now('Asia/Jakarta')->subDay()->toDateString();
    $to = now('Asia/Jakarta')->toDateString();

    $summary = test()->getJson("/api/v1/dashboard/summary?date_from={$from}&date_to={$to}")->assertOk()->json('data');
    expect((float) $summary['net_sales'])->toBeGreaterThan(0)->and($summary['branches'])->toHaveCount(3);

    $profit = test()->getJson("/api/v1/reports/profit-loss?date_from={$from}&date_to={$to}")->assertOk()->json('data');
    expect((float) $profit['cogs'])->toBeGreaterThan(0)->and((float) $profit['gross_profit'])->toBeGreaterThan(0);

    // A second run leaves what is there alone.
    $orders = Order::query()->count();
    app()->detectEnvironment(fn (): string => 'local');
    test()->seed(DemoSeeder::class);
    expect(Branch::query()->count())->toBe(3)->and(Order::query()->count())->toBe($orders);
});
