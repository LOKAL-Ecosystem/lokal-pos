<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\Refund;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

function profitFor($user, string $query = '')
{
    $day = businessDay();

    return actingAs($user)->getJson("/api/v1/reports/profit-loss?date_from={$day}&date_to={$day}{$query}");
}

/** A movement written straight to the ledger, for the kinds no screen records as a loss yet. */
function ledgerRow(array $shop, string $type, string $quantity, string $cost = '150'): void
{
    DB::table('stock_movements')->insert([
        'organization_id' => $shop['organization']->id, 'branch_id' => $shop['a']->id, 'ingredient_id' => $shop['beans']->id,
        'type' => $type, 'quantity' => $quantity, 'unit_cost' => $cost, 'balance_after' => 0,
        'reference_type' => 'stock_adjustment', 'reference_id' => random_int(1000, 999999), 'user_id' => $shop['owner']->id,
        'occurred_at' => now(),
    ]);
}

test('profit is what the sales earned less their cost, the losses and the spending', function () {
    $shop = sold();
    ['manager' => $manager, 'owner' => $owner, 'a' => $a, 'beans' => $beans] = $shop;
    $cogs = BigDecimal::of(Order::query()->firstOrFail()->cogs_total);
    expect($cogs->isPositive())->toBeTrue();

    earn($manager, $a)->assertCreated();
    enter($owner, $a, 'waste', [line($beans, '100')])->assertCreated();
    enter($owner, $a, 'expired', [line($beans, '10')], 'e1')->assertCreated();
    ledgerRow($shop, 'adjustment', '-20');
    ledgerRow($shop, 'adjustment', '50');
    ledgerRow($shop, 'opname', '-10');
    actingAs($owner)->postJson("/api/v1/branches/{$a->id}/expenses", [
        'expense_category_id' => expenseCategory($shop['organization'])->id, 'expense_date' => businessDay(), 'amount' => '250000', 'description' => 'Listrik',
    ], ['Idempotency-Key' => 'x1'])->assertCreated();
    // Waiting spending is not yet a cost.
    actingAs($manager)->postJson("/api/v1/branches/{$a->id}/expenses", [
        'expense_category_id' => expenseCategory($shop['organization'], 'Air')->id, 'expense_date' => businessDay(), 'amount' => '999999', 'description' => 'Belum',
    ], ['Idempotency-Key' => 'x2'])->assertCreated();

    $data = profitFor($manager)->assertOk()
        ->assertJsonPath('data.net_sales', '39600.00')
        ->assertJsonPath('data.cogs', (string) $cogs->toScale(2))
        ->assertJsonPath('data.other_income', '100000.00')
        ->assertJsonPath('data.inventory_losses.waste', '15000.00')
        ->assertJsonPath('data.inventory_losses.expired', '1500.00')
        ->assertJsonPath('data.inventory_losses.adjustments', '3000.00')
        ->assertJsonPath('data.inventory_losses.opname', '1500.00')
        ->assertJsonPath('data.inventory_losses.total', '21000.00')
        ->assertJsonPath('data.expenses.total', '250000.00')
        ->assertJsonCount(1, 'data.expenses.categories')
        ->assertJsonPath('data.expenses.categories.0.name', 'Listrik')
        ->assertJsonPath('data.branches', [])
        ->json('data');

    $gross = BigDecimal::of('39600')->minus($cogs);
    expect($data['gross_profit'])->toBe((string) $gross->toScale(2));

    $operating = $gross->plus($data['service_charge'])->plus('100000')->minus('21000')->minus('250000');
    expect($data['operating_profit'])->toBe((string) $operating->toScale(2));
});

test('restocked returns give their cost back and a voided sale leaves no cost', function () {
    $shop = sold();
    $cogs = BigDecimal::of(Order::query()->firstOrFail()->cogs_total);

    openCash($shop['manager'], register($shop['a'], 'Kasir 2'), '100000');
    reverse($shop, cashBack($shop, 1, restock: true))->assertCreated();
    $back = BigDecimal::of(Refund::query()->firstOrFail()->restocked_cost);
    expect($back->isPositive())->toBeTrue();

    profitFor($shop['manager'])->assertOk()->assertJsonPath('data.cogs', (string) $cogs->minus($back)->toScale(2));

    $other = sold();
    $item = $other['order']['items'][0]['id'];
    actingAs($other['manager']);
    reverse($other, ['type' => 'void', 'items' => [['order_item_id' => $item, 'restock' => false]]])->assertCreated();

    profitFor($other['manager'])->assertOk()
        ->assertJsonPath('data.net_sales', '0.00')
        ->assertJsonPath('data.cogs', '0.00')
        ->assertJsonPath('data.operating_profit', '0.00');
});

test('what is short on arrival at another branch counts as a loss at the sender', function () {
    $shop = sold();

    $id = DB::table('stock_transfers')->insertGetId([
        'organization_id' => $shop['organization']->id, 'from_branch_id' => $shop['a']->id, 'to_branch_id' => $shop['b']->id,
        'status' => 'received', 'requested_by' => $shop['owner']->id, 'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('stock_transfer_items')->insert([
        'stock_transfer_id' => $id, 'ingredient_id' => $shop['beans']->id,
        'quantity_requested' => 100, 'quantity_shipped' => 100, 'quantity_received' => 90, 'unit_cost' => '150',
    ]);

    profitFor($shop['owner'])->assertOk()
        ->assertJsonPath('data.inventory_losses.transfers', '1500.00')
        ->assertJsonPath('data.inventory_losses.total', '1500.00')
        // The owner sees two branches, so each gets its own line.
        ->assertJsonCount(2, 'data.branches');

    profitFor($shop['owner'], "&branch_ids[]={$shop['b']->id}")->assertOk()
        ->assertJsonPath('data.inventory_losses.transfers', '0.00')
        ->assertJsonPath('data.net_sales', '0.00');
});

test('the profit report is for those who see reports, and only for their branches', function () {
    $shop = sold();
    $elsewhere = staff(RoleName::Manager, $shop['organization'], $shop['b']);

    earn($shop['manager'], $shop['a'])->assertCreated();

    profitFor($shop['cashier'])->assertForbidden();
    profitFor($elsewhere)->assertOk()->assertJsonPath('data.other_income', '0.00')->assertJsonPath('data.net_sales', '0.00');
    profitFor($elsewhere, "&branch_ids[]={$shop['a']->id}")->assertOk()->assertJsonPath('data.net_sales', '0.00');
    profitFor($shop['owner'])->assertOk()->assertJsonPath('data.other_income', '100000.00');
    profitFor(business()['owner'])->assertOk()->assertJsonPath('data.operating_profit', '0.00');

    actingAs($shop['owner'])->getJson('/api/v1/reports/profit-loss?date_from=2026-02-01&date_to=2026-01-01')->assertUnprocessable();
});
