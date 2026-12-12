<?php

use App\Domain\Finance\Models\Expense;
use App\Domain\Finance\Models\ExpenseCategory;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;

function expenseCategory($organization, string $name = 'Listrik'): ExpenseCategory
{
    $category = new ExpenseCategory;
    $category->forceFill(['organization_id' => $organization->id, 'name' => $name, 'is_active' => true])->save();

    return $category;
}

/** @return array<string, mixed> */
function spenders(): array
{
    $business = business();
    ['organization' => $org, 'a' => $a, 'b' => $b] = $business;

    return [
        ...$business,
        'category' => expenseCategory($org),
        'manager' => staff(RoleName::Manager, $org, $a),
        'second' => staff(RoleName::Manager, $org, $a),
        'admin' => staff(RoleName::Admin, $org, $a),
        'cashier' => staff(RoleName::Cashier, $org, $a),
        'elsewhere' => staff(RoleName::Manager, $org, $b),
    ];
}

function spendings(Branch $branch, string $path = ''): string
{
    return "/api/v1/branches/{$branch->id}/expenses{$path}";
}

/** @param array<string, mixed> $overrides */
function spend(array $s, $by, string $amount = '250000', string $key = 'e1', array $overrides = [])
{
    return actingAs($by)->postJson(spendings($s['a']), [
        'expense_category_id' => $s['category']->id,
        'expense_date' => now()->toDateString(),
        'amount' => $amount,
        'description' => 'Tagihan listrik',
        'payee' => 'PLN',
        ...$overrides,
    ], ['Idempotency-Key' => $key]);
}

test('a manager records an expense that waits for someone else', function () {
    $s = spenders();

    spend($s, $s['manager'])->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.amount', '250000.00')
        ->assertJsonPath('data.category', 'Listrik')
        ->assertJsonPath('data.can.edit', true)
        // The one who recorded it cannot approve it.
        ->assertJsonPath('data.can.approve', false);

    actingAs($s['cashier'])->getJson(spendings($s['a']))->assertForbidden();
    spend($s, $s['cashier'], key: 'c1')->assertForbidden();
});

test('an owner needs no approval', function () {
    $s = spenders();

    spend($s, $s['owner'])->assertCreated()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.decided_by', $s['owner']->name);
});

test('someone else approves, never the author, and managers stop at the limit', function () {
    $s = spenders();
    $id = spend($s, $s['manager'])->assertCreated()->json('data.id');

    actingAs($s['manager'])->postJson(spendings($s['a'], "/{$id}/approve"))->assertForbidden();
    actingAs($s['cashier'])->postJson(spendings($s['a'], "/{$id}/approve"))->assertForbidden();
    actingAs($s['second'])->postJson(spendings($s['a'], "/{$id}/approve"))->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.decided_by', $s['second']->name);
    // Decided once.
    actingAs($s['second'])->postJson(spendings($s['a'], "/{$id}/approve"))->assertStatus(409);

    $big = spend($s, $s['manager'], '1000001', 'big')->assertCreated()->json('data.id');
    actingAs($s['second'])->getJson(spendings($s['a'], "/{$big}"))->assertJsonPath('data.can.approve', false);
    actingAs($s['second'])->postJson(spendings($s['a'], "/{$big}/approve"))->assertForbidden();
    actingAs($s['admin'])->postJson(spendings($s['a'], "/{$big}/approve"))->assertOk()->assertJsonPath('data.status', 'approved');

    // Exactly at the limit is still a manager's call.
    $edge = spend($s, $s['manager'], '1000000', 'edge')->assertCreated()->json('data.id');
    actingAs($s['second'])->postJson(spendings($s['a'], "/{$edge}/approve"))->assertOk();
});

test('a rejection needs a reason and ends the expense', function () {
    $s = spenders();
    $id = spend($s, $s['manager'])->json('data.id');

    actingAs($s['second'])->postJson(spendings($s['a'], "/{$id}/reject"), [])->assertUnprocessable();
    actingAs($s['second'])->postJson(spendings($s['a'], "/{$id}/reject"), ['note' => 'Tanpa nota'])->assertOk()
        ->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.decision_note', 'Tanpa nota');
    actingAs($s['second'])->postJson(spendings($s['a'], "/{$id}/approve"))->assertStatus(409);
    actingAs($s['manager'])->putJson(spendings($s['a'], "/{$id}"), [
        'expense_category_id' => $s['category']->id, 'expense_date' => now()->toDateString(), 'amount' => '1', 'description' => 'x',
    ])->assertStatus(409);
    actingAs($s['manager'])->deleteJson(spendings($s['a'], "/{$id}"))->assertStatus(409);
});

