<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\LoyaltyAccount;
use App\Domain\Customers\Models\MembershipLevel;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Sales\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/** @param array<string, mixed> $overrides */
function loyalCustomer(array $shop, array $overrides = []): Customer
{
    $customer = new Customer;
    $customer->forceFill(['organization_id' => $shop['organization']->id, 'name' => 'Sari', 'phone' => '081234567890', 'is_active' => true, ...$overrides])->save();

    return $customer;
}

function loyalPoints(Customer $customer, int $balance, string $spend = '0'): void
{
    DB::table('loyalty_accounts')->insertOrIgnore(['organization_id' => $customer->organization_id, 'customer_id' => $customer->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('loyalty_accounts')->where('customer_id', $customer->id)->update(['points_balance' => $balance, 'lifetime_spend' => $spend]);
}

function loyalAccount(Customer $customer): LoyaltyAccount
{
    return LoyaltyAccount::query()->where('customer_id', $customer->id)->firstOrFail();
}

/**
 * Pays a cart for the customer through the real quote, so the total is the one the till would show.
 *
 * @param  array<string, mixed>  $overrides
 */
function loyalSale(array $shop, Customer $customer, int $points = 0, int $quantity = 2, array $overrides = [])
{
    $body = [
        'type' => 'dine_in',
        'items' => [['variant_id' => $shop['variant'], 'quantity' => $quantity]],
        'discount' => ['type' => 'percent', 'value' => '10'],
        'customer_id' => $customer->id,
        'redeem_points' => $points,
        ...$overrides,
    ];
    $quote = postJson(ordersUrl($shop['a']->id, '/quote'), $body)->assertOk()->json('data');

    return postJson(ordersUrl($shop['a']->id), [
        ...$body,
        'uuid' => (string) Str::uuid(),
        'expected_total' => $quote['total'],
        'payments' => [['method' => 'cash', 'tendered' => '2000000']],
    ], ['Idempotency-Key' => (string) Str::uuid()]);
}

test('staff register and find customers, and only managers change them', function () {
    $shop = shop();
    $manager = staff(RoleName::Manager, $shop['organization'], $shop['a']);
    $barista = staff(RoleName::Barista, $shop['organization'], $shop['a']);

    $id = actingAs($shop['cashier'])->postJson('/api/v1/customers', ['name' => 'Sari', 'phone' => '0812 3456-7890'])
        ->assertCreated()->assertJsonPath('data.phone', '081234567890')->assertJsonPath('data.points', 0)->assertJsonPath('data.level', 'Reguler')->json('data.id');
    // The same number cannot be registered twice.
    postJson('/api/v1/customers', ['name' => 'Sari lagi', 'phone' => '081234567890'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    postJson('/api/v1/customers', ['name' => 'Tanpa telepon'])->assertCreated();
    postJson('/api/v1/customers', ['name' => 'Salah', 'phone' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('phone');

    getJson('/api/v1/customers?search=3456')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Sari');
    getJson('/api/v1/customers?search=tanpa')->assertOk()->assertJsonCount(1, 'data');
    getJson("/api/v1/customers/{$id}")->assertOk()->assertJsonPath('data.lifetime_spend', '0.00')->assertJsonPath('data.next_level.name', 'Silver');

    actingAs($shop['cashier'])->putJson("/api/v1/customers/{$id}", ['name' => 'X', 'is_active' => true])->assertForbidden();
    actingAs($shop['cashier'])->deleteJson("/api/v1/customers/{$id}")->assertForbidden();
    actingAs($shop['cashier'])->getJson("/api/v1/customers/{$id}/orders")->assertForbidden();
    actingAs($barista)->getJson('/api/v1/customers')->assertForbidden();

    actingAs($manager)->putJson("/api/v1/customers/{$id}", ['name' => 'Sari Dewi', 'phone' => '081234567890', 'is_active' => true])
        ->assertOk()->assertJsonPath('data.name', 'Sari Dewi');
    $this->assertDatabaseHas('activity_logs', ['action' => 'customer.updated']);
    actingAs($manager)->deleteJson("/api/v1/customers/{$id}")->assertNoContent();
    getJson("/api/v1/customers/{$id}")->assertNotFound();
    // A deleted customer frees the number.
    postJson('/api/v1/customers', ['name' => 'Baru', 'phone' => '081234567890'])->assertCreated();
});

test('customers belong to their business alone', function () {
    $shop = shop();
    $customer = loyalCustomer($shop);
    $outsider = business();

    actingAs($outsider['owner'])->getJson("/api/v1/customers/{$customer->id}")->assertNotFound();
    getJson('/api/v1/customers')->assertOk()->assertJsonCount(0, 'data');
    actingAs($outsider['owner'])->postJson('/api/v1/customers', ['name' => 'Sari', 'phone' => '081234567890'])->assertCreated();
});

test('a paid sale earns points on what it came to, without tax', function () {
    $shop = sold();
    $customer = loyalCustomer($shop);
    actingAs($shop['cashier']);

    // Rp44.000 less 10% is Rp39.600 of goods: three points at the first level.
    loyalSale($shop, $customer)->assertCreated()
        ->assertJsonPath('data.loyalty.points_earned', 3)
        ->assertJsonPath('data.loyalty.points_redeemed', 0)
        ->assertJsonPath('data.customer_name', 'Sari');

    $account = loyalAccount($customer);
    expect($account->points_balance)->toBe(3)->and($account->lifetime_spend)->toBe('39600.00');
    $this->assertDatabaseHas('loyalty_transactions', ['loyalty_account_id' => $account->id, 'type' => 'earn', 'points' => 3, 'balance_after' => 3]);

    // A sale with no customer leaves the points alone.
    loyalSale($shop, $customer, overrides: ['customer_id' => null])->assertCreated()->assertJsonPath('data.loyalty.points_earned', 0);
    expect(loyalAccount($customer)->points_balance)->toBe(3);
});

test('points pay for part of a sale, no more than half of it', function () {
    $shop = sold();
    $customer = loyalCustomer($shop);
    loyalPoints($customer, 100);
    actingAs($shop['cashier']);

    $body = ['type' => 'dine_in', 'items' => [['variant_id' => $shop['variant'], 'quantity' => 2]], 'discount' => ['type' => 'percent', 'value' => '10'], 'customer_id' => $customer->id];
    postJson(ordersUrl($shop['a']->id, '/quote'), $body)->assertOk()
        ->assertJsonPath('data.loyalty.balance', 100)
        ->assertJsonPath('data.loyalty.max_redeemable', 100)
        ->assertJsonPath('data.loyalty.points_to_earn', 3)
        ->assertJsonPath('data.loyalty.level', 'Reguler');

    // 50 points are Rp5.000 off, on top of the 10%.
    loyalSale($shop, $customer, 50)->assertCreated()
        ->assertJsonPath('data.loyalty.points_redeemed', 50)
        ->assertJsonPath('data.loyalty.discount', '5000.00')
        ->assertJsonPath('data.order_discount', '9400.00')
        // Earned on what was paid for in goods: 44.000 - 9.400 = 34.600.
        ->assertJsonPath('data.loyalty.points_earned', 3);

    expect(loyalAccount($customer)->points_balance)->toBe(53);
    $this->assertDatabaseHas('loyalty_transactions', ['type' => 'redeem', 'points' => -50]);

    // More than they have, or without a customer, or on a bill left open, is refused.
    postJson(ordersUrl($shop['a']->id, '/quote'), [...$body, 'redeem_points' => 54])->assertUnprocessable()->assertJsonValidationErrors('redeem_points');
    postJson(ordersUrl($shop['a']->id, '/quote'), [...$body, 'customer_id' => null, 'redeem_points' => 5])->assertUnprocessable()->assertJsonValidationErrors('customer_id');
    postJson(ordersUrl($shop['a']->id), [
        ...$body, 'redeem_points' => 5, 'uuid' => (string) Str::uuid(), 'dining_table_id' => null, 'customer_name' => 'Sari', 'expected_total' => '1',
    ], ['Idempotency-Key' => 'bill1'])->assertUnprocessable();
});

test('half the bill is the most points may pay', function () {
    $shop = sold();
    $customer = loyalCustomer($shop);
    loyalPoints($customer, 100000);
    actingAs($shop['cashier']);

    // Rp39.600 left to pay: half is Rp19.800, which is 198 points.
    $body = ['type' => 'dine_in', 'items' => [['variant_id' => $shop['variant'], 'quantity' => 2]], 'discount' => ['type' => 'percent', 'value' => '10'], 'customer_id' => $customer->id];
    postJson(ordersUrl($shop['a']->id, '/quote'), $body)->assertOk()->assertJsonPath('data.loyalty.max_redeemable', 198);
    postJson(ordersUrl($shop['a']->id, '/quote'), [...$body, 'redeem_points' => 199])->assertUnprocessable()->assertJsonPath('errors.redeem_points.0', 'Poin yang bisa ditukar paling banyak 198.');
    loyalSale($shop, $customer, 198)->assertCreated()->assertJsonPath('data.loyalty.discount', '19800.00');
});

test('a void gives back what was spent and takes back what was earned', function () {
    $shop = sold();
    $customer = loyalCustomer($shop);
    loyalPoints($customer, 100);
    actingAs($shop['cashier']);

    $order = loyalSale($shop, $customer, 50)->assertCreated()->json('data');
    expect(loyalAccount($customer)->points_balance)->toBe(53);

    $shop['order'] = $order;
    actingAs($shop['manager']);
    $item = $order['items'][0]['id'];
    reverse($shop, ['type' => 'void', 'items' => [['order_item_id' => $item, 'restock' => false]]])->assertCreated();

    $account = loyalAccount($customer);
    expect($account->points_balance)->toBe(100)->and($account->lifetime_spend)->toBe('0.00');
    $this->assertDatabaseHas('loyalty_transactions', ['type' => 'reverse', 'points' => -3]);
    $this->assertDatabaseHas('loyalty_transactions', ['type' => 'restore', 'points' => 50]);
});

test('refunds take back points in step, and a full return takes back all of them', function () {
    $shop = sold();
    $customer = loyalCustomer($shop);
    actingAs($shop['cashier']);

    // Ten coffees: Rp198.000 of goods, 19 points.
    $order = loyalSale($shop, $customer, quantity: 10)->assertCreated()->assertJsonPath('data.loyalty.points_earned', 19)->json('data');
    $shop['order'] = $order;
    expect(loyalAccount($customer)->points_balance)->toBe(19);

    openCash($shop['manager'], register($shop['a'], 'Kasir 2'), '2000000');
    actingAs($shop['manager']);
    $line = $order['items'][0]['id'];
    $back = fn (int $quantity) => reverse($shop, ['type' => 'refund', 'method' => 'cash', 'items' => [['order_item_id' => $line, 'quantity' => $quantity, 'restock' => false]]])->assertCreated();

    $back(5);
    // Half returned: floor(19 / 2) = 9 taken back.
    expect(loyalAccount($customer)->points_balance)->toBe(10)->and(loyalAccount($customer)->lifetime_spend)->toBe('99000.00');

    $back(5);
    expect(loyalAccount($customer)->points_balance)->toBe(0)->and(loyalAccount($customer)->lifetime_spend)->toBe('0.00');
});

test('spending lifts a customer through the levels, and levels pay more points', function () {
    $shop = sold();
    $customer = loyalCustomer($shop);
    loyalPoints($customer, 0, '1999000');
    actingAs($shop['cashier']);

    // Still the first level: 39.600 of goods is 3 points, and it lifts the spend over Rp2 juta.
    loyalSale($shop, $customer)->assertCreated()->assertJsonPath('data.loyalty.points_earned', 3);
    $account = loyalAccount($customer);
    expect($account->level->name)->toBe('Silver');

    // The next one earns 1,25 times as many: floor(3,96 * 1,25) = 4.
    loyalSale($shop, $customer)->assertCreated()->assertJsonPath('data.loyalty.points_earned', 4);
});

test('the owner reshapes the levels, and people move with them', function () {
    $shop = sold();
    $customer = loyalCustomer($shop);
    loyalPoints($customer, 0, '1500000');

    actingAs($shop['manager'])->getJson('/api/v1/membership-levels')->assertOk()
        ->assertJsonPath('data.levels.1.name', 'Silver')->assertJsonPath('data.rules.point_value', 100);
    $silver = MembershipLevel::query()->where('organization_id', $shop['organization']->id)->where('position', 2)->firstOrFail();
    $put = fn ($user, array $body) => actingAs($user)->putJson("/api/v1/membership-levels/{$silver->id}", $body);

    $put($shop['manager'], ['name' => 'Perak', 'min_spend' => '1000000', 'points_multiplier' => '1.25'])->assertForbidden();
    // Levels go up: not above Gold, not below the first.
    $put($shop['owner'], ['name' => 'Perak', 'min_spend' => '20000000', 'points_multiplier' => '1.25'])->assertUnprocessable()->assertJsonValidationErrors('min_spend');
    $put($shop['owner'], ['name' => 'Perak', 'min_spend' => '0', 'points_multiplier' => '1.25'])->assertUnprocessable()->assertJsonValidationErrors('min_spend');
    $put($shop['owner'], ['name' => 'Perak', 'min_spend' => '1000000', 'points_multiplier' => '2'])->assertUnprocessable()->assertJsonValidationErrors('points_multiplier');

    $put($shop['owner'], ['name' => 'Perak', 'min_spend' => '1000000', 'points_multiplier' => '1.25'])->assertOk()->assertJsonPath('data.name', 'Perak');
    expect(loyalAccount($customer)->level->name)->toBe('Perak');
    $this->assertDatabaseHas('activity_logs', ['action' => 'membership_level.updated']);
});

test('a manager corrects points with a reason, once, and never below zero', function () {
    $shop = sold();
    $customer = loyalCustomer($shop);
    $manager = $shop['manager'];
    $url = "/api/v1/customers/{$customer->id}/loyalty-adjustments";
    $adjust = fn ($user, array $body, string $key = 'a1') => actingAs($user)->postJson($url, $body, ['Idempotency-Key' => $key]);

    $adjust($shop['cashier'], ['points' => 10, 'reason' => 'Hadiah'])->assertForbidden();
    $adjust($manager, ['points' => 0, 'reason' => 'x'], 'z')->assertUnprocessable();
    $adjust($manager, ['points' => 10], 'y')->assertUnprocessable()->assertJsonValidationErrors('reason');
    $adjust($manager, ['points' => 120, 'reason' => 'Hadiah ulang tahun'])->assertOk()->assertJsonPath('data.points', 120);
    // The same request again is not a second gift; the same key with other numbers is refused.
    $adjust($manager, ['points' => 120, 'reason' => 'Hadiah ulang tahun'])->assertOk()->assertJsonPath('data.points', 120);
    $adjust($manager, ['points' => 5, 'reason' => 'Hadiah ulang tahun'])->assertStatus(409);
    $adjust($manager, ['points' => -200, 'reason' => 'Koreksi'], 'a2')->assertUnprocessable()->assertJsonValidationErrors('points');
    $adjust($manager, ['points' => -20, 'reason' => 'Koreksi'], 'a3')->assertOk()->assertJsonPath('data.points', 100);

    assertDatabaseCount('loyalty_transactions', 2);
    $this->assertDatabaseHas('activity_logs', ['action' => 'customer.points_adjusted']);
    actingAs($manager)->getJson("/api/v1/customers/{$customer->id}/loyalty")->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.points', -20)->assertJsonPath('data.0.balance_after', 100)->assertJsonPath('data.1.reason', 'Hadiah ulang tahun');
});

test('a customer switched off cannot be put on a sale, and the history lists their orders', function () {
    $shop = sold();
    $customer = loyalCustomer($shop);
    actingAs($shop['cashier']);

    loyalSale($shop, $customer)->assertCreated();
    actingAs($shop['manager'])->getJson("/api/v1/customers/{$customer->id}/orders")->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.points_earned', 3);
    expect(Order::query()->where('customer_id', $customer->id)->count())->toBe(1);

    $customer->update(['is_active' => false]);
    actingAs($shop['cashier']);
    postJson(ordersUrl($shop['a']->id, '/quote'), ['type' => 'dine_in', 'items' => [['variant_id' => $shop['variant'], 'quantity' => 1]], 'customer_id' => $customer->id])
        ->assertUnprocessable()->assertJsonValidationErrors('customer_id');
    getJson('/api/v1/customers')->assertOk()->assertJsonCount(0, 'data');
    actingAs($shop['manager'])->getJson('/api/v1/customers?inactive=1')->assertOk()->assertJsonCount(1, 'data');
});
