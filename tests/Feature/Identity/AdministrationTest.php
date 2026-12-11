<?php

use App\Domain\Identity\Actions\SyncAccessControl;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use App\Support\Audit\ActivityLog;
use App\Support\Audit\Audit;
use Spatie\Permission\Models\Role;

test('only the owner edits roles, and customization survives a sync', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();

    $this->actingAs(staff(RoleName::Admin, $org, $a))
        ->putJson('/api/v1/roles/manager/permissions', ['permissions' => []])
        ->assertForbidden();

    $this->actingAs($owner)
        ->putJson('/api/v1/roles/manager/permissions', ['permissions' => ['employees.view']])
        ->assertOk();

    app(SyncAccessControl::class)();

    expect(Role::findByName('manager', 'web')->permissions->pluck('name')->all())->toBe(['employees.view']);
});

test('owner-only permissions cannot be handed out', function () {
    ['owner' => $owner] = business();

    $this->actingAs($owner)
        ->putJson('/api/v1/roles/admin/permissions', ['permissions' => ['roles.manage']])
        ->assertJsonValidationErrors('permissions.0');
    $this->actingAs($owner)
        ->putJson('/api/v1/roles/owner/permissions', ['permissions' => []])
        ->assertForbidden();
});

test('business settings belong to the owner', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $payload = ['name' => 'Kopi Lokal', 'timezone' => 'Asia/Makassar'];

    $this->actingAs(staff(RoleName::Admin, $org, $a))->putJson('/api/v1/settings', $payload)->assertForbidden();
    $this->actingAs($owner)->putJson('/api/v1/settings', $payload)
        ->assertOk()
        ->assertJsonPath('data.timezone', 'Asia/Makassar');
});

test('activity logs are limited to the reader\'s branches', function () {
    ['organization' => $org, 'a' => $a, 'b' => $b, 'owner' => $owner] = business();
    $admin = staff(RoleName::Admin, $org, $a);

    Audit::record('test.a', $a, branchId: $a->id, actor: $owner);
    Audit::record('test.b', $b, branchId: $b->id, actor: $owner);
    Audit::record('test.global', $org, actor: $owner);

    $actions = $this->actingAs($admin)->getJson('/api/v1/activity-logs')->assertOk()->json('data.*.action');
    expect($actions)->toBe(['test.a']);

    $this->actingAs($admin)->getJson("/api/v1/activity-logs?branch_id={$b->id}")->assertJsonCount(0, 'data');
    $this->actingAs($owner)->getJson('/api/v1/activity-logs')->assertJsonCount(3, 'data');
});

test('activity logs cannot be rewritten', function () {
    ['a' => $a, 'owner' => $owner] = business();
    Audit::record('test', $a, branchId: $a->id, actor: $owner);

    expect(fn () => ActivityLog::query()->firstOrFail()->update(['action' => 'edited']))->toThrow(LogicException::class);
    expect(fn () => ActivityLog::query()->firstOrFail()->delete())->toThrow(LogicException::class);
});

test('the install command creates the first owner once', function () {
    $this->artisan('lokal:install')
        ->expectsQuestion('Business name', 'Kopi Lokal')
        ->expectsQuestion('Owner name', 'Rani')
        ->expectsQuestion('Owner email', 'Rani@Example.com')
        ->expectsQuestion('Owner password', 'rahasia-sekali-123')
        ->expectsQuestion('Repeat the password', 'rahasia-sekali-123')
        ->assertSuccessful();

    expect(User::query()->where('email', 'rani@example.com')->firstOrFail()->isOwner())->toBeTrue();
    expect(Organization::query()->count())->toBe(1);

    $this->artisan('lokal:install')->assertFailed();
});
