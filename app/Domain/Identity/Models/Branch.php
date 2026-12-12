<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Policies\BranchPolicy;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $code
 * @property string $name
 * @property string|null $address
 * @property string|null $phone
 * @property int|null $manager_employee_id
 * @property array<string, mixed>|null $operating_hours
 * @property string|null $timezone
 * @property bool $is_active
 * @property string $tax_rate
 * @property bool $tax_inclusive
 * @property bool $tax_on_service
 * @property string $service_charge_rate
 * @property int $cash_rounding
 * @property string $cashier_discount_limit
 * @property bool $allow_negative_stock
 * @property bool $allow_open_bill
 * @property array<string, mixed>|null $receipt_settings
 * @property-read Employee|null $manager
 */
#[Fillable([
    'code', 'name', 'address', 'phone', 'manager_employee_id', 'operating_hours', 'timezone',
    'is_active', 'tax_rate', 'tax_inclusive', 'tax_on_service', 'service_charge_rate',
    'cash_rounding', 'cashier_discount_limit', 'allow_negative_stock', 'allow_open_bill', 'receipt_settings',
])]
#[UseFactory(BranchFactory::class)]
#[UsePolicy(BranchPolicy::class)]
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'operating_hours' => 'array',
            'receipt_settings' => 'array',
            'is_active' => 'boolean',
            'tax_rate' => 'decimal:2',
            'tax_inclusive' => 'boolean',
            'tax_on_service' => 'boolean',
            'service_charge_rate' => 'decimal:2',
            'cash_rounding' => 'integer',
            'cashier_discount_limit' => 'decimal:2',
            'allow_negative_stock' => 'boolean',
            'allow_open_bill' => 'boolean',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** The timezone this branch keeps its wall clock in. */
    public function zone(): string
    {
        return $this->timezone ?? $this->organization->timezone;
    }

    /** @return BelongsTo<Employee, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_employee_id');
    }

    /** @return BelongsToMany<Employee, $this> */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_branches');
    }

    /**
     * The single definition of which branches a user may touch.
     *
     * @param  Builder<Branch>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->where($this->qualifyColumn('organization_id'), $user->organization_id);

        if (! $user->isOwner()) {
            $query->whereHas('employees', fn (Builder $employees) => $employees->where('user_id', $user->id));
        }
    }
}
