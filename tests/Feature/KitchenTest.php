<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Sales\Models\Order;
use App\Support\Audit\ActivityLog;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

function kitchenUrl(int $branch, string $path = ''): string
{
    return "/api/v1/branches/{$branch}/kitchen/orders{$path}";
}

/** @return array<string, mixed> */
function move(array $shop, int $order, string $from, string $to)
{
    return patchJson(kitchenUrl($shop['a']->id, "/{$order}/status"), ['from' => $from, 'status' => $to]);
}

test('a paid order waits in the queue and moves through the kitchen steps', function () {
    $shop = shop();
    $id = checkout($shop, sale($shop))->assertCreated()->json('data.id');
    $barista = staff(RoleName::Barista, $shop['organization'], $shop['a']);

    actingAs($barista);
    getJson(kitchenUrl($shop['a']->id))->assertOk()
        ->assertJsonPath('data.0.id', $id)
        ->assertJsonPath('data.0.status', 'confirmed')
        ->assertJsonPath('data.0.paid', true)
        ->assertJsonPath('data.0.items.0.product_name', 'Es Kopi Susu')
        ->assertJsonPath('data.0.items.0.quantity', 2)
        ->assertJsonStructure(['now']);

    move($shop, $id, 'confirmed', 'preparing')->assertOk()->assertJsonPath('data.status', 'preparing');
    // Another screen sending the same step changes nothing.
    move($shop, $id, 'confirmed', 'preparing')->assertOk();
    // One that missed it cannot take the order back to where it was.
    move($shop, $id, 'confirmed', 'confirmed')->assertStatus(409);
    // Steps cannot be skipped.
    move($shop, $id, 'preparing', 'completed')->assertStatus(422);
    move($shop, $id, 'preparing', 'ready')->assertOk();
    expect(Order::query()->findOrFail($id)->ready_at)->not->toBeNull();

    // A mistake is corrected one step back, and the timers follow.
    move($shop, $id, 'ready', 'preparing')->assertOk();
    expect(Order::query()->findOrFail($id)->ready_at)->toBeNull();
    move($shop, $id, 'preparing', 'ready')->assertOk();
    move($shop, $id, 'ready', 'completed')->assertOk();

    getJson(kitchenUrl($shop['a']->id))->assertJsonCount(0, 'data');
    move($shop, $id, 'completed', 'ready')->assertStatus(422);
    expect(Order::query()->findOrFail($id)->completed_at)->not->toBeNull()
        ->and(ActivityLog::query()->where('action', 'order.kitchen_status')->count())->toBe(5);
});

test('only what must be made is shown, and an unpaid bill is shown at once', function () {
    $shop = shop();
    Product::query()->whereKey($shop['product']['id'])->update(['needs_preparation' => false]);

    // Nothing to make: finished the moment it is sold, and never queued.
    checkout($shop, sale($shop))->assertCreated()->assertJsonPath('data.status', 'completed');
    actingAs($shop['cashier']);
    getJson(kitchenUrl($shop['a']->id))->assertJsonCount(0, 'data');

    Product::query()->whereKey($shop['product']['id'])->update(['needs_preparation' => true]);
    ['id' => $id] = openBill($shop);

    getJson(kitchenUrl($shop['a']->id))
        ->assertJsonPath('data.0.id', $id)
        ->assertJsonPath('data.0.paid', false)
        ->assertJsonPath('data.0.table', 'Meja 1');
});

test('priority orders come first, then the oldest', function () {
    $shop = shop();
    $first = checkout($shop, sale($shop))->json('data.id');
    $second = checkout($shop, sale($shop))->json('data.id');
    actingAs($shop['cashier']);

    getJson(kitchenUrl($shop['a']->id))->assertJsonPath('data.0.id', $first)->assertJsonPath('data.1.id', $second);

    patchJson(kitchenUrl($shop['a']->id, "/{$second}/priority"), ['priority' => true])->assertOk();
    getJson(kitchenUrl($shop['a']->id))->assertJsonPath('data.0.id', $second)->assertJsonPath('data.0.priority', true);
    patchJson(kitchenUrl($shop['a']->id, "/{$second}/priority"), [])->assertJsonValidationErrors('priority');
});

test('a cancelled or voided order leaves the queue, and an added item brings it back', function () {
    $shop = shop();
    ['id' => $bill] = openBill($shop);
    $paid = checkout($shop, sale($shop))->json('data.id');
    actingAs($shop['owner']);

    move($shop, $bill, 'confirmed', 'preparing')->assertOk();
    move($shop, $bill, 'preparing', 'ready')->assertOk();
    postJson(ordersUrl($shop['a']->id, "/{$bill}/items"), ['items' => [['variant_id' => $shop['variant'], 'quantity' => 1]]], ['Idempotency-Key' => 'more'])->assertOk();
    getJson(kitchenUrl($shop['a']->id))->assertJsonPath('data.0.id', $bill)->assertJsonPath('data.0.status', 'confirmed');

    postJson(ordersUrl($shop['a']->id, "/{$bill}/cancel"), ['reason' => 'Tamu pergi', 'wasted' => false], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
    move($shop, $bill, 'confirmed', 'preparing')->assertStatus(409);
    postJson(ordersUrl($shop['a']->id, "/{$paid}/refunds"), ['type' => 'void', 'reason' => 'Dobel'], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    getJson(kitchenUrl($shop['a']->id))->assertJsonCount(0, 'data');
});

test('the kitchen is for staff of the branch only', function () {
    $shop = shop();
    $id = checkout($shop, sale($shop))->json('data.id');
    $outsider = staff(RoleName::Barista, $shop['organization'], $shop['b']);

    actingAs($outsider);
    getJson(kitchenUrl($shop['a']->id))->assertNotFound();
    move($shop, $id, 'confirmed', 'preparing')->assertNotFound();
    patchJson(kitchenUrl($shop['a']->id, "/{$id}/priority"), ['priority' => true])->assertNotFound();

    // The branch of the order must match the branch of the URL.
    patchJson(kitchenUrl($shop['b']->id, "/{$id}/status"), ['from' => 'confirmed', 'status' => 'preparing'])->assertNotFound();
    expect(Order::query()->findOrFail($id)->status->value)->toBe('confirmed');

    // Cancelling is not a kitchen step.
    actingAs(staff(RoleName::Barista, $shop['organization'], $shop['a']));
    move($shop, $id, 'confirmed', 'cancelled')->assertJsonValidationErrors('status');
});