test('a pending expense can be changed or withdrawn', function () {
    $s = spenders();
    $id = spend($s, $s['manager'])->json('data.id');

    actingAs($s['manager'])->putJson(spendings($s['a'], "/{$id}"), [
        'expense_category_id' => $s['category']->id, 'expense_date' => now()->toDateString(), 'amount' => '300000.50', 'description' => 'Revisi', 'payee' => null,
    ])->assertOk()->assertJsonPath('data.amount', '300000.50')->assertJsonPath('data.description', 'Revisi');

    actingAs($s['manager'])->deleteJson(spendings($s['a'], "/{$id}"))->assertNoContent();
    assertDatabaseCount('expenses', 0);
    $this->assertDatabaseHas('activity_logs', ['action' => 'expense.deleted']);
});

test('sending the same expense twice records it once', function () {
    $s = spenders();

    spend($s, $s['manager'], key: 'same')->assertCreated();
    spend($s, $s['manager'], key: 'same')->assertOk();
    spend($s, $s['manager'], '999', key: 'same')->assertStatus(409);
    assertDatabaseCount('expenses', 1);

    actingAs($s['manager'])->postJson(spendings($s['a']), [
        'expense_category_id' => $s['category']->id, 'expense_date' => now()->toDateString(), 'amount' => '1', 'description' => 'x',
    ])->assertUnprocessable();
});

