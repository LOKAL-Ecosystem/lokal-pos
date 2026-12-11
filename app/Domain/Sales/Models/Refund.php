<?php

namespace App\Domain\Sales\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Sales\Enums\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $branch_id
 * @property int $order_id
 * @property int|null $pending_order_id
 * @property string $type
 * @property string $status
 * @property string $reason
 * @property PaymentMethod|null $method
 * @property string|null $reference
 * @property string $amount money returned to the customer
 * @property string $rounding
 * @property string $net_value
 * @property string $service_value
 * @property string $tax_value
 * @property string $restocked_cost
 * @property int|null $cash_register_session_id
 * @property int $requested_by
 * @property int|null $decided_by
 * @property string|null $decision_note
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $business_date
 * @property string $idempotency_key
 * @property string $request_hash
 * @property CarbonImmutable $created_at
 * @property-read Order $order
 * @property-read User $requester
 * @property-read User|null $decider
 * @property-read Collection<int, RefundItem> $items
 */
class Refund extends Model
{
    public const VOID = 'void';

    public const REFUND = 'refund';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'rounding' => 'decimal:2',
            'net_value' => 'decimal:2',
            'service_value' => 'decimal:2',
            'tax_value' => 'decimal:2',
            'restocked_cost' => 'decimal:2',
            'decided_at' => 'datetime',
            'business_date' => 'date',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return HasMany<RefundItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(RefundItem::class)->orderBy('id');
    }
}
