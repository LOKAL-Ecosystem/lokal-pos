<?php

namespace App\Domain\Customers\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $customer_id
 * @property int $points_balance
 * @property string $lifetime_spend
 * @property int|null $membership_level_id
 * @property-read MembershipLevel|null $level
 */
class LoyaltyAccount extends Model
{
    /** @return BelongsTo<MembershipLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(MembershipLevel::class, 'membership_level_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
