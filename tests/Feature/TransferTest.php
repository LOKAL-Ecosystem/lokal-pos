<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockTransfer;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * Branch A is short of beans and asks branch B, which holds 1,000 g at Rp150 a gram.
 *
 * @return array<string, mixed>
 */
function twoBranches(): array
{
    $business = business();
    ['organization' => $org, 'a' => $a, 'b' => $b, 'owner' => $owner] = $business;
    $beans = ingredient($org);
    enter($owner, $b, 'manual_in', [line($beans, '1000', 'g', '150000')])->assertCreated();

    return [...$business, 'beans' => $beans, 'askers' => staff(RoleName::Manager, $org, $a), 'senders' => staff(RoleName::Manager, $org, $b)];
}

function transfers(Branch $branch, string $path = ''): string
{
    return "/api/v1/branches/{$branch->id}/stock-transfers{$path}";
}

/** @param array<string, mixed> $overrides */
function askFor(array $t, string $quantity = '500', array $overrides = [])
{
    return actingAs($t['askers'])->postJson(transfers($t['a']), [
        'from_branch_id' => $t['b']->id,
        'note' => 'Stok akhir pekan',
        'items' => [['ingredient_id' => $t['beans']->id, 'quantity' => $quantity, 'unit' => 'g']],
        ...$overrides,
    ]);
}

/** @param list<array{ingredient_id: int, quantity: string, unit: string}>|null $items */
function sendOut(array $t, int $id, ?array $items = null)
{
    return actingAs($t['senders'])->postJson(transfers($t['b'], "/{$id}/ship"), $items === null ? [] : ['items' => $items]);
}

function arrived(array $t, int $id, string $quantity, ?string $note = null)
{
    return actingAs($t['askers'])->postJson(transfers($t['a'], "/{$id}/receive"), [
        'items' => [['ingredient_id' => $t['beans']->id, 'quantity' => $quantity, 'unit' => 'g']],
        'note' => $note,
    ]);
}

test('stock leaves the sender when shipped and joins the receiver when received', function () {
    $t = twoBranches();

    $id = askFor($t)->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.direction', 'incoming')
        ->assertJsonPath('data.from', 'Cabang B')
        ->json('data.id');

    // Only the branch that holds the stock decides, and it is not the asker's call.
    actingAs($t['askers'])->postJson(transfers($t['a'], "/{$id}/approve"))->assertNotFound();
    actingAs($t['senders'])->postJson(transfers($t['b'], "/{$id}/ship"))->assertStatus(409);

    actingAs($t['senders'])->postJson(transfers($t['b'], "/{$id}/approve"))->assertOk()->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.direction', 'outgoing')->assertJsonPath('can.ship', true);
    // Nothing has moved yet.
    expect(balance($t['b'], $t['beans'])->quantity)->toBe('1000.000')->and(balance($t['a'], $t['beans']))->toBeNull();

    sendOut($t, $id, [['ingredient_id' => $t['beans']->id, 'quantity' => '400', 'unit' => 'g']])->assertOk()->assertJsonPath('data.status', 'shipped');
    // In transit: gone from B, not yet in A.
    expect(balance($t['b'], $t['beans'])->quantity)->toBe('600.000')->and(balance($t['a'], $t['beans']))->toBeNull();

    // 20 g went missing on the way, and the receiver says so.
    arrived($t, $id, '380')->assertJsonValidationErrors('note');
    expect(balance($t['a'], $t['beans']))->toBeNull();
    arrived($t, $id, '380', 'Kemasan bocor')->assertOk()
        ->assertJsonPath('data.status', 'received')
        ->assertJsonPath('data.items.0.shipped', '400.000')
        ->assertJsonPath('data.items.0.received', '380.000')
        ->assertJsonPath('data.items.0.lost', '20.000');

    // The receiver takes it over at the sender's cost.
    expect(balance($t['a'], $t['beans'])->quantity)->toBe('380.000')
        ->and(balance($t['a'], $t['beans'])->average_cost)->toBe('150.000000')
        ->and(StockMovement::query()->whereIn('type', ['transfer_out', 'transfer_in'])->count())->toBe(2);
    expectLedgerToMatchBalances();
});

test('every step happens once', function () {
    $t = twoBranches();
    $id = askFor($t)->json('data.id');

    actingAs($t['senders'])->postJson(transfers($t['b'], "/{$id}/approve"))->assertOk();
    actingAs($t['senders'])->postJson(transfers($t['b'], "/{$id}/approve"))->assertStatus(409);
    actingAs($t['senders'])->postJson(transfers($t['b'], "/{$id}/reject"), ['note' => 'x'])->assertStatus(409);
    arrived($t, $id, '10')->assertStatus(409);

    sendOut($t, $id)->assertOk();
    sendOut($t, $id)->assertStatus(409);
    arrived($t, $id, '500')->assertOk();
    arrived($t, $id, '500')->assertStatus(409);

    expect(StockMovement::query()->whereIn('type', ['transfer_out', 'transfer_in'])->count())->toBe(2)
        ->and(balance($t['a'], $t['beans'])->quantity)->toBe('500.000');
    expectLedgerToMatchBalances();
});

