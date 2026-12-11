<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\Refund;
use App\Support\Audit\ActivityLog;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * The shop of CheckoutTest with one paid sale (two coffees, Rp45.700 in cash)
 * and a manager of the branch.
 *
 * @return array<string, mixed>
 */
function sold(array $overrides = []): array
{
    $shop = shop();
    $shop['manager'] = staff(RoleName::Manager, $shop['organization'], $shop['a']);
    $shop['order'] = actingAs($shop['cashier'])->postJson(ordersUrl($shop['a']->id), sale($shop, $overrides), ['Idempotency-Key' => (string) Str::uuid()])
        ->assertCreated()->json('data');

    return $shop;
}

/** @param array<string, mixed> $body */
function reverse(array $shop, array $body, ?string $key = null)
{
    return postJson(ordersUrl($shop['a']->id, "/{$shop['order']['id']}/refunds"), [
        'reason' => 'Salah pesan',
        ...$body,
    ], ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
}

/** @return array<string, mixed> */
function cashBack(array $shop, int $quantity, bool $restock = false): array
{
    return ['type' => 'refund', 'method' => 'cash', 'items' => [
        ['order_item_id' => $shop['order']['items'][0]['id'], 'quantity' => $quantity, 'restock' => $restock],
    ]];
}

function decide(array $shop, int $refund, string $action, array $body)
{
    return postJson("/api/v1/branches/{$shop['a']->id}/refunds/{$refund}/{$action}", $body);
}

test('a void takes the sale out of the drawer, the figures and, if asked, the stock', function () {
    $shop = sold();
    actingAs($shop['manager']);
    $item = $shop['order']['items'][0]['id'];

    reverse($shop, ['type' => 'void', 'items' => [['order_item_id' => $item, 'restock' => true]]])
        ->assertCreated()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.amount', '45700.00');

    getJson(ordersUrl($shop['a']->id, "/{$shop['order']['id']}"))
        ->assertJsonPath('data.payment_status', 'voided')
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.can_void', false);
    getJson(cashUrl($shop['a'], $shop['session']))
        ->assertJsonPath('data.cash_sales', '0.00')
        ->assertJsonPath('data.expected_cash', '200000.00');
    getJson('/api/v1/dashboard/summary')
        ->assertJsonPath('data.orders', 0)->assertJsonPath('data.net_sales', '0.00')->assertJsonPath('data.voided', 1);

    expect(balance($shop['a'], $shop['beans'])->quantity)->toBe('1000.000')
        ->and(balance($shop['a'], $shop['milk'])->quantity)->toBe('5000.000')
        ->and(Refund::query()->sole()->restocked_cost)->toBe('11400.00')
        ->and(ActivityLog::query()->where('action', 'order.voided')->exists())->toBeTrue();
    expectLedgerToMatchBalances();

    reverse($shop, ['type' => 'void'])->assertStatus(409);
    reverse($shop, cashBack($shop, 1))->assertStatus(409);
});

test('a void is only possible while the drawer of the sale is open', function () {
    $shop = sold();
    postJson(cashUrl($shop['a'], $shop['session'], '/close'), ['counted_cash' => '245700'])->assertOk();

    actingAs($shop['manager']);
    getJson(ordersUrl($shop['a']->id, "/{$shop['order']['id']}"))->assertJsonPath('data.can_void', false);
    reverse($shop, ['type' => 'void'])->assertStatus(409);
    assertDatabaseCount('refunds', 0);
});

test('refunding in pieces returns exactly what was paid', function () {
    $shop = sold();
    $url = ordersUrl($shop['a']->id, "/{$shop['order']['id']}");
    $manager = $shop['manager'];
    $drawer = openCash($manager, register($shop['a'], 'Kasir 2'), '100000');

    // Half of 45,700 is 22,850, handed over as 22,900 in cash.
    reverse($shop, cashBack($shop, 1, true), 'first')->assertCreated()->assertJsonPath('data.amount', '22900.00');
    reverse($shop, cashBack($shop, 1, true), 'first')->assertOk()->assertJsonPath('data.amount', '22900.00');
    assertDatabaseCount('refunds', 1);
    getJson($url)->assertJsonPath('data.payment_status', 'partially_refunded')->assertJsonPath('data.items.0.refunded_quantity', 1);
    expect(balance($shop['a'], $shop['beans'])->quantity)->toBe('982.000');

    reverse($shop, cashBack($shop, 2))->assertJsonValidationErrors('items');
    reverse($shop, ['type' => 'void'])->assertStatus(409);
    reverse($shop, cashBack($shop, 1))->assertCreated()->assertJsonPath('data.amount', '22800.00');
    getJson($url)->assertJsonPath('data.payment_status', 'refunded');
    reverse($shop, cashBack($shop, 1))->assertStatus(409);

    // The money left the drawer of whoever refunded, not the one that sold.
    getJson(cashUrl($shop['a'], $drawer))->assertJsonPath('data.cash_refunds', '45700.00')->assertJsonPath('data.expected_cash', '54300.00');
    getJson(cashUrl($shop['a'], $shop['session']))->assertJsonPath('data.expected_cash', '245700.00');

    // 39,600 of items; service and tax are reported on their own and net out.
    getJson('/api/v1/dashboard/summary')
        ->assertJsonPath('data.gross_sales', '44000.00')
        ->assertJsonPath('data.discounts', '4400.00')
        ->assertJsonPath('data.refunds', '39600.00')
        ->assertJsonPath('data.net_sales', '0.00')
        ->assertJsonPath('data.service_charge', '0.00')
        ->assertJsonPath('data.tax', '0.00')
        ->assertJsonPath('data.collected', '0.00');

    // Only one of the two went back on the shelf.
    expect(balance($shop['a'], $shop['beans'])->quantity)->toBe('982.000')
        ->and(StockMovement::query()->where('type', 'sale_reversal')->count())->toBe(2);
    expectLedgerToMatchBalances();
});

test('money goes back the way it came or as cash', function () {
    $shop = sold(['payments' => [['method' => 'qris', 'amount' => '20000'], ['method' => 'cash', 'tendered' => '30000']]]);
    actingAs($shop['manager']);
    $item = $shop['order']['items'][0]['id'];
    $back = fn (string $method, int $quantity): array => [
        'type' => 'refund', 'method' => $method, 'items' => [['order_item_id' => $item, 'quantity' => $quantity]],
    ];

    reverse($shop, $back('card', 1))->assertJsonValidationErrors('method');
    // Only Rp20.000 came in over QRIS.
    reverse($shop, $back('qris', 1))->assertJsonValidationErrors('method');
    // Cash needs an open drawer of one's own.
    reverse($shop, $back('cash', 1))->assertStatus(409);
    assertDatabaseCount('refunds', 0);

    openCash($shop['manager'], register($shop['a'], 'Kasir 2'), '1000');
    reverse($shop, $back('cash', 2))->assertJsonValidationErrors('method');
    assertDatabaseCount('refunds', 0);
});

test('a cashier asks, and a manager decides', function () {
    $shop = sold();

    $first = reverse($shop, cashBack($shop, 1))->assertCreated()->assertJsonPath('data.status', 'pending')->json('data');
    reverse($shop, cashBack($shop, 1))->assertStatus(409);
    // Nothing has moved yet.
    getJson(cashUrl($shop['a'], $shop['session']))->assertJsonPath('data.expected_cash', '245700.00');
    expect(balance($shop['a'], $shop['beans'])->quantity)->toBe('964.000');

    getJson("/api/v1/branches/{$shop['a']->id}/refunds")->assertForbidden();
    decide($shop, $first['id'], 'approve', ['restock' => []])->assertForbidden();

    actingAs($shop['manager']);
    getJson("/api/v1/branches/{$shop['a']->id}/refunds")->assertOk()->assertJsonPath('data.0.requested_by', $shop['cashier']->name);
    decide($shop, $first['id'], 'reject', [])->assertJsonValidationErrors('note');
    decide($shop, $first['id'], 'reject', ['note' => 'Sudah diminum'])->assertOk()->assertJsonPath('data.status', 'rejected');
    decide($shop, $first['id'], 'approve', ['restock' => []])->assertStatus(409);

    actingAs($shop['cashier']);
    $second = reverse($shop, cashBack($shop, 1))->assertCreated()->json('data');

    actingAs($shop['manager']);
    // The approver, not the cashier, says what goes back to stock.
    decide($shop, $second['id'], 'approve', ['restock' => [$second['items'][0]['id']]])->assertOk()->assertJsonPath('data.status', 'approved');
    decide($shop, $second['id'], 'approve', ['restock' => []])->assertOk();

    // Paid out of the cashier's drawer, once.
    getJson(cashUrl($shop['a'], $shop['session']))->assertJsonPath('data.cash_refunds', '22900.00');
    expect(balance($shop['a'], $shop['beans'])->quantity)->toBe('982.000');
    expectLedgerToMatchBalances();
});

test('reversals stay inside their branch', function () {
    $shop = sold();
    $request = reverse($shop, cashBack($shop, 1))->json('data');
    $outsider = staff(RoleName::Manager, $shop['organization'], $shop['b']);

    actingAs($outsider);
    reverse($shop, ['type' => 'void'])->assertNotFound();
    postJson("/api/v1/branches/{$shop['b']->id}/refunds/{$request['id']}/approve", ['restock' => []])->assertNotFound();
    postJson(ordersUrl($shop['b']->id, "/{$shop['order']['id']}/refunds"), ['type' => 'void', 'reason' => 'x'], ['Idempotency-Key' => 'k'])->assertNotFound();
    // Asking for another branch shows nothing of it.
    getJson("/api/v1/dashboard/summary?branch_ids[]={$shop['a']->id}")->assertOk()->assertJsonPath('data.orders', 0);
});

test('an unpaid bill can be cancelled, and what was made counts as waste', function () {
    $shop = shop();
    ['id' => $id] = openBill($shop);
    $url = ordersUrl($shop['a']->id, "/{$id}");
    $body = ['reason' => 'Tamu pergi', 'wasted' => true];

    postJson("{$url}/cancel", $body, ['Idempotency-Key' => 'c1'])->assertForbidden();

    actingAs($shop['owner']);
    postJson("{$url}/cancel", $body, ['Idempotency-Key' => 'c1'])->assertOk()->assertJsonPath('data.status', 'cancelled');
    postJson("{$url}/cancel", $body, ['Idempotency-Key' => 'c1'])->assertOk();
    postJson("{$url}/cancel", $body, ['Idempotency-Key' => 'c2'])->assertStatus(409);

    expect(balance($shop['a'], $shop['beans'])->quantity)->toBe('964.000')
        ->and(StockMovement::query()->where('type', 'waste')->count())->toBe(2)
        ->and(Order::query()->findOrFail($id)->cancelled_at)->not->toBeNull();

    actingAs($shop['cashier']);
    postJson("{$url}/payments", ['expected_total' => '45738', 'payments' => [['method' => 'cash', 'tendered' => '50000']]], ['Idempotency-Key' => 'p1'])->assertStatus(409);
    postJson("{$url}/items", ['items' => [['variant_id' => $shop['variant'], 'quantity' => 1]]], ['Idempotency-Key' => 'a1'])->assertStatus(409);
    getJson(ordersUrl($shop['a']->id, '?state=open'))->assertJsonCount(0, 'data');
    getJson(ordersUrl($shop['a']->id, '?state=cancelled'))->assertJsonPath('data.0.id', $id);
    getJson("/api/v1/branches/{$shop['a']->id}/tables")->assertJsonPath('data.0.open_bills', 0);
    expectLedgerToMatchBalances();
});

test('a cashier sees today, and older receipts only by their number', function () {
    $shop = sold();
    $number = $shop['order']['receipt_number'];
    $url = ordersUrl($shop['a']->id);

    $this->travel(2)->days();

    getJson("{$url}?state=all")->assertJsonCount(0, 'data');
    getJson("{$url}?state=all&search=".substr($number, -4))->assertJsonCount(0, 'data');
    getJson("{$url}?state=all&search={$number}")->assertJsonPath('data.0.receipt_number', $number);

    actingAs($shop['manager']);
    getJson("{$url}?state=all")->assertJsonPath('data.0.receipt_number', $number);
    getJson("{$url}?state=paid&search=".substr($number, -4))->assertJsonCount(1, 'data');
    getJson("{$url}?state=voided")->assertJsonCount(0, 'data');
});

test('the dashboard adds up the day and is not for cashiers', function () {
    $shop = sold();
    getJson('/api/v1/dashboard/summary')->assertForbidden();

    actingAs($shop['owner']);
    getJson('/api/v1/dashboard/summary')->assertOk()
        ->assertJsonPath('data.orders', 1)
        ->assertJsonPath('data.net_sales', '39600.00')
        ->assertJsonPath('data.average_order', '39600.00')
        ->assertJsonPath('data.service_charge', '1980.00')
        ->assertJsonPath('data.tax', '4158.00')
        ->assertJsonPath('data.collected', '45700.00')
        ->assertJsonPath('data.payment_methods.0', ['method' => 'cash', 'amount' => '45700.00'])
        ->assertJsonPath('data.top_products.0.quantity', 2)
        ->assertJsonPath('data.branches.0.name', 'Cabang A');

    getJson('/api/v1/dashboard/summary?date_from=2020-01-01&date_to=2020-01-31')->assertJsonPath('data.orders', 0);
    getJson('/api/v1/dashboard/summary?date_from=2020-02-01&date_to=2020-01-01')->assertJsonValidationErrors('date_to');
});

test('tax inside the price is not counted as sales', function () {
    $shop = shop(['tax_inclusive' => true, 'tax_on_service' => false, 'service_charge_rate' => '0', 'cash_rounding' => 0]);
    // 44,000 with 10% tax inside: 4,000 of tax.
    checkout($shop, sale($shop, ['discount' => null, 'expected_total' => '44000']))->assertCreated();

    actingAs($shop['owner']);
    getJson('/api/v1/dashboard/summary')
        ->assertJsonPath('data.net_sales', '40000.00')
        ->assertJsonPath('data.tax', '4000.00')
        ->assertJsonPath('data.collected', '44000.00');
});
