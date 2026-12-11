<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Workforce\Models\CashMovement;
use App\Domain\Workforce\Models\CashRegister;
use App\Domain\Workforce\Models\CashSession;
use App\Support\Audit\ActivityLog;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

function register(Branch $branch, string $name = 'Kasir 1', bool $active = true): CashRegister
{
    return CashRegister::query()->create([
        'organization_id' => $branch->organization_id,
        'branch_id' => $branch->id,
        'name' => $name,
        'is_active' => $active,
    ]);
}

/** Opens a session and returns its id. */
function openCash(User $user, CashRegister $register, string $float = '200000'): int
{
    return (int) actingAs($user)->postJson("/api/v1/branches/{$register->branch_id}/cash-sessions/open", [
        'cash_register_id' => $register->id,
        'opening_float' => $float,
    ])->assertCreated()->json('data.id');
}

function cashUrl(Branch $branch, int $session, string $path = ''): string
{
    return "/api/v1/branches/{$branch->id}/cash-sessions/{$session}{$path}";
}

function moveCash(Branch $branch, int $session, string $type, string $amount, string $key, string $reason = 'Uang kembalian')
{
    return postJson(cashUrl($branch, $session, '/movements'), ['type' => $type, 'amount' => $amount, 'reason' => $reason], ['Idempotency-Key' => $key]);
}

test('a cashier opens, moves cash and closes with the difference recorded', function () {
    ['organization' => $organization, 'a' => $a] = business();
    $cashier = staff(RoleName::Cashier, $organization, $a);
    $id = openCash($cashier, register($a), '200000');

    moveCash($a, $id, 'pay_in', '50000', 'k1')->assertCreated()->assertJsonPath('data.expected_cash', '250000.00');
    moveCash($a, $id, 'pay_out', '12500.50', 'k2')->assertCreated()->assertJsonPath('data.expected_cash', '237499.50');

    // A difference needs an explanation.
    postJson(cashUrl($a, $id, '/close'), ['counted_cash' => '237000'])->assertJsonValidationErrors('closing_note');

    postJson(cashUrl($a, $id, '/close'), ['counted_cash' => '237000', 'closing_note' => 'Salah kembalian'])
        ->assertOk()
        ->assertJsonPath('data.is_open', false)
        ->assertJsonPath('data.expected_cash', '237499.50')
        ->assertJsonPath('data.counted_cash', '237000.00')
        ->assertJsonPath('data.difference', '-499.50')
        ->assertJsonPath('data.pay_in', '50000.00')
        ->assertJsonPath('data.pay_out', '12500.50');

    expect(ActivityLog::query()->where('action', 'like', 'cash_session.%')->pluck('action')->all())
        ->toBe(['cash_session.opened', 'cash_session.pay_in', 'cash_session.pay_out', 'cash_session.closed']);
});

test('a closed session takes no more changes', function () {
    ['organization' => $organization, 'a' => $a] = business();
    $cashier = staff(RoleName::Cashier, $organization, $a);
    $id = openCash($cashier, register($a), '0');
    postJson(cashUrl($a, $id, '/close'), ['counted_cash' => '0'])->assertOk();

    postJson(cashUrl($a, $id, '/close'), ['counted_cash' => '5', 'closing_note' => 'x'])->assertStatus(409);
    moveCash($a, $id, 'pay_in', '1000', 'k1')->assertStatus(409);
});

test('one open session per register and per person', function () {
    ['organization' => $organization, 'a' => $a, 'b' => $b] = business();
    $cashier = staff(RoleName::Cashier, $organization, $a, $b);
    $other = staff(RoleName::Cashier, $organization, $a);
    $first = register($a);
    $id = openCash($cashier, $first);

    actingAs($other)->postJson("/api/v1/branches/{$a->id}/cash-sessions/open", ['cash_register_id' => $first->id, 'opening_float' => '0'])
        ->assertStatus(409)->assertJsonPath('message', "Mesin kasir sedang dipakai {$cashier->name}.");

    // Not even in another branch.
    actingAs($cashier)->postJson("/api/v1/branches/{$b->id}/cash-sessions/open", ['cash_register_id' => register($b)->id, 'opening_float' => '0'])
        ->assertStatus(409)->assertJsonPath('message', 'Anda masih punya sesi kas terbuka di Cabang A (Kasir 1).');

    getJson("/api/v1/branches/{$a->id}/cash-sessions/current")->assertJsonPath('data.id', $id);
    getJson("/api/v1/branches/{$b->id}/cash-sessions/current")->assertJsonPath('data', null);

    postJson(cashUrl($a, $id, '/close'), ['counted_cash' => '200000'])->assertOk();
    openCash($other, $first);
});

test('a repeated cash movement is recorded once', function () {
    ['organization' => $organization, 'a' => $a] = business();
    $id = openCash(staff(RoleName::Cashier, $organization, $a), register($a));

    moveCash($a, $id, 'pay_out', '10000', 'same')->assertCreated();
    moveCash($a, $id, 'pay_out', '10000', 'same')->assertCreated()->assertJsonPath('data.expected_cash', '190000.00');
    moveCash($a, $id, 'pay_out', '20000', 'same')->assertStatus(409);

    assertDatabaseCount('cash_movements', 1);
    postJson(cashUrl($a, $id, '/movements'), ['type' => 'pay_in', 'amount' => '1', 'reason' => 'x'])->assertJsonValidationErrors('idempotency_key');
});

