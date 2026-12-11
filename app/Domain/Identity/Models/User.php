<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Policies\UserPolicy;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property bool $is_active
 * @property string|null $remember_token
 * @property-read Organization $organization
 * @property-read Employee|null $employee
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
#[UseFactory(UserFactory::class)]
#[UsePolicy(UserPolicy::class)]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected string $guard_name = 'web';

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasOne<Employee, $this> */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /** One role per user. Named to avoid the package's role() query scope. */
    public function roleName(): ?RoleName
    {
        $name = $this->roles->first()?->getAttribute('name');

        return is_string($name) ? RoleName::tryFrom($name) : null;
    }

    public function isOwner(): bool
    {
        return $this->roleName() === RoleName::Owner;
    }

    /** @return list<int> */
    public function accessibleBranchIds(): array
    {
        return array_values(Branch::query()->visibleTo($this)->pluck('id')->all());
    }

    /**
     * Whether every branch of this employee is one this user may touch.
     * An employee with no branch is the owner's business only.
     */
    public function coversBranchesOf(Employee $employee): bool
    {
        if ($this->isOwner()) {
            return true;
        }

        $theirs = $employee->branches()->pluck('branches.id')->all();

        return $theirs !== [] && array_diff($theirs, $this->accessibleBranchIds()) === [];
    }

    /**
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->where($this->qualifyColumn('organization_id'), $user->organization_id);

        if (! $user->isOwner()) {
            $query->whereHas('employee.branches', fn (Builder $branches) => $branches->whereIn('branches.id', $user->accessibleBranchIds()));
        }
    }
}
