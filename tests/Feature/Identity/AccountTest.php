<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('a new account gets a password link instead of a password', function () {
    Notification::fake();
    ['organization' => $org, 'a' => $a] = business();
    $manager = staff(RoleName::Manager, $org, $a);
    $employee = Employee::factory()->for($org)->create();
    $employee->branches()->attach($a);

    $this->actingAs($manager)->postJson('/api/v1/users', [
        'employee_id' => $employee->id, 'email' => 'kasir@example.com', 'role' => 'cashier',
    ])->assertCreated()->assertJsonPath('data.role', 'cashier');

    Notification::assertSentTo(User::query()->where('email', 'kasir@example.com')->firstOrFail(), ResetPassword::class);
});

test('nobody can create an account at or above their own role', function (RoleName $actorRole, string $requested) {
    ['organization' => $org, 'a' => $a] = business();
    $actor = staff($actorRole, $org, $a);
    $employee = Employee::factory()->for($org)->create();
    $employee->branches()->attach($a);

    $this->actingAs($actor)->postJson('/api/v1/users', [
        'employee_id' => $employee->id, 'email' => 'x@example.com', 'role' => $requested,
    ])->assertJsonValidationErrors('role');
})->with([
    [RoleName::Admin, 'owner'],
    [RoleName::Admin, 'admin'],
    [RoleName::Manager, 'admin'],
    [RoleName::Manager, 'manager'],
]);

test('nobody changes their own account here', function () {
    ['owner' => $owner] = business();

    $this->actingAs($owner)->postJson("/api/v1/users/{$owner->id}/deactivate")->assertForbidden();
    $this->actingAs($owner)->patchJson("/api/v1/users/{$owner->id}", ['email' => $owner->email, 'role' => 'cashier'])
        ->assertForbidden();
});

test('a manager cannot deactivate staff of another branch', function () {
    ['organization' => $org, 'a' => $a, 'b' => $b] = business();
    $other = staff(RoleName::Cashier, $org, $b);

    $this->actingAs(staff(RoleName::Manager, $org, $a))
        ->postJson("/api/v1/users/{$other->id}/deactivate")
        ->assertNotFound();
});

test('a deactivated account cannot sign in or keep using the API', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $cashier = staff(RoleName::Cashier, $org, $a);

    $this->actingAs($owner)->postJson("/api/v1/users/{$cashier->id}/deactivate")
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    $this->actingAs($cashier->refresh())->getJson('/api/v1/me')->assertUnauthorized();

    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['email' => $cashier->email, 'password' => 'password'])
        ->assertJsonValidationErrors('email');
});

test('signing in and out is logged', function () {
    ['owner' => $owner] = business();

    $this->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'password'])->assertOk();
    $this->postJson('/api/v1/auth/logout')->assertNoContent();

    $this->assertDatabaseHas('activity_logs', ['action' => 'auth.login', 'user_id' => $owner->id]);
    $this->assertDatabaseHas('activity_logs', ['action' => 'auth.logout', 'user_id' => $owner->id]);
});

test('me describes the role, permissions and branches', function () {
    ['organization' => $org, 'a' => $a] = business();

    $this->actingAs(staff(RoleName::Manager, $org, $a))->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.role', 'manager')
        ->assertJsonPath('data.permissions', ['attendance.clock', 'cash.manage', 'cash.operate', 'catalog.branch_pricing', 'customers.manage', 'customers.operate', 'employees.manage', 'employees.view', 'expenses.approve', 'expenses.manage', 'income.manage', 'inventory.approve', 'inventory.manage', 'inventory.view', 'kitchen.operate', 'purchasing.manage', 'reports.view', 'sales.discount', 'sales.manage', 'sales.operate', 'sales.reverse', 'shifts.manage', 'users.manage'])
        ->assertJsonCount(1, 'data.branches')
        ->assertJsonPath('data.organization.timezone', 'Asia/Jakarta');
});

test('the account list can be narrowed to a branch', function () {
    ['organization' => $org, 'a' => $a, 'b' => $b, 'owner' => $owner] = business();
    $inA = staff(RoleName::Cashier, $org, $a);
    staff(RoleName::Cashier, $org, $b);

    $this->actingAs($owner)->getJson("/api/v1/users?branch_id={$a->id}")
        ->assertOk()
        ->assertJsonPath('data.*.id', [$inA->id]);
});
