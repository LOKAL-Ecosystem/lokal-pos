<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Models\BranchInventory;
use App\Domain\Inventory\Models\Ingredient;
use App\Domain\Inventory\Models\StockMovement;
use Brick\Math\BigDecimal;

function ingredient(Organization $organization, string $name = 'Biji kopi', string $unit = 'g'): Ingredient
{
    $ingredient = new Ingredient(['name' => $name, 'unit' => $unit]);
    $ingredient->organization_id = $organization->id;
    $ingredient->save();

    return $ingredient;
}

/** @param list<array<string, mixed>> $items */
function enter(User $user, Branch $branch, string $type, array $items, ?string $key = null, ?string $note = 'catatan')
{
    return test()->actingAs($user)->postJson(
        "/api/v1/branches/{$branch->id}/stock-entries",
        ['type' => $type, 'note' => $note, 'items' => $items],
        ['Idempotency-Key' => $key ?? uniqid('key', true)],
    );
}

/** @return array<string, mixed> */
function line(Ingredient $ingredient, string $quantity, string $unit = 'g', ?string $cost = null): array
{
    return ['ingredient_id' => $ingredient->id, 'quantity' => $quantity, 'unit' => $unit, 'total_cost' => $cost];
}

function balance(Branch $branch, Ingredient $ingredient): ?BranchInventory
{
    return BranchInventory::query()->where('branch_id', $branch->id)->where('ingredient_id', $ingredient->id)->first();
}

/** The promise of the ledger: it explains every balance. */
function expectLedgerToMatchBalances(): void
{
    foreach (BranchInventory::query()->get() as $stock) {
        $sum = StockMovement::query()
            ->where('branch_id', $stock->branch_id)
            ->where('ingredient_id', $stock->ingredient_id)
            ->get()
            ->reduce(fn (BigDecimal $total, StockMovement $m) => $total->plus($m->quantity), BigDecimal::of('0.000'));

        expect((string) $sum)->toBe($stock->quantity);
    }
}

test('stock in converts units and keeps a moving average cost', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $beans = ingredient($org);

    enter($owner, $a, 'manual_in', [line($beans, '2', 'kg', '300000')])->assertCreated();
    expect(balance($a, $beans)->quantity)->toBe('2000.000')
        ->and(balance($a, $beans)->average_cost)->toBe('150.000000');

    enter($owner, $a, 'manual_in', [line($beans, '1000', 'g', '210000')]);
    expect(balance($a, $beans)->average_cost)->toBe('170.000000');

    // Without a price, and on the way out, the average does not move.
    enter($owner, $a, 'manual_in', [line($beans, '1', 'kg')]);
    enter($owner, $a, 'waste', [line($beans, '500')]);
    expect(balance($a, $beans)->average_cost)->toBe('170.000000')
        ->and(balance($a, $beans)->quantity)->toBe('3500.000');

    expectLedgerToMatchBalances();
});

test('stock out beyond the balance is refused as a whole', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    [$beans, $milk] = [ingredient($org), ingredient($org, 'Susu', 'ml')];
    enter($owner, $a, 'manual_in', [line($beans, '100'), line($milk, '1', 'l')]);

    enter($owner, $a, 'manual_out', [line($milk, '100', 'ml'), line($beans, '101')])
        ->assertJsonValidationErrors(['items.1.quantity' => 'Stok Biji kopi tidak cukup. Tersedia 100 g.']);

    expect(balance($a, $milk)->quantity)->toBe('1000.000');
    $this->assertDatabaseCount('stock_entries', 1);
    expectLedgerToMatchBalances();
});

test('a branch that allows it can go negative', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $a->update(['allow_negative_stock' => true]);
    $beans = ingredient($org);

    enter($owner, $a, 'manual_out', [line($beans, '10')])->assertCreated();
    expect(balance($a, $beans)->quantity)->toBe('-10.000');

    // Buying into a shortfall takes the new price rather than blending it.
    enter($owner, $a, 'manual_in', [line($beans, '30', 'g', '3000')]);
    expect(balance($a, $beans)->average_cost)->toBe('100.000000');
});

