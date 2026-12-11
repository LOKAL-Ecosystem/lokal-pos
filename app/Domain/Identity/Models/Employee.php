<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Policies\EmployeePolicy;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int|null $user_id
 * @property string|null $code
 * @property string $name
 * @property string|null $phone
 * @property Carbon|null $hired_at
 * @property-read User|null $user
 */
#[Fillable(['code', 'name', 'phone', 'hired_at'])]
#[UseFactory(EmployeeFactory::class)]
#[UsePolicy(EmployeePolicy::class)]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['hired_at' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Branch, $this> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'employee_branches');
    }

    /** Which branch to file a log entry under; null when there is not exactly one. */
    public function soleBranchId(): ?int
    {
        $ids = $this->branches()->pluck('branches.id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    /**
     * @param  Builder<Employee>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->where($this->qualifyColumn('organization_id'), $user->organization_id);

        if (! $user->isOwner()) {
            $query->whereHas('branches', fn (Builder $branches) => $branches->whereIn('branches.id', $user->accessibleBranchIds()));
        }
    }
}
