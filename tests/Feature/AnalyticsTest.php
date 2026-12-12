<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Sales\Models\Order;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

function analyticsFor($user, string $path, string $query = '')
{
    $day = businessDay();

    return actingAs($user)->getJson("/api/v1/analytics/{$path}?date_from={$day}&date_to={$day}{$query}");
}

test('a product earns what it sold for after discounts, less the cost fixed at the sale', function () {
    $shop = sold();

    $row = analyticsFor($shop['manager'], 'products')->assertOk()->assertJsonCount(1, 'data.products')->json('data.products.0');

    // Two coffees at 22,000, less the 10% order discount; 5,700 of beans and milk each.
    expect($row)->toMatchArray([
        'quantity' => 2, 'revenue' => '39600.00', 'cost' => '11400.00', 'profit' => '28200.00', 'margin' => '71.2',
    ]);
    expect($row['product'])->not->toBe('')->and($row['category'])->not->toBe('');

    // The cost is the one the sale recorded, so it agrees with the profit report.
    expect($row['cost'])->toBe(BigDecimal::of(Order::query()->firstOrFail()->cogs_total)->toScale(2)->__toString());
});

test('tax inside the price is left out of what a product earned', function () {
    $shop = shop(['tax_inclusive' => true, 'tax_on_service' => false, 'service_charge_rate' => '0', 'cash_rounding' => 0]);
    checkout($shop, sale($shop, ['discount' => null, 'expected_total' => '44000']))->assertCreated();
    $manager = staff(RoleName::Manager, $shop['organization'], $shop['a']);

    analyticsFor($manager, 'products')->assertOk()->assertJsonPath('data.products.0.revenue', '40000.00');
});

test('products and categories add up to the net sales of the sales report', function (array $branch, array $body) {
    $shop = shop($branch);
    checkout($shop, sale($shop, $body))->assertCreated();
    $manager = staff(RoleName::Manager, $shop['organization'], $shop['a']);
    $day = businessDay();

    $net = actingAs($manager)->getJson("/api/v1/dashboard/summary?date_from={$day}&date_to={$day}")->assertOk()->json('data.net_sales');

    $products = analyticsFor($manager, 'products')->assertOk()->json('data.products');
    $sum = fn (array $rows): BigDecimal => array_reduce($rows, fn (BigDecimal $total, array $row): BigDecimal => $total->plus($row['revenue']), BigDecimal::of(0));

    expect((string) $sum($products))->toBe($net);

    $categories = analyticsFor($manager, 'categories')->assertOk();
    expect((string) $sum($categories->json('data.categories')))->toBe($net)
        ->and($categories->json('data.total_revenue'))->toBe($net)
        ->and($categories->json('data.categories.0.share'))->toBe('100.0');
})->with([
    'tax on top' => [[], []],
    'tax inside the price' => [['tax_inclusive' => true, 'tax_on_service' => false, 'service_charge_rate' => '0', 'cash_rounding' => 0], ['discount' => null, 'expected_total' => '44000']],
]);

test('what was voided or not yet paid is not counted', function () {
    $shop = sold();
    $manager = $shop['manager'];

    actingAs($manager);
    reverse($shop, ['type' => 'void', 'items' => [['order_item_id' => $shop['order']['items'][0]['id'], 'restock' => false]]])->assertCreated();
    openBill($shop);

    analyticsFor($manager, 'products')->assertOk()->assertJsonCount(0, 'data.products');
    analyticsFor($manager, 'categories')->assertOk()->assertJsonCount(0, 'data.categories')->assertJsonPath('data.total_revenue', '0.00');
});

test('branches are compared on the sales and profit reports figures, and on growth', function () {
    $shop = sold();
    $manager = $shop['manager'];
    $day = businessDay();

    $row = analyticsFor($manager, 'branches')->assertOk()->assertJsonCount(1, 'data.branches')->json('data.branches.0');
    $profit = actingAs($manager)->getJson("/api/v1/reports/profit-loss?date_from={$day}&date_to={$day}")->json('data');

    expect($row)->toMatchArray([
        'name' => $shop['a']->name, 'orders' => 1, 'net_sales' => '39600.00', 'average_order' => '39600.00',
        'cogs' => $profit['cogs'], 'gross_profit' => $profit['gross_profit'], 'gross_margin' => $profit['gross_margin'],
        'previous_net_sales' => '0.00', 'growth' => null,
    ]);

    // Moved to yesterday, the sale is the earlier period and today has nothing.
    DB::table('orders')->update(['business_date' => now('Asia/Jakarta')->subDay()->toDateString()]);

    analyticsFor($manager, 'branches')->assertOk()
        ->assertJsonPath('data.branches.0.net_sales', '0.00')
        ->assertJsonPath('data.branches.0.previous_net_sales', '39600.00')
        ->assertJsonPath('data.branches.0.growth', '-100.0');
});

test('analytics follow the report permission and the branches the user may see', function () {
    $shop = sold();
    $day = businessDay();

    foreach (['products', 'categories', 'branches'] as $path) {
        actingAs($shop['cashier'])->getJson("/api/v1/analytics/{$path}?date_from={$day}&date_to={$day}")->assertForbidden();
    }

    // A manager elsewhere sees their own branch, and nothing of branch A, even when asking for it.
    $elsewhere = staff(RoleName::Manager, $shop['organization'], $shop['b']);

    analyticsFor($elsewhere, 'products', "&branch_ids[]={$shop['a']->id}")->assertOk()->assertJsonCount(0, 'data.products');
    analyticsFor($elsewhere, 'branches', "&branch_ids[]={$shop['a']->id}")->assertOk()->assertJsonCount(0, 'data.branches');
    analyticsFor($elsewhere, 'branches')->assertOk()->assertJsonCount(1, 'data.branches')
        ->assertJsonPath('data.branches.0.name', $shop['b']->name)->assertJsonPath('data.branches.0.orders', 0);

    actingAs($shop['manager']);
    getJson('/api/v1/analytics/products?date_from=2020-01-01&date_to=2025-01-01')->assertStatus(422);
});

test('the analytics reports export like the other reports', function (string $type, string $title) {
    $shop = sold();
    $day = businessDay();

    $csv = actingAs($shop['owner'])->get("/api/v1/reports/{$type}/export?format=csv&date_from={$day}&date_to={$day}")->assertOk()->getContent();
    $rows = csvRows($csv);

    expect($rows[0])->toBe([$title]);
    expect(collect($rows)->flatten()->contains('39600.00'))->toBeTrue();

    foreach (['xlsx', 'pdf'] as $format) {
        actingAs($shop['owner'])->get("/api/v1/reports/{$type}/export?format={$format}&date_from={$day}&date_to={$day}")->assertOk();
    }
})->with([
    ['product-margin', 'Margin per produk'],
    ['category-margin', 'Margin per kategori'],
    ['branch-comparison', 'Perbandingan cabang'],
]);