test('a repeated request records the stock once', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $beans = ingredient($org);

    $first = enter($owner, $a, 'manual_in', [line($beans, '100')], 'same-key')->json('data.id');
    enter($owner, $a, 'manual_in', [line($beans, '100')], 'same-key')->assertCreated()->assertJsonPath('data.id', $first);
    expect(balance($a, $beans)->quantity)->toBe('100.000');

    enter($owner, $a, 'manual_in', [line($beans, '5')], 'same-key')->assertConflict();
});

test('entries are validated', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $beans = ingredient($org);
    $foreign = ingredient(Organization::factory()->create(), 'Asing');

    enter($owner, $a, 'manual_in', [line($beans, '1', 'l')])->assertJsonValidationErrors('items.0.unit');
    enter($owner, $a, 'manual_in', [line($beans, '0')])->assertJsonValidationErrors('items.0.quantity');
    enter($owner, $a, 'manual_in', [line($foreign, '1')])->assertJsonValidationErrors('items.0.ingredient_id');
    enter($owner, $a, 'waste', [line($beans, '1')], null, null)->assertJsonValidationErrors('note');
    enter($owner, $a, 'sale', [line($beans, '1')])->assertJsonValidationErrors('type');
    $this->actingAs($owner)->postJson("/api/v1/branches/{$a->id}/stock-entries", ['type' => 'manual_in', 'items' => [line($beans, '1')]])
        ->assertJsonValidationErrors('idempotency_key');
});

test('ledger lines cannot be changed', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    enter($owner, $a, 'manual_in', [line(ingredient($org), '1')]);

    StockMovement::query()->firstOrFail()->delete();
})->throws(LogicException::class);

test('stock is private to the branch and to stock keepers', function () {
    ['organization' => $org, 'a' => $a, 'b' => $b] = business();
    $manager = staff(RoleName::Manager, $org, $a);
    $cashier = staff(RoleName::Cashier, $org, $a);
    $beans = ingredient($org);

    $this->actingAs($manager)->getJson("/api/v1/branches/{$a->id}/inventory")->assertOk();
    $this->actingAs($manager)->getJson("/api/v1/branches/{$b->id}/inventory")->assertNotFound();
    enter($manager, $b, 'manual_in', [line($beans, '1')])->assertNotFound();

    $this->actingAs($cashier)->getJson("/api/v1/branches/{$a->id}/inventory")->assertForbidden();
    $this->actingAs($cashier)->getJson('/api/v1/ingredients')->assertForbidden();
    enter($cashier, $a, 'manual_in', [line($beans, '1')])->assertForbidden();

    $this->actingAs($manager)->postJson('/api/v1/ingredients', ['name' => 'Gula', 'unit' => 'g', 'is_active' => true])->assertForbidden();
});

test('the inventory list flags low stock and totals its value', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $beans = ingredient($org);
    enter($owner, $a, 'manual_in', [line($beans, '100', 'g', '15000')]);
    $this->actingAs($owner)->putJson("/api/v1/branches/{$a->id}/inventory/{$beans->id}", ['minimum_quantity' => '100'])->assertNoContent();

    $this->actingAs($owner)->getJson("/api/v1/branches/{$a->id}/inventory")
        ->assertJsonPath('data.0.is_low', true)
        ->assertJsonPath('data.0.value', '15000.00')
        ->assertJsonPath('meta.total_value', '15000.00')
        ->assertJsonPath('meta.low_count', 1);

    $this->actingAs($owner)->getJson("/api/v1/branches/{$a->id}/stock-movements")
        ->assertJsonPath('data.0.balance_after', '100.000')
        ->assertJsonPath('data.0.type_label', 'Stok masuk');
});

