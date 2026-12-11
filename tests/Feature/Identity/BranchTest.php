<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;

test('the owner sees every branch', function () {
    ['owner' => $owner] = business();

    $this->actingAs($owner)->getJson('/api/v1/branches')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

test('a manager only sees assigned branches', function () {
    ['organization' => $org, 'a' => $a] = business();
    $manager = staff(RoleName::Manager, $org, $a);

    $this->actingAs($manager)->getJson('/api/v1/branches')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $a->id);
});

test('another branch does not exist for a non-owner', function (RoleName $role) {
    ['organization' => $org, 'a' => $a, 'b' => $b] = business();
    $user = staff($role, $org, $a);

    $this->actingAs($user)->getJson("/api/v1/branches/{$b->id}")->assertNotFound();
    $this->actingAs($user)->patchJson("/api/v1/branches/{$b->id}", ['name' => 'Dibajak'])->assertNotFound();

    expect($b->refresh()->name)->toBe('Cabang B');
})->with([RoleName::Admin, RoleName::Manager, RoleName::Cashier, RoleName::Barista]);

test('not even an owner reaches another business', function () {
    ['owner' => $owner] = business();
    $foreign = Branch::factory()->create();

    $this->actingAs($owner)->getJson("/api/v1/branches/{$foreign->id}")->assertNotFound();
});

test('only the owner creates a branch, and it is logged', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $payload = ['code' => 'C', 'name' => 'Cabang C', 'tax_rate' => '10', 'service_charge_rate' => '5.5'];

    $this->actingAs(staff(RoleName::Admin, $org, $a))->postJson('/api/v1/branches', $payload)->assertForbidden();

    $this->actingAs($owner)->postJson('/api/v1/branches', $payload)
        ->assertCreated()
        ->assertJsonPath('data.tax_rate', '10.00')
        ->assertJsonPath('data.is_active', true);

    $this->assertDatabaseHas('activity_logs', ['action' => 'branch.created', 'user_id' => $owner->id]);
});

test('an admin configures an assigned branch but cannot close it', function () {
    ['organization' => $org, 'a' => $a] = business();
    $admin = staff(RoleName::Admin, $org, $a);

    $this->actingAs($admin)->patchJson("/api/v1/branches/{$a->id}", ['tax_rate' => 11, 'is_active' => true])->assertOk();
    $this->actingAs($admin)->patchJson("/api/v1/branches/{$a->id}", ['is_active' => false])->assertForbidden();

    expect($a->refresh()->is_active)->toBeTrue();
});

test('a manager cannot change branch configuration', function () {
    ['organization' => $org, 'a' => $a] = business();

    $this->actingAs(staff(RoleName::Manager, $org, $a))
        ->patchJson("/api/v1/branches/{$a->id}", ['tax_rate' => 0])
        ->assertForbidden();
});

test('the branch manager must work at that branch', function () {
    ['organization' => $org, 'a' => $a, 'b' => $b, 'owner' => $owner] = business();
    $elsewhere = staff(RoleName::Manager, $org, $b);
    $local = staff(RoleName::Manager, $org, $a);

    $this->actingAs($owner)
        ->patchJson("/api/v1/branches/{$a->id}", ['manager_employee_id' => $elsewhere->employee->id])
        ->assertJsonValidationErrors('manager_employee_id');

    $this->actingAs($owner)
        ->patchJson("/api/v1/branches/{$a->id}", ['manager_employee_id' => $local->employee->id])
        ->assertOk()
        ->assertJsonPath('data.manager.id', $local->employee->id);

    // Moving away ends the assignment as manager.
    $this->actingAs($owner)
        ->putJson("/api/v1/employees/{$local->employee->id}/branches", ['branch_ids' => [$b->id]])
        ->assertOk();

    expect($a->refresh()->manager_employee_id)->toBeNull();
});
