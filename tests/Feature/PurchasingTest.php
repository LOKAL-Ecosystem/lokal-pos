<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Organization;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\Supplier;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;

function supplier(Organization $organization, string $name): Supplier
{
    $supplier = (new Supplier)->forceFill(['organization_id' => $organization->id, 'name' => $name, 'is_active' => true]);
    $supplier->save();

    return $supplier;
}

/** @return array<string, mixed> */
function buyer(): array
{
    $business = business();
    ['organization' => $org, 'a' => $a] = $business;
    $supplier = supplier($org, 'CV Kopi Nusantara');

    return [...$business, 'beans' => ingredient($org), 'supplier' => $supplier, 'manager' => staff(RoleName::Manager, $org, $a)];
}

function orders(Branch $branch, string $path = ''): string
{
    return "/api/v1/branches/{$branch->id}/purchase-orders{$path}";
}

/** Ten kilos of beans at Rp150.000 a kilo, unless told otherwise. */
function draft(array $p, string $quantity = '10', string $price = '150000', array $overrides = [])
{
    return actingAs($p['manager'])->postJson(orders($p['a']), [
        'supplier_id' => $p['supplier']->id,
        'expected_date' => '2026-12-20',
        'note' => 'Untuk pekan depan',
        'items' => [['ingredient_id' => $p['beans']->id, 'quantity' => $quantity, 'unit' => 'kg', 'price' => $price]],
        ...$overrides,
    ]);
}

function placed(array $p): int
{
    $id = draft($p)->assertCreated()->json('data.id');
    actingAs($p['manager'])->postJson(orders($p['a'], "/{$id}/submit"))->assertOk();

    return $id;
}

function delivery(array $p, int $id, string $quantity, string $key = 'k1')
{
    return actingAs($p['manager'])->postJson(orders($p['a'], "/{$id}/receipts"), [
        'items' => [['ingredient_id' => $p['beans']->id, 'quantity' => $quantity, 'unit' => 'kg']],
    ], ['Idempotency-Key' => $key]);
}

function payment(array $p, int $id, string $amount, string $key = 'p1')
{
    return actingAs($p['manager'])->postJson(orders($p['a'], "/{$id}/payments"), [
        'amount' => $amount, 'method' => 'bank_transfer', 'reference' => 'TRX-1',
    ], ['Idempotency-Key' => $key]);
}

test('suppliers are managed by managers and up, and kept apart per business', function () {
    $p = buyer();
    $cashier = staff(RoleName::Cashier, $p['organization'], $p['a']);
    $other = business();

    actingAs($cashier)->getJson('/api/v1/suppliers')->assertForbidden();
    actingAs($cashier)->postJson('/api/v1/suppliers', ['name' => 'X', 'is_active' => true])->assertForbidden();

    actingAs($p['manager'])->postJson('/api/v1/suppliers', ['name' => 'Susu Segar', 'phone' => '0812', 'is_active' => true])
        ->assertCreated()->assertJsonPath('data.name', 'Susu Segar');
    actingAs($p['manager'])->postJson('/api/v1/suppliers', ['name' => 'Susu Segar', 'is_active' => true])->assertUnprocessable();

    // Another business neither sees nor touches them.
    actingAs($other['owner'])->getJson('/api/v1/suppliers')->assertOk()->assertJsonCount(0, 'data');
    actingAs($other['owner'])->putJson("/api/v1/suppliers/{$p['supplier']->id}", ['name' => 'Bajakan', 'is_active' => true])->assertNotFound();

    actingAs($p['manager'])->putJson("/api/v1/suppliers/{$p['supplier']->id}", ['name' => 'CV Kopi Baru', 'is_active' => true])
        ->assertOk()->assertJsonPath('data.name', 'CV Kopi Baru');
    $this->assertDatabaseHas('activity_logs', ['action' => 'supplier.updated']);
});

test('a supplier with a running order cannot be deleted', function () {
    $p = buyer();
    $id = placed($p);

    actingAs($p['manager'])->deleteJson("/api/v1/suppliers/{$p['supplier']->id}")->assertStatus(409);

    actingAs($p['manager'])->postJson(orders($p['a'], "/{$id}/cancel"), ['reason' => 'Salah pesan'])->assertOk();
    actingAs($p['manager'])->deleteJson("/api/v1/suppliers/{$p['supplier']->id}")->assertNoContent();
    expect(Supplier::query()->count())->toBe(0);
});

test('a draft is priced per chosen unit, can be changed, and is numbered per branch', function () {
    $p = buyer();

    $response = draft($p)->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.total', '1500000.00')
        ->assertJsonPath('data.items.0.ordered', '10000.000')
        // Rp150.000 a kilo is Rp150 a gram.
        ->assertJsonPath('data.items.0.unit_cost', '150.000000')
        ->assertJsonPath('data.can.edit', true);
    $id = $response->json('data.id');
    expect($response->json('data.number'))->toStartWith('PO-A-');

    actingAs($p['manager'])->putJson(orders($p['a'], "/{$id}"), [
        'supplier_id' => $p['supplier']->id,
        'items' => [['ingredient_id' => $p['beans']->id, 'quantity' => '5000', 'unit' => 'g', 'price' => '160']],
    ])->assertOk()->assertJsonPath('data.total', '800000.00');

    // Nothing is in stock until goods arrive.
    expect(balance($p['a'], $p['beans']))->toBeNull();

    actingAs($p['manager'])->postJson(orders($p['a'], "/{$id}/submit"))->assertOk()->assertJsonPath('data.status', 'ordered');
    actingAs($p['manager'])->putJson(orders($p['a'], "/{$id}"), [
        'supplier_id' => $p['supplier']->id,
        'items' => [['ingredient_id' => $p['beans']->id, 'quantity' => '1', 'unit' => 'kg', 'price' => '1']],
    ])->assertStatus(409);
    actingAs($p['manager'])->postJson(orders($p['a'], "/{$id}/submit"))->assertStatus(409);
});

