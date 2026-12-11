<?php

use App\Domain\Identity\Enums\RoleName;

test('a manager lists only people of their own branches', function () {
    ['organization' => $org, 'a' => $a, 'b' => $b] = business();
    $manager = staff(RoleName::Manager, $org, $a);
    $mine = staff(RoleName::Cashier, $org, $a);
    $other = staff(RoleName::Cashier, $org, $b);

    $ids = $this->actingAs($manager)->getJson('/api/v1/employees')->assertOk()->json('data.*.id');

    expect($ids)->toContain($mine->employee->id)->not->toContain($other->employee->id);
    $this->actingAs($manager)->getJson("/api/v1/employees/{$other->employee->id}")->assertNotFound();
});

test('branches outside the viewer are not revealed', function () {
    ['organization' => $org, 'a' => $a, 'b' => $b] = business();
    $manager = staff(RoleName::Manager, $org, $a);
    $floating = staff(RoleName::Cashier, $org, $a, $b);

    $this->actingAs($manager)->getJson("/api/v1/employees/{$floating->employee->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data.branches')
        ->assertJsonPath('data.branches.0.id', $a->id);

    // Shared with a branch they do not run, so not theirs to change.
    $this->actingAs($manager)
        ->patchJson("/api/v1/employees/{$floating->employee->id}", ['name' => 'Baru'])
        ->assertForbidden();
});

test('a manager hires only into their own branch', function () {
    ['organization' => $org, 'a' => $a, 'b' => $b] = business();
    $manager = staff(RoleName::Manager, $org, $a);

    $this->actingAs($manager)->postJson('/api/v1/employees', ['name' => 'Siti'])
        ->assertJsonValidationErrors('branch_ids');
    $this->actingAs($manager)->postJson('/api/v1/employees', ['name' => 'Siti', 'branch_ids' => [$b->id]])
        ->assertJsonValidationErrors('branch_ids.0');
    $this->actingAs($manager)->postJson('/api/v1/employees', ['name' => 'Siti', 'branch_ids' => [$a->id]])
        ->assertCreated();
});

test('a manager cannot touch an admin of the same branch', function () {
    ['organization' => $org, 'a' => $a] = business();
    $manager = staff(RoleName::Manager, $org, $a);
    $admin = staff(RoleName::Admin, $org, $a);

    $this->actingAs($manager)->patchJson("/api/v1/employees/{$admin->employee->id}", ['name' => 'X'])->assertForbidden();
    $this->actingAs($manager)->deleteJson("/api/v1/employees/{$admin->employee->id}")->assertForbidden();
});

test('a cashier has no access to employee data', function () {
    ['organization' => $org, 'a' => $a] = business();

    $this->actingAs(staff(RoleName::Cashier, $org, $a))->getJson('/api/v1/employees')->assertForbidden();
});

test('removing an employee closes their account', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $cashier = staff(RoleName::Cashier, $org, $a);
    $employeeId = $cashier->employee->id;

    $this->actingAs($owner)->deleteJson("/api/v1/employees/{$employeeId}")->assertNoContent();

    expect($cashier->refresh()->is_active)->toBeFalse();
    $this->assertSoftDeleted('employees', ['id' => $employeeId]);
});

test('the detail says what the viewer may do', function () {
    ['organization' => $org, 'a' => $a] = business();
    $manager = staff(RoleName::Manager, $org, $a);
    $cashier = staff(RoleName::Cashier, $org, $a);
    $admin = staff(RoleName::Admin, $org, $a);

    $this->actingAs($manager)->getJson("/api/v1/employees/{$cashier->employee->id}")
        ->assertJsonPath('can', ['update' => true, 'delete' => true, 'manage_account' => true]);
    $this->actingAs($manager)->getJson("/api/v1/employees/{$admin->employee->id}")
        ->assertJsonPath('can', ['update' => false, 'delete' => false, 'manage_account' => false]);
});
