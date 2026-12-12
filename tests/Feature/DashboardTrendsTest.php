<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Sales\Models\Order;
use Brick\Math\BigDecimal;

use function Pest\Laravel\actingAs;

function trendFor($user, string $path, string $query = '', int $daysBack = 2)
{
    $from = now('Asia/Jakarta')->subDays($daysBack)->toDateString();
    $to = businessDay();

    return actingAs($user)->getJson("/api/v1/dashboard/{$path}?date_from={$from}&date_to={$to}{$query}");
}

test('the daily trend has every day, and adds up to the summary', function () {
    $shop = sold();
    $manager = $shop['manager'];

    openCash($manager, register($shop['a'], 'Kasir 2'), '100000');
    reverse($shop, cashBack($shop, 1))->assertCreated();

    $days = trendFor($manager, 'sales-trend')->assertOk()->assertJsonCount(3, 'data.days')->json('data.days');

    expect($days[0]['net_sales'])->toBe('0.00')->and($days[0]['orders'])->toBe(0);
    expect($days[2]['date'])->toBe(businessDay())->and($days[2]['orders'])->toBe(1);

    $summary = actingAs($manager)->getJson('/api/v1/dashboard/summary?date_from='.$days[0]['date'].'&date_to='.businessDay())->assertOk()->json('data');
    $total = array_reduce($days, fn (BigDecimal $sum, array $day): BigDecimal => $sum->plus($day['net_sales']), BigDecimal::of(0));

    // The refund came off the day it was made, so the day is lower than the sale alone.
    expect((string) $total->toScale(2))->toBe($summary['net_sales']);
    expect(BigDecimal::of($days[2]['net_sales'])->isLessThan('39600'))->toBeTrue();
});

test('peak hours put the sale in the hour it was paid, by the business clock', function () {
    $shop = sold();
    $hour = Order::query()->firstOrFail()->paid_at->setTimezone('Asia/Jakarta')->hour;

    $hours = trendFor($shop['manager'], 'peak-hours')->assertOk()->assertJsonCount(24, 'data.hours')->json('data.hours');

    expect($hours[$hour]['orders'])->toBe(1)->and($hours[$hour]['collected'])->toBe('45700.00');
    expect(array_sum(array_column($hours, 'orders')))->toBe(1);
});

test('a voided sale is in neither, and the trend is for those who see reports', function () {
    $shop = sold();
    $elsewhere = staff(RoleName::Manager, $shop['organization'], $shop['b']);

    trendFor($shop['cashier'], 'sales-trend')->assertForbidden();
    trendFor($shop['cashier'], 'peak-hours')->assertForbidden();
    // Another branch's manager sees only their own branch, however it is asked.
    trendFor($elsewhere, 'sales-trend', "&branch_ids[]={$shop['a']->id}")->assertOk()->assertJsonPath('data.days.2.orders', 0);
    trendFor($shop['owner'], 'sales-trend')->assertOk()->assertJsonPath('data.days.2.orders', 1);

    $item = $shop['order']['items'][0]['id'];
    actingAs($shop['manager']);
    reverse($shop, ['type' => 'void', 'items' => [['order_item_id' => $item, 'restock' => false]]])->assertCreated();

    trendFor($shop['owner'], 'sales-trend')->assertOk()->assertJsonPath('data.days.2.orders', 0)->assertJsonPath('data.days.2.net_sales', '0.00');
    trendFor($shop['owner'], 'peak-hours')->assertOk()->assertJsonPath('data.hours.0.orders', 0);
    actingAs($shop['owner'])->getJson('/api/v1/dashboard/sales-trend?date_from=2026-02-01&date_to=2026-01-01')->assertUnprocessable();
});