test('goods can arrive in parts, and the price paid sets the average cost', function () {
    $p = buyer();
    // 2 kg already on hand at Rp100 a gram.
    enter($p['owner'], $p['a'], 'manual_in', [line($p['beans'], '2', 'kg', '200000')])->assertCreated();
    $id = placed($p);

    delivery($p, $id, '4')->assertCreated()
        ->assertJsonPath('data.status', 'partially_received')
        ->assertJsonPath('data.items.0.received', '4000.000')
        ->assertJsonPath('data.can.cancel', false);
    // (2 000 g at 100 + 4 000 g at 150) / 6 000 g.
    expect(balance($p['a'], $p['beans'])->quantity)->toBe('6000.000')
        ->and(balance($p['a'], $p['beans'])->average_cost)->toBe('133.333333');

    // Only 6 kg are still due.
    delivery($p, $id, '7', 'k2')->assertUnprocessable();
    delivery($p, $id, '0', 'k3')->assertUnprocessable();

    delivery($p, $id, '6', 'k4')->assertCreated()->assertJsonPath('data.status', 'received');
    expect(balance($p['a'], $p['beans'])->quantity)->toBe('12000.000');
    delivery($p, $id, '1', 'k5')->assertStatus(409);

    expect(StockMovement::query()->where('type', 'purchase')->count())->toBe(2);
    expectLedgerToMatchBalances();
});

test('sending the same delivery twice receives it once', function () {
    $p = buyer();
    $id = placed($p);

    delivery($p, $id, '3', 'same')->assertCreated();
    delivery($p, $id, '3', 'same')->assertOk()->assertJsonPath('data.items.0.received', '3000.000');
    delivery($p, $id, '5', 'same')->assertStatus(409);

    expect(balance($p['a'], $p['beans'])->quantity)->toBe('3000.000');
    assertDatabaseCount('goods_receipts', 1);

    // Without a key the request is refused outright.
    actingAs($p['manager'])->postJson(orders($p['a'], "/{$id}/receipts"), [
        'items' => [['ingredient_id' => $p['beans']->id, 'quantity' => '1', 'unit' => 'kg']],
    ])->assertUnprocessable();
});

test('payments are partial, never exceed the bill, and replay safely', function () {
    $p = buyer();
    $draft = draft($p)->json('data.id');
    // Nothing to pay before the order is sent.
    payment($p, $draft, '1000')->assertStatus(409);

    $id = placed($p);
    payment($p, $id, '500000.555')->assertUnprocessable();
    payment($p, $id, '500000')->assertCreated()
        ->assertJsonPath('data.payment_status', 'partial')
        ->assertJsonPath('data.balance', '1000000.00');
    payment($p, $id, '500000')->assertOk();
    expect(PurchaseOrder::query()->find($id)->paid_amount)->toBe('500000.00');

    payment($p, $id, '1500000', 'p2')->assertUnprocessable();
    payment($p, $id, '1000000', 'p3')->assertCreated()
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.can.pay', false);
    payment($p, $id, '1', 'p4')->assertUnprocessable();
    assertDatabaseCount('supplier_payments', 2);
});

test('an order with goods or money against it cannot be cancelled', function () {
    $p = buyer();

    $paid = placed($p);
    payment($p, $paid, '100000')->assertCreated();
    actingAs($p['manager'])->postJson(orders($p['a'], "/{$paid}/cancel"), ['reason' => 'Batal'])->assertStatus(409);

    $plain = placed($p);
    actingAs($p['manager'])->postJson(orders($p['a'], "/{$plain}/cancel"), [])->assertUnprocessable();
    actingAs($p['manager'])->postJson(orders($p['a'], "/{$plain}/cancel"), ['reason' => 'Batal'])->assertOk()->assertJsonPath('data.status', 'cancelled');
    delivery($p, $plain, '1', 'late')->assertStatus(409);
});

test('purchasing is limited to the branch and to those allowed', function () {
    $p = buyer();
    $id = placed($p);
    $cashier = staff(RoleName::Cashier, $p['organization'], $p['a']);
    $barista = staff(RoleName::Barista, $p['organization'], $p['a']);
    $otherBranch = staff(RoleName::Manager, $p['organization'], $p['b']);

    foreach ([$cashier, $barista] as $user) {
        actingAs($user)->getJson(orders($p['a']))->assertForbidden();
        actingAs($user)->postJson(orders($p['a'], "/{$id}/submit"))->assertForbidden();
        delivery([...$p, 'manager' => $user], $id, '1')->assertForbidden();
    }

    // A manager of another branch cannot reach this branch or its orders.
    actingAs($otherBranch)->getJson(orders($p['a']))->assertNotFound();
    actingAs($otherBranch)->getJson(orders($p['b'], "/{$id}"))->assertNotFound();

    // An order cannot be inactive-supplier'd or use another business's supplier.
    $foreign = supplier(business()['organization'], 'Asing');
    draft($p, overrides: ['supplier_id' => $foreign->id])->assertUnprocessable();

});

test('the list can be filtered by status', function () {
    $p = buyer();
    placed($p);
    draft($p)->assertCreated();

    actingAs($p['manager'])->getJson(orders($p['a']))->assertOk()->assertJsonCount(2, 'data');
    actingAs($p['manager'])->getJson(orders($p['a']).'?status=draft')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'draft');
});
