<?php

use App\Domain\Finance\Models\IncomeRecord;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;
use App\Domain\Purchasing\Actions\PurchaseWorkflow;
use App\Domain\Purchasing\Models\Supplier;
use Brick\Math\BigDecimal;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;

/** The day the business lives in, which is not always the UTC date. */
function businessDay(): string
{
    return now('Asia/Jakarta')->toDateString();
}

function incomesUrl(Branch $branch, string $path = ''): string
{
    return "/api/v1/branches/{$branch->id}/incomes{$path}";
}

/** @param array<string, mixed> $overrides */
function earn($by, Branch $branch, string $amount = '100000', string $key = 'i1', array $overrides = [])
{
    return actingAs($by)->postJson(incomesUrl($branch), [
        'income_date' => businessDay(),
        'amount' => $amount,
        'description' => 'Sewa tempat bazar',
        'payer' => 'Panitia',
        ...$overrides,
    ], ['Idempotency-Key' => $key]);
}

function cashFlowFor($user, string $query = '')
{
    $day = businessDay();

    return actingAs($user)->getJson("/api/v1/reports/cash-flow?date_from={$day}&date_to={$day}{$query}");
}

test('other income is recorded by managers, once, and every change is logged', function () {
    $shop = sold();
    $manager = $shop['manager'];

    $id = earn($manager, $shop['a'])->assertCreated()->assertJsonPath('data.amount', '100000.00')->assertJsonPath('data.payer', 'Panitia')->json('data.id');
    earn($manager, $shop['a'])->assertOk();
    earn($manager, $shop['a'], '5')->assertStatus(409);
    assertDatabaseCount('income_records', 1);

    actingAs($manager)->putJson(incomesUrl($shop['a'], "/{$id}"), [
        'income_date' => businessDay(), 'amount' => '120000.50', 'description' => 'Sewa bazar dua hari',
    ])->assertOk()->assertJsonPath('data.amount', '120000.50')->assertJsonPath('data.payer', null);
    $this->assertDatabaseHas('activity_logs', ['action' => 'income.updated']);

    actingAs($manager)->getJson(incomesUrl($shop['a']))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);

    actingAs($manager)->deleteJson(incomesUrl($shop['a'], "/{$id}"))->assertNoContent();
    assertDatabaseCount('income_records', 0);
    $this->assertDatabaseHas('activity_logs', ['action' => 'income.deleted']);
});

