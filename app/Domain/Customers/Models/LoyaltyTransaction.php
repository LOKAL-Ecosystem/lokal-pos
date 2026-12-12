<?php

namespace App\Domain\Customers\Models;

use App\Domain\Customers\Enums\LoyaltyType;
use App\Domain\Identity\Models\User;
use App\Domain\Sales\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $loyalty_account_id
 * @property LoyaltyType $type
 * @property int $points
 * @property int $balance_after
 * @property int|null $order_id
 * @property int|null $refund_id
 * @property string $reference
 * @property int $user_id
 * @property string|null $reason
 * @property CarbonInterface $created_at
 */
class LoyaltyTransaction extends Model
{
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => LoyaltyType::class];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
