<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $branch_id
 * @property string $name
 * @property bool $is_active
 * @property int|null $open_bills_count
 */
class DiningTable extends Model
{
    protected $guarded = [];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<Order, $this> */
    public function openBills(): HasMany
    {
        return $this->hasMany(Order::class)->whereNull('paid_at')->whereNull('cancelled_at');
    }
}