test('cash movements are validated and cannot be edited', function () {
    ['organization' => $organization, 'a' => $a] = business();
    $id = openCash(staff(RoleName::Cashier, $organization, $a), register($a), '10000');

    moveCash($a, $id, 'pay_out', '10001', 'k1')->assertJsonValidationErrors(['amount' => 'Melebihi uang di laci (Rp10.000).']);
    moveCash($a, $id, 'pay_out', '0', 'k2')->assertJsonValidationErrors('amount');
    moveCash($a, $id, 'pay_out', '1.005', 'k3')->assertJsonValidationErrors('amount');
    moveCash($a, $id, 'pay_out', '1000', 'k4', '')->assertJsonValidationErrors('reason');
    moveCash($a, $id, 'steal', '1000', 'k5')->assertJsonValidationErrors('type');

    moveCash($a, $id, 'pay_out', '10000', 'k6')->assertCreated();
    expect(fn () => CashMovement::query()->firstOrFail()->update(['amount' => '1']))->toThrow(LogicException::class);
});

test('a cashier sees only their own sessions, a manager all in the branch', function () {
    ['organization' => $organization, 'a' => $a, 'b' => $b] = business();
    $cashier = staff(RoleName::Cashier, $organization, $a);
    $colleague = staff(RoleName::Cashier, $organization, $a);
    $manager = staff(RoleName::Manager, $organization, $a);
    $outsider = staff(RoleName::Manager, $organization, $b);
    $id = openCash($cashier, register($a));

    actingAs($colleague)->getJson("/api/v1/branches/{$a->id}/cash-sessions")->assertJsonCount(0, 'data');
    getJson(cashUrl($a, $id))->assertNotFound();
    moveCash($a, $id, 'pay_out', '1000', 'k1')->assertNotFound();
    postJson(cashUrl($a, $id, '/close'), ['counted_cash' => '0', 'closing_note' => 'x'])->assertNotFound();

    actingAs($outsider)->getJson(cashUrl($a, $id))->assertNotFound();
    // Its own branch, but a session that is not there.
    getJson(cashUrl($b, $id))->assertNotFound();

    actingAs($manager)->getJson("/api/v1/branches/{$a->id}/cash-sessions")->assertJsonCount(1, 'data');
    getJson(cashUrl($a, $id))->assertOk()->assertJsonPath('data.is_own', false);

    // Closing for someone who left needs a reason even when the cash matches.
    postJson(cashUrl($a, $id, '/close'), ['counted_cash' => '200000'])->assertJsonValidationErrors('closing_note');
    postJson(cashUrl($a, $id, '/close'), ['counted_cash' => '200000', 'closing_note' => 'Pulang lebih awal'])
        ->assertOk()->assertJsonPath('data.closed_by', $manager->name);
});

test('baristas have no access to cash', function () {
    ['organization' => $organization, 'a' => $a] = business();
    actingAs(staff(RoleName::Barista, $organization, $a));

    getJson("/api/v1/branches/{$a->id}/cash-registers")->assertForbidden();
    getJson("/api/v1/branches/{$a->id}/cash-sessions")->assertForbidden();
    postJson("/api/v1/branches/{$a->id}/cash-sessions/open", ['cash_register_id' => register($a)->id, 'opening_float' => '0'])->assertForbidden();
});

test('registers are managed per branch', function () {
    ['organization' => $organization, 'a' => $a, 'b' => $b] = business();
    $manager = staff(RoleName::Manager, $organization, $a);
    $cashier = staff(RoleName::Cashier, $organization, $a);
    $elsewhere = register($b);
    $url = "/api/v1/branches/{$a->id}/cash-registers";

    actingAs($cashier)->postJson($url, ['name' => 'Kasir 1', 'is_active' => true])->assertForbidden();

    $id = actingAs($manager)->postJson($url, ['name' => 'Kasir 1', 'is_active' => true])->assertCreated()->json('data.id');
    postJson($url, ['name' => 'Kasir 1', 'is_active' => true])->assertJsonValidationErrors('name');
    putJson("{$url}/{$elsewhere->id}", ['name' => 'X', 'is_active' => true])->assertNotFound();

    // A register of another branch cannot be opened through this one.
    postJson("/api/v1/branches/{$a->id}/cash-sessions/open", ['cash_register_id' => $elsewhere->id, 'opening_float' => '0'])
        ->assertJsonValidationErrors('cash_register_id');

    openCash($cashier, CashRegister::query()->findOrFail($id));
    actingAs($manager)->getJson($url)->assertJsonPath('data.0.in_use_by', $cashier->name);
    putJson("{$url}/{$id}", ['name' => 'Kasir 1', 'is_active' => false])->assertStatus(409);

    $session = CashSession::query()->firstOrFail();
    postJson(cashUrl($a, $session->id, '/close'), ['counted_cash' => '200000', 'closing_note' => 'Ganti mesin'])->assertOk();
    putJson("{$url}/{$id}", ['name' => 'Kasir depan', 'is_active' => false])->assertOk();

    actingAs($cashier)->postJson("/api/v1/branches/{$a->id}/cash-sessions/open", ['cash_register_id' => $id, 'opening_float' => '0'])->assertStatus(409);
});