test('amounts, dates and categories are validated', function () {
    $s = spenders();
    $inactive = expenseCategory($s['organization'], 'Lama');
    $inactive->forceFill(['is_active' => false])->save();
    $foreign = expenseCategory(business()['organization'], 'Asing');

    spend($s, $s['manager'], '0', 'v1')->assertUnprocessable()->assertJsonValidationErrors('amount');
    spend($s, $s['manager'], '10.555', 'v2')->assertUnprocessable()->assertJsonValidationErrors('amount');
    spend($s, $s['manager'], key: 'v3', overrides: ['expense_date' => now()->addWeek()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('expense_date');
    spend($s, $s['manager'], key: 'v4', overrides: ['expense_category_id' => $inactive->id])->assertUnprocessable()->assertJsonValidationErrors('expense_category_id');
    spend($s, $s['manager'], key: 'v5', overrides: ['expense_category_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('expense_category_id');
    assertDatabaseCount('expenses', 0);
});

test('expenses stay inside their branch', function () {
    $s = spenders();
    $id = spend($s, $s['manager'])->json('data.id');

    actingAs($s['elsewhere'])->getJson(spendings($s['a']))->assertNotFound();
    actingAs($s['elsewhere'])->getJson(spendings($s['b'], "/{$id}"))->assertNotFound();
    actingAs($s['elsewhere'])->postJson(spendings($s['b'], "/{$id}/approve"))->assertNotFound();
    // The same id reached through the right branch of someone else.
    actingAs($s['owner'])->getJson(spendings($s['b'], "/{$id}"))->assertNotFound();
});

test('receipts attach to a pending expense and are served only to those who may see them', function () {
    Storage::fake('local');
    $s = spenders();
    $id = spend($s, $s['manager'])->json('data.id');

    $response = actingAs($s['manager'])->post(spendings($s['a'], "/{$id}/attachments"), ['file' => UploadedFile::fake()->image('nota.jpg')], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonCount(1, 'data.attachments');
    $file = $response->json('data.attachments.0');
    expect($file['name'])->toBe('nota.jpg');

    actingAs($s['manager'])->get(spendings($s['a'], "/{$id}/attachments/{$file['id']}"))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    actingAs($s['cashier'])->get(spendings($s['a'], "/{$id}/attachments/{$file['id']}"))->assertForbidden();
    actingAs($s['elsewhere'])->get(spendings($s['a'], "/{$id}/attachments/{$file['id']}"))->assertNotFound();

    // Only receipts: no scripts, nothing huge.
    actingAs($s['manager'])->post(spendings($s['a'], "/{$id}/attachments"), ['file' => UploadedFile::fake()->create('x.php', 1, 'application/x-php')], ['Accept' => 'application/json'])->assertUnprocessable();
    actingAs($s['manager'])->post(spendings($s['a'], "/{$id}/attachments"), ['file' => UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();

    actingAs($s['manager'])->deleteJson(spendings($s['a'], "/{$id}/attachments/{$file['id']}"))->assertOk()->assertJsonCount(0, 'data.attachments');
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('attachments are limited in number and frozen once decided', function () {
    Storage::fake('local');
    $s = spenders();
    $id = spend($s, $s['manager'])->json('data.id');

    foreach (range(1, 5) as $i) {
        actingAs($s['manager'])->post(spendings($s['a'], "/{$id}/attachments"), ['file' => UploadedFile::fake()->image("n{$i}.png")], ['Accept' => 'application/json'])->assertCreated();
    }
    actingAs($s['manager'])->post(spendings($s['a'], "/{$id}/attachments"), ['file' => UploadedFile::fake()->image('n6.png')], ['Accept' => 'application/json'])->assertUnprocessable();

    actingAs($s['second'])->postJson(spendings($s['a'], "/{$id}/approve"))->assertOk();
    actingAs($s['manager'])->post(spendings($s['a'], "/{$id}/attachments"), ['file' => UploadedFile::fake()->image('late.png')], ['Accept' => 'application/json'])->assertStatus(409);
});

test('withdrawing an expense removes its files', function () {
    Storage::fake('local');
    $s = spenders();
    $id = spend($s, $s['manager'])->json('data.id');
    actingAs($s['manager'])->post(spendings($s['a'], "/{$id}/attachments"), ['file' => UploadedFile::fake()->image('nota.jpg')], ['Accept' => 'application/json'])->assertCreated();

    actingAs($s['manager'])->deleteJson(spendings($s['a'], "/{$id}"))->assertNoContent();
    expect(Storage::disk('local')->allFiles())->toBe([])->and(Expense::query()->count())->toBe(0);
    assertDatabaseCount('attachments', 0);
});

test('categories are kept by owners and admins and read by those who record', function () {
    $s = spenders();

    actingAs($s['manager'])->getJson('/api/v1/expense-categories')->assertOk()->assertJsonCount(1, 'data');
    actingAs($s['cashier'])->getJson('/api/v1/expense-categories')->assertForbidden();
    actingAs($s['manager'])->postJson('/api/v1/expense-categories', ['name' => 'Air', 'is_active' => true])->assertForbidden();

    actingAs($s['admin'])->postJson('/api/v1/expense-categories', ['name' => 'Air', 'is_active' => true])->assertCreated();
    actingAs($s['admin'])->postJson('/api/v1/expense-categories', ['name' => 'Air', 'is_active' => true])->assertUnprocessable();
    actingAs($s['admin'])->putJson("/api/v1/expense-categories/{$s['category']->id}", ['name' => 'Listrik & air', 'is_active' => true])->assertOk();
    actingAs(business()['owner'])->putJson("/api/v1/expense-categories/{$s['category']->id}", ['name' => 'X', 'is_active' => true])->assertNotFound();

    // Past spending keeps its category even after it is retired.
    $id = spend($s, $s['manager'])->json('data.id');
    actingAs($s['admin'])->deleteJson("/api/v1/expense-categories/{$s['category']->id}")->assertNoContent();
    actingAs($s['manager'])->getJson(spendings($s['a'], "/{$id}"))->assertOk()->assertJsonPath('data.category', 'Listrik & air');
});

test('the list can be filtered by status', function () {
    $s = spenders();
    spend($s, $s['manager'], key: 'p1');
    spend($s, $s['owner'], key: 'o1');

    actingAs($s['manager'])->getJson(spendings($s['a']))->assertOk()->assertJsonCount(2, 'data');
    actingAs($s['manager'])->getJson(spendings($s['a']).'?status=pending')->assertOk()->assertJsonCount(1, 'data');
    actingAs($s['manager'])->getJson(spendings($s['a']).'?status=approved')->assertOk()->assertJsonCount(1, 'data');
});