test('an adjustment changes stock only when someone else approves it', function () {
    ['organization' => $org, 'a' => $a, 'b' => $b, 'owner' => $owner] = business();
    $beans = ingredient($org);
    enter($owner, $a, 'manual_in', [line($beans, '1', 'kg')]);
    [$first, $second] = [staff(RoleName::Manager, $org, $a), staff(RoleName::Manager, $org, $a)];

    $url = "/api/v1/branches/{$a->id}/stock-adjustments";
    $id = $this->actingAs($first)->postJson($url, ['reason' => 'Tumpah', 'items' => [line($beans, '-0.2', 'kg')]])
        ->assertCreated()->assertJsonPath('data.items.0.quantity', '-200.000')->json('data.id');
    expect(balance($a, $beans)->quantity)->toBe('1000.000');

    $this->actingAs($first)->postJson("{$url}/{$id}/approve")->assertForbidden();
    $this->actingAs($owner)->postJson("/api/v1/branches/{$b->id}/stock-adjustments/{$id}/approve")->assertNotFound();
    $this->actingAs($second)->postJson("{$url}/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
    $this->actingAs($second)->postJson("{$url}/{$id}/approve")->assertConflict();

    expect(balance($a, $beans)->quantity)->toBe('800.000');
    expectLedgerToMatchBalances();
});

test('an adjustment that would go negative stays pending', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $beans = ingredient($org);
    $url = "/api/v1/branches/{$a->id}/stock-adjustments";
    $id = $this->actingAs($owner)->postJson($url, ['reason' => 'Koreksi', 'items' => [line($beans, '-5')]])->json('data.id');

    $this->actingAs($owner)->postJson("{$url}/{$id}/approve")->assertUnprocessable();
    $this->assertDatabaseHas('stock_adjustments', ['id' => $id, 'status' => 'pending']);

    $this->actingAs($owner)->postJson("{$url}/{$id}/reject", ['note' => 'Salah input'])->assertJsonPath('data.status', 'rejected');
});

test('an opname posts the counted difference and keeps movements made meanwhile', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    [$beans, $milk, $sugar] = [ingredient($org), ingredient($org, 'Susu', 'ml'), ingredient($org, 'Gula')];
    enter($owner, $a, 'manual_in', [line($beans, '1000'), line($milk, '2000', 'ml'), line($sugar, '500')]);
    $manager = staff(RoleName::Manager, $org, $a);
    $url = "/api/v1/branches/{$a->id}/stock-opnames";

    $id = $this->actingAs($manager)->postJson($url, [])->assertCreated()->json('data.id');
    $this->actingAs($manager)->postJson($url, [])->assertConflict();
    $this->actingAs($manager)->postJson("{$url}/{$id}/submit")->assertConflict();

    // Used while the count is going on.
    enter($manager, $a, 'manual_out', [line($beans, '100')]);

    $this->actingAs($manager)->putJson("{$url}/{$id}/items", ['items' => [
        ['ingredient_id' => $beans->id, 'quantity' => '0.95', 'unit' => 'kg'],
        ['ingredient_id' => $milk->id, 'quantity' => '2000', 'unit' => 'ml'],
        ['ingredient_id' => $sugar->id, 'quantity' => null, 'unit' => 'g'],
    ]])->assertOk();
    $this->actingAs($manager)->postJson("{$url}/{$id}/submit")->assertOk()->assertJsonPath('can.approve', false);
    $this->actingAs($manager)->postJson("{$url}/{$id}/approve")->assertForbidden();
    $this->actingAs($owner)->postJson("{$url}/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

    // 1000 at the start, 950 counted: -50 on top of the 100 used meanwhile.
    expect(balance($a, $beans)->quantity)->toBe('850.000')
        ->and(balance($a, $sugar)->quantity)->toBe('500.000');
    expect(StockMovement::query()->where('type', 'opname')->count())->toBe(1);
    expectLedgerToMatchBalances();
});

test('an ingredient with stock or history is protected', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $beans = ingredient($org);
    enter($owner, $a, 'manual_in', [line($beans, '10')]);
    $payload = ['name' => 'Biji kopi', 'unit' => 'ml', 'is_active' => true];

    $this->actingAs($owner)->putJson("/api/v1/ingredients/{$beans->id}", $payload)->assertJsonValidationErrors('unit');
    $this->actingAs($owner)->deleteJson("/api/v1/ingredients/{$beans->id}")->assertConflict();

    enter($owner, $a, 'manual_out', [line($beans, '10')]);
    $this->actingAs($owner)->deleteJson("/api/v1/ingredients/{$beans->id}")->assertNoContent();
    // The history still names it.
    $this->actingAs($owner)->getJson("/api/v1/branches/{$a->id}/stock-movements")->assertJsonPath('data.0.ingredient.name', 'Biji kopi');
});