test('other income is validated and kept inside its branch and role', function () {
    $shop = sold();
    $manager = $shop['manager'];
    $elsewhere = staff(RoleName::Manager, $shop['organization'], $shop['b']);

    earn($shop['cashier'], $shop['a'])->assertForbidden();
    actingAs($shop['cashier'])->getJson(incomesUrl($shop['a']))->assertForbidden();
    earn($manager, $shop['a'], '0', 'v1')->assertUnprocessable()->assertJsonValidationErrors('amount');
    earn($manager, $shop['a'], '1.005', 'v2')->assertUnprocessable()->assertJsonValidationErrors('amount');
    earn($manager, $shop['a'], key: 'v3', overrides: ['income_date' => now()->addWeek()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('income_date');
    actingAs($manager)->postJson(incomesUrl($shop['a']), ['income_date' => businessDay(), 'amount' => '1', 'description' => 'x'])->assertUnprocessable();

    $id = earn($manager, $shop['a'], key: 'ok')->json('data.id');
    actingAs($elsewhere)->getJson(incomesUrl($shop['a']))->assertNotFound();
    actingAs($elsewhere)->deleteJson(incomesUrl($shop['b'], "/{$id}"))->assertNotFound();
    expect(IncomeRecord::query()->count())->toBe(1);
});

test('the cash flow gathers what came in and what went out, on the day it happened', function () {
    $shop = sold();
    ['manager' => $manager, 'owner' => $owner, 'organization' => $org, 'a' => $a] = $shop;
    $day = businessDay();

    // Money in: the Rp45.700 cash sale, then Rp100.000 of other income.
    earn($manager, $a)->assertCreated();

    // Money out: a refund of one coffee, approved spending, and a payment to a supplier.
    // A cash refund leaves the drawer of whoever hands it over.
    openCash($manager, register($a, 'Kasir 2'), '100000');
    $refund = reverse($shop, cashBack($shop, 1))->assertCreated()->json('data.amount');
    $category = expenseCategory($org);
    actingAs($owner)->postJson("/api/v1/branches/{$a->id}/expenses", [
        'expense_category_id' => $category->id, 'expense_date' => $day, 'amount' => '250000', 'description' => 'Listrik',
    ], ['Idempotency-Key' => 'x1'])->assertCreated();
    // Neither waiting nor rejected spending has left the till.
    actingAs($manager)->postJson("/api/v1/branches/{$a->id}/expenses", [
        'expense_category_id' => $category->id, 'expense_date' => $day, 'amount' => '999999', 'description' => 'Belum disetujui',
    ], ['Idempotency-Key' => 'x2'])->assertCreated();

    $supplier = (new Supplier)->forceFill(['organization_id' => $org->id, 'name' => 'Pemasok', 'is_active' => true]);
    $supplier->save();
    $workflow = app(PurchaseWorkflow::class);
    $order = $workflow->create($a, $manager, $supplier->id, null, null, [['ingredient_id' => $shop['beans']->id, 'quantity' => BigDecimal::of(1000), 'unit_cost' => BigDecimal::of(300)]]);
    $workflow->submit($order, $manager);
    $workflow->pay($order, $manager, BigDecimal::of(120000), 'bank_transfer', null, null, 'p1');

    $in = BigDecimal::of('45700')->plus('100000');
    $out = BigDecimal::of($refund)->plus('250000')->plus('120000');

    cashFlowFor($manager)->assertOk()
        ->assertJsonPath('data.inflows.sales', '45700.00')
        ->assertJsonPath('data.inflows.other_income', '100000.00')
        ->assertJsonPath('data.inflows.total', (string) $in->toScale(2))
        ->assertJsonPath('data.outflows.refunds', $refund)
        ->assertJsonPath('data.outflows.expenses', '250000.00')
        ->assertJsonPath('data.outflows.supplier_payments', '120000.00')
        ->assertJsonPath('data.outflows.total', (string) $out->toScale(2))
        ->assertJsonPath('data.net', (string) $in->minus($out)->toScale(2))
        ->assertJsonPath('data.inflows.payment_methods.0.method', 'cash')
        ->assertJsonPath('data.daily.0.date', $day)
        ->assertJsonPath('data.daily.0.net', (string) $in->minus($out)->toScale(2))
        ->assertJsonCount(1, 'data.branches')
        ->assertJsonPath('data.branches.0.name', $a->name);
});

test('a voided sale and a day outside the range do not count', function () {
    $shop = sold();
    $manager = $shop['manager'];

    $item = $shop['order']['items'][0]['id'];
    actingAs($manager);
    reverse($shop, ['type' => 'void', 'items' => [['order_item_id' => $item, 'restock' => false]]])->assertCreated();
    earn($manager, $shop['a'], key: 'old', overrides: ['income_date' => now('Asia/Jakarta')->subDays(3)->toDateString()])->assertCreated();

    cashFlowFor($manager)->assertOk()
        ->assertJsonPath('data.inflows.sales', '0.00')
        ->assertJsonPath('data.inflows.other_income', '0.00')
        ->assertJsonPath('data.outflows.total', '0.00')
        ->assertJsonPath('data.net', '0.00')
        ->assertJsonCount(0, 'data.daily');
});

test('the report is for those who see reports, and only for their branches', function () {
    $shop = sold();
    $elsewhere = staff(RoleName::Manager, $shop['organization'], $shop['b']);
    $outsider = business();

    earn($shop['manager'], $shop['a'])->assertCreated();

    cashFlowFor($shop['cashier'])->assertForbidden();
    // Another branch's manager sees their own branch only, however it is asked.
    cashFlowFor($elsewhere)->assertOk()->assertJsonPath('data.inflows.other_income', '0.00');
    cashFlowFor($elsewhere, "&branch_ids[]={$shop['a']->id}")->assertOk()->assertJsonPath('data.inflows.other_income', '0.00');
    // The owner sees all of it, or one branch of it.
    cashFlowFor($shop['owner'])->assertOk()->assertJsonPath('data.inflows.other_income', '100000.00');
    cashFlowFor($shop['owner'], "&branch_ids[]={$shop['b']->id}")->assertOk()->assertJsonPath('data.inflows.other_income', '0.00');
    // Another business sees nothing of it.
    cashFlowFor($outsider['owner'])->assertOk()->assertJsonPath('data.inflows.total', '0.00');

    actingAs($shop['owner'])->getJson('/api/v1/reports/cash-flow?date_from=2026-02-01&date_to=2026-01-01')->assertUnprocessable();
    actingAs($shop['owner'])->getJson('/api/v1/reports/cash-flow?date_from=2024-01-01&date_to=2026-01-01')->assertUnprocessable();
});
