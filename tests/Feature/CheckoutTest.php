<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Pricing\PriceCalculator;
use App\Support\Audit\ActivityLog;
use Brick\Math\BigDecimal;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * Branch A with tax 10% on service 5% and Rp100 cash rounding, a coffee made of
 * 18 g beans and 150 ml milk, stock for it, and a cashier with an open drawer.
 *
 * @param  array<string, mixed>  $branch
 * @return array<string, mixed>
 */
function shop(array $branch = [], string $beansIn = '1000'): array
{
    $business = business();
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = $business;
    $a->update(['tax_rate' => '10', 'service_charge_rate' => '5', 'tax_on_service' => true, 'cash_rounding' => 100, 'cashier_discount_limit' => '10', ...$branch]);

    [$beans, $milk] = [ingredient($org), ingredient($org, 'Susu segar', 'ml')];
    // 150 per g, 20 per ml.
    enter($owner, $a, 'manual_in', [
        line($beans, $beansIn, 'g', (string) ((int) $beansIn * 150)),
        line($milk, '5000', 'ml', '100000'),
    ])->assertCreated();

    $group = actingAs($owner)->postJson('/api/v1/modifier-groups', [
        'name' => 'Tambahan', 'min_select' => 0, 'max_select' => 1,
        'modifiers' => [['name' => 'Extra shot', 'price' => '5000', 'is_active' => true]],
    ])->json('data');
    $product = actingAs($owner)->postJson('/api/v1/products', productPayload(category($org), ['modifier_group_ids' => [$group['id']]]))->json('data');
    $variant = $product['variants'][0]['id'];
    $shot = $group['modifiers'][0]['id'];

    actingAs($owner)->putJson("/api/v1/variants/{$variant}/recipe", ['items' => [
        used($beans->id, '18', 'g'), used($milk->id, '150', 'ml'),
    ]])->assertNoContent();
    actingAs($owner)->putJson("/api/v1/modifiers/{$shot}/recipe", ['items' => [used($beans->id, '9', 'g')]])->assertNoContent();

    $cashier = staff(RoleName::Cashier, $org, $a);
    $session = openCash($cashier, register($a), '200000');

    return [...$business, ...compact('beans', 'milk', 'product', 'variant', 'shot', 'cashier', 'session')];
}

function ordersUrl(int $branch, string $path = ''): string
{
    return "/api/v1/branches/{$branch}/orders{$path}";
}