test('a transfer cannot send more than the sender holds or than was asked', function () {
    $t = twoBranches();
    $id = askFor($t, '2000')->assertCreated()->json('data.id');
    actingAs($t['senders'])->postJson(transfers($t['b'], "/{$id}/approve"))->assertOk();

    sendOut($t, $id)->assertJsonValidationErrors('items');
    sendOut($t, $id, [['ingredient_id' => $t['beans']->id, 'quantity' => '2500', 'unit' => 'g']])->assertJsonValidationErrors('items');
    sendOut($t, $id, [['ingredient_id' => $t['beans']->id, 'quantity' => '0', 'unit' => 'g']])->assertJsonValidationErrors('items');
    expect(StockTransfer::query()->findOrFail($id)->status->value)->toBe('approved')
        ->and(balance($t['b'], $t['beans'])->quantity)->toBe('1000.000');

    sendOut($t, $id, [['ingredient_id' => $t['beans']->id, 'quantity' => '1', 'unit' => 'kg']])->assertOk();
    arrived($t, $id, '1001')->assertJsonValidationErrors('items');
    arrived($t, $id, '1000')->assertOk();
    expectLedgerToMatchBalances();
});

test('a rejected request moves nothing', function () {
    $t = twoBranches();
    $id = askFor($t)->json('data.id');

    actingAs($t['senders'])->postJson(transfers($t['b'], "/{$id}/reject"))->assertJsonValidationErrors('note');
    actingAs($t['senders'])->postJson(transfers($t['b'], "/{$id}/reject"), ['note' => 'Stok sendiri tipis'])
        ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.decision_note', 'Stok sendiri tipis');
    sendOut($t, $id)->assertStatus(409);
    assertDatabaseCount('stock_movements', 1);
});

test('nobody approves their own request except the owner', function () {
    $t = twoBranches();
    $both = staff(RoleName::Manager, $t['organization'], $t['a'], $t['b']);

    $id = actingAs($both)->postJson(transfers($t['a']), [
        'from_branch_id' => $t['b']->id, 'items' => [['ingredient_id' => $t['beans']->id, 'quantity' => '10', 'unit' => 'g']],
    ])->assertCreated()->json('data.id');

    actingAs($both)->postJson(transfers($t['b'], "/{$id}/approve"))->assertForbidden();
    actingAs($t['owner'])->postJson(transfers($t['b'], "/{$id}/approve"))->assertOk();
});

test('transfers are visible only to the two branches', function () {
    $t = twoBranches();
    $id = askFor($t)->json('data.id');
    $other = Branch::factory()->for($t['organization'])->create(['code' => 'C']);

    actingAs($t['senders']);
    getJson(transfers($t['b']))->assertOk()->assertJsonPath('data.0.direction', 'outgoing');
    getJson(transfers($t['b'], "/{$id}"))->assertOk();

    // Not their branch, or a branch the transfer does not involve.
    getJson(transfers($t['a'], "/{$id}"))->assertNotFound();
    actingAs(staff(RoleName::Manager, $t['organization'], $other));
    getJson(transfers($other, "/{$id}"))->assertNotFound();
    getJson(transfers($other))->assertOk()->assertJsonCount(0, 'data');
    postJson(transfers($other, "/{$id}/approve"))->assertNotFound();

    // A cashier neither asks nor ships.
    actingAs(staff(RoleName::Cashier, $t['organization'], $t['a']));
    postJson(transfers($t['a']), ['from_branch_id' => $t['b']->id, 'items' => []])->assertForbidden();
});

test('a request names another active branch of the same business', function () {
    $t = twoBranches();

    askFor($t, '10', ['from_branch_id' => $t['a']->id])->assertJsonValidationErrors('from_branch_id');
    askFor($t, '10', ['from_branch_id' => Branch::factory()->create()->id])->assertJsonValidationErrors('from_branch_id');
    askFor($t, '0')->assertJsonValidationErrors('items.0.quantity');

    $t['b']->update(['is_active' => false]);
    askFor($t, '10')->assertJsonValidationErrors('from_branch_id');

    actingAs($t['askers'])->getJson(transfers($t['a'], '/sources'))->assertOk()->assertJsonCount(0, 'data');
    $t['b']->update(['is_active' => true]);
    actingAs($t['askers'])->getJson(transfers($t['a'], '/sources'))->assertOk()->assertJsonPath('data.0.name', 'Cabang B');
});
