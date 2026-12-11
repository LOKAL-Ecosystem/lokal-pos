<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/** An account with a role, assigned to the given branches. */
function staff(RoleName $role, Organization $organization, Branch ...$branches): User
{
    $user = User::factory()->for($organization)->create();
    $user->assignRole($role->value);

    $employee = Employee::factory()->make(['organization_id' => $organization->id, 'name' => $user->name]);
    $employee->user_id = $user->id;
    $employee->save();
    $employee->branches()->sync(array_map(fn (Branch $branch) => $branch->id, $branches));

    return $user->load('employee');
}

/**
 * One business with two branches and an owner.
 *
 * @return array{organization: Organization, a: Branch, b: Branch, owner: User}
 */
function business(): array
{
    $organization = Organization::factory()->create();

    return [
        'organization' => $organization,
        'a' => Branch::factory()->for($organization)->create(['code' => 'A', 'name' => 'Cabang A']),
        'b' => Branch::factory()->for($organization)->create(['code' => 'B', 'name' => 'Cabang B']),
        'owner' => staff(RoleName::Owner, $organization),
    ];
}