/**
 * Two coffees, 10% off, dine in, all in cash.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function sale(array $shop, array $overrides = []): array
{
    return [
        'uuid' => (string) Str::uuid(),
        'type' => 'dine_in',
        'items' => [['variant_id' => $shop['variant'], 'quantity' => 2]],
        'discount' => ['type' => 'percent', 'value' => '10'],
        'expected_total' => '45738',
        'payments' => [['method' => 'cash', 'tendered' => '50000']],
        ...$overrides,
    ];
}

/** @param array<string, mixed> $body */
function checkout(array $shop, array $body, ?string $key = null)
{
    return postJson(ordersUrl($shop['a']->id), $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
}

test('a cash sale settles the money, the stock and the receipt together', function () {
    $shop = shop();

    $order = checkout($shop, sale($shop))->assertCreated()
        ->assertJsonPath('data.gross_amount', '44000.00')
        ->assertJsonPath('data.order_discount', '4400.00')
        ->assertJsonPath('data.service_charge', '1980.00')
        ->assertJsonPath('data.tax_amount', '4158.00')
        ->assertJsonPath('data.rounding', '-38.00')
        ->assertJsonPath('data.total', '45700.00')
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.payments.0.amount', '45700.00')
        ->assertJsonPath('data.payments.0.change', '4300.00')
        ->assertJsonPath('data.receipt_number', 'A-'.now('Asia/Jakarta')->format('ymd').'-0001')
        ->assertJsonMissingPath('data.cogs_total')
        ->json('data');

    expect(balance($shop['a'], $shop['beans'])->quantity)->toBe('964.000')
        ->and(balance($shop['a'], $shop['milk'])->quantity)->toBe('4700.000');
    expectLedgerToMatchBalances();

    // 2 × (18 g × 150 + 150 ml × 20).
    $saved = Order::query()->with('items')->findOrFail($order['id']);
    expect($saved->cogs_total)->toBe('11400.00')
        ->and($saved->items[0]->unit_cost)->toBe('5700.000000')
        ->and($saved->stock_deducted_at)->not->toBeNull()
        ->and(ActivityLog::query()->where('action', 'order.paid')->exists())->toBeTrue();

    getJson(cashUrl($shop['a'], $shop['session']))
        ->assertJsonPath('data.cash_sales', '45700.00')
        ->assertJsonPath('data.expected_cash', '245700.00');
    getJson(ordersUrl($shop['a']->id, '/'.$order['id']))->assertOk()->assertJsonPath('data.items.0.product_name', 'Es Kopi Susu');
});

test('a quote prices the cart without saving and warns about stock', function () {
    $shop = shop(beansIn: '20');

    postJson(ordersUrl($shop['a']->id, '/quote'), [
        'type' => 'takeaway',
        'items' => [['variant_id' => $shop['variant'], 'quantity' => 2, 'modifier_ids' => [$shop['shot']]]],
    ])->assertOk()
        // No service charge away from the table: 54,000 plus 10% tax.
        ->assertJsonPath('data.service_charge', '0.00')
        ->assertJsonPath('data.total', '59400.00')
        ->assertJsonPath('data.items.0.unit_price', '27000.00')
        ->assertJsonPath('data.shortages.0', 'Stok Biji kopi tidak cukup. Tersedia 20 g.');

    assertDatabaseCount('orders', 0);
});

test('sending a sale again changes nothing', function () {
    $shop = shop();
    $body = sale($shop);

    $first = checkout($shop, $body, 'key-1')->assertCreated()->json('data.id');
    checkout($shop, $body, 'key-1')->assertOk()->assertJsonPath('data.id', $first);
    // The same order under a new key is still the same order.
    checkout($shop, $body, 'key-2')->assertOk()->assertJsonPath('data.id', $first);
    // A key or order id reused for something else is refused.
    checkout($shop, sale($shop, ['items' => [['variant_id' => $shop['variant'], 'quantity' => 1]], 'expected_total' => '22869']), 'key-1')->assertConflict();
    checkout($shop, [...$body, 'notes' => 'lain'], 'key-3')->assertConflict();

    // Even once the drawer has been closed.
    postJson(cashUrl($shop['a'], $shop['session'], '/close'), ['counted_cash' => '245700'])->assertOk();
    checkout($shop, $body, 'key-1')->assertOk();

    assertDatabaseCount('orders', 1);
    assertDatabaseCount('payments', 1);
    expect(balance($shop['a'], $shop['beans'])->quantity)->toBe('964.000');
});

test('nothing is kept when a sale cannot go through', function () {
    $shop = shop(beansIn: '20');
    ['a' => $a, 'organization' => $org] = $shop;

    checkout($shop, sale($shop, ['expected_total' => '40000']))->assertJsonValidationErrors('expected_total');
    checkout($shop, sale($shop))->assertJsonValidationErrors('items');
    checkout($shop, sale($shop, ['payments' => [['method' => 'cash', 'tendered' => '45000']]]))->assertJsonValidationErrors('payments');

    assertDatabaseCount('orders', 0);
    assertDatabaseCount('payments', 0);
    expect(balance($a, $shop['milk'])->quantity)->toBe('5000.000')
        ->and(StockMovement::query()->where('type', 'sale')->count())->toBe(0);

    // A branch that sells below zero takes the order; its number was not wasted.
    $a->update(['allow_negative_stock' => true]);
    checkout($shop, sale($shop))->assertCreated()->assertJsonPath('data.order_number', 'A-'.now('Asia/Jakarta')->format('ymd').'-0001');
    expect(balance($a, $shop['beans'])->quantity)->toBe('-16.000');

    // Money is only taken through an open drawer of one's own.
    actingAs(staff(RoleName::Cashier, $org, $a));
    checkout($shop, sale($shop))->assertConflict()->assertJsonPath('message', 'Buka kas dulu sebelum menerima pembayaran.');
});

test('payments may be split, and only cash is rounded', function () {
    $shop = shop();
    $pay = fn (array $payments) => checkout($shop, sale($shop, ['payments' => $payments]));

    $pay([['method' => 'qris', 'amount' => '45000']])->assertJsonValidationErrors('payments');
    $pay([['method' => 'qris', 'amount' => '45738'], ['method' => 'cash']])->assertJsonValidationErrors('payments');
    $pay([['method' => 'cash'], ['method' => 'cash']])->assertJsonValidationErrors('payments');
    $pay([['method' => 'cash', 'amount' => '1000']])->assertJsonValidationErrors('payments.0.amount');

    $pay([['method' => 'qris', 'amount' => '45738', 'reference' => 'QR-1']])->assertCreated()
        ->assertJsonPath('data.total', '45738.00')->assertJsonPath('data.rounding', '0.00');

    // 45,738 less 20,000 leaves 25,738 in cash, rounded to 25,700.
    $pay([['method' => 'card', 'amount' => '20000'], ['method' => 'cash', 'tendered' => '30000']])->assertCreated()
        ->assertJsonPath('data.total', '45700.00')
        ->assertJsonPath('data.payments.1.amount', '25700.00')
        ->assertJsonPath('data.payments.1.change', '4300.00');

    getJson(cashUrl($shop['a'], $shop['session']))->assertJsonPath('data.cash_sales', '25700.00');
    expect(Payment::query()->count())->toBe(3);
});

test('discounts above the branch limit need a manager', function () {
    $shop = shop();
    ['a' => $a, 'organization' => $org] = $shop;
    $twenty = sale($shop, ['discount' => ['type' => 'percent', 'value' => '20'], 'expected_total' => '40656']);

    checkout($shop, $twenty)->assertJsonValidationErrors('discount');
    // Line and order discounts count together.
    checkout($shop, sale($shop, ['items' => [['variant_id' => $shop['variant'], 'quantity' => 2, 'discount' => ['type' => 'amount', 'value' => '2000']]]]))
        ->assertJsonValidationErrors('discount');

    $manager = staff(RoleName::Manager, $org, $a);
    actingAs($manager);
    openCash($manager, register($a, 'Kasir 2'));
    checkout($shop, $twenty)->assertCreated()->assertJsonPath('data.order_discount', '8800.00');
});

test('an open bill is served first and paid later, once', function () {
    $shop = shop(beansIn: '40');
    ['a' => $a, 'owner' => $owner] = $shop;
    $bill = sale($shop, ['payments' => []]);

    checkout($shop, $bill)->assertJsonValidationErrors('payments');
    $a->update(['allow_open_bill' => true]);
    checkout($shop, [...$bill, 'type' => 'takeaway', 'expected_total' => '43560'])->assertJsonValidationErrors('payments');

    $id = checkout($shop, $bill)->assertCreated()
        ->assertJsonPath('data.payment_status', 'unpaid')
        ->assertJsonPath('data.receipt_number', null)
        ->assertJsonPath('data.total', '45738.00')
        ->json('data.id');
    expect(balance($a, $shop['beans'])->quantity)->toBe('40.000');

    // The beans are used up elsewhere before the guest pays: the drinks are already served.
    enter($owner, $a, 'manual_out', [line($shop['beans'], '30')])->assertCreated();
    // A new menu price and recipe do not touch the bill.
    actingAs($owner)->putJson("/api/v1/variants/{$shop['variant']}/recipe", ['items' => [used($shop['beans']->id, '30', 'g')]]);
    actingAs($owner)->putJson("/api/v1/branches/{$a->id}/catalog/{$shop['variant']}", ['price' => '30000', 'is_available' => true]);

    actingAs($shop['cashier']);
    $pay = fn (string $key, string $tendered = '50000') => postJson(ordersUrl($a->id, "/{$id}/payments"), [
        'payments' => [['method' => 'cash', 'tendered' => $tendered]],
    ], ['Idempotency-Key' => $key]);

    $pay('pay-1')->assertOk()->assertJsonPath('data.payment_status', 'paid')->assertJsonPath('data.total', '45700.00');
    $pay('pay-1')->assertOk();
    $pay('pay-1', '60000')->assertConflict();
    $pay('pay-2')->assertConflict();

    assertDatabaseCount('payments', 1);
    expect(balance($a, $shop['beans'])->quantity)->toBe('-26.000')
        ->and(balance($a, $shop['milk'])->quantity)->toBe('4700.000');
    expectLedgerToMatchBalances();
});

test('only what the branch menu offers can be sold', function () {
    $shop = shop();
    ['a' => $a, 'b' => $b, 'owner' => $owner, 'organization' => $org] = $shop;
    $line = fn (array $item) => checkout($shop, sale($shop, ['items' => [['variant_id' => $shop['variant'], 'quantity' => 2, ...$item]]]));

    $line(['modifier_ids' => [$shop['shot'], $shop['shot']]])->assertJsonValidationErrors('items.0.modifier_ids');
    $line(['modifier_ids' => [999999]])->assertJsonValidationErrors('items.0.modifier_ids');
    $line(['quantity' => 0])->assertJsonValidationErrors('items.0.quantity');

    actingAs($owner)->putJson("/api/v1/branches/{$a->id}/catalog/{$shop['variant']}", ['price' => null, 'is_available' => false]);
    actingAs($shop['cashier']);
    $line([])->assertJsonValidationErrors('items.0.variant_id');

    // Another branch is not there for this cashier, and a barista does not sell.
    postJson(ordersUrl($b->id), sale($shop), ['Idempotency-Key' => 'x'])->assertNotFound();
    actingAs(staff(RoleName::Barista, $org, $a));
    checkout($shop, sale($shop))->assertForbidden();
    postJson(ordersUrl($a->id, '/quote'), sale($shop))->assertForbidden();
});

test('the order discount is shared out without losing a rupiah', function () {
    $line = fn (string $price) => ['unit_price' => BigDecimal::of($price), 'quantity' => 1, 'discount' => null];

    $result = PriceCalculator::calculate([$line('10000'), $line('10000'), $line('10000')], ['type' => 'amount', 'value' => '1000'], '0', '11', true, true);

    expect(array_map(fn (array $l) => (string) $l['allocated'], $result['lines']))->toBe(['333', '334', '333'])
        ->and((string) $result['total'])->toBe('29000')
        // Tax inside the price is taken out of it, not added.
        ->and((string) $result['tax'])->toBe('2874')
        ->and((string) PriceCalculator::roundCash(BigDecimal::of('45750'), 100))->toBe('45800');
});
