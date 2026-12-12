<?php

namespace App\Domain\Sales\Models;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Sales\Enums\OrderStatus;
use App\Domain\Sales\Enums\OrderType;
use App\Domain\Sales\Enums\PaymentStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $branch_id
 * @property string $order_number
 * @property string|null $receipt_number
 * @property CarbonImmutable $business_date
 * @property OrderType $type
 * @property int|null $dining_table_id
 * @property string|null $discount_type
 * @property string|null $discount_value
 * @property int $receipt_prints
 * @property string|null $customer_name
 * @property string|null $notes
 * @property OrderStatus $status
 * @property PaymentStatus $payment_status
 * @property int $cashier_id
 * @property int|null $cash_register_session_id
 * @property string $gross_amount
 * @property string $item_discount
 * @property string $order_discount
 * @property int|null $customer_id
 * @property int $loyalty_points_redeemed
 * @property string $loyalty_discount
 * @property int $loyalty_points_earned
 * @property string $service_charge
 * @property string $tax_amount
 * @property string $rounding
 * @property string $total what is due, rounding included
 * @property string $cogs_total
 * @property string $tax_rate
 * @property bool $tax_inclusive
 * @property bool $tax_on_service
 * @property string $service_charge_rate
 * @property string $idempotency_key
 * @property string $request_hash
 * @property string|null $payment_key
 * @property string|null $payment_hash
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $preparing_at
 * @property CarbonImmutable|null $ready_at
 * @property CarbonImmutable|null $completed_at
 * @property bool $priority
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $stock_deducted_at
 * @property CarbonImmutable $created_at
 * @property-read Branch $branch
 * @property-read User $cashier
 * @property-read DiningTable|null $table
 * @property-read Collection<int, OrderItem> $items
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, Refund> $refunds
 */
class Order extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'type' => OrderType::class,
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'gross_amount' => 'decimal:2',
            'item_discount' => 'decimal:2',
            'order_discount' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'service_charge' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'rounding' => 'decimal:2',
            'total' => 'decimal:2',
            'cogs_total' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_inclusive' => 'boolean',
            'tax_on_service' => 'boolean',
            'service_charge_rate' => 'decimal:2',
            'confirmed_at' => 'datetime',
            'preparing_at' => 'datetime',
            'ready_at' => 'datetime',
            'priority' => 'boolean',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'paid_at' => 'datetime',
            'stock_deducted_at' => 'datetime',
        ];
    }

    /** Item value after discounts, without tax or service charge. */
    public function netSales(): string
    {
        $items = BigDecimal::of($this->gross_amount)->minus($this->item_discount)->minus($this->order_discount);
        $base = $this->tax_on_service ? $items->plus($this->service_charge) : $items;
        $inside = $this->tax_inclusive && ! $base->isZero()
            ? BigDecimal::of($this->tax_amount)->multipliedBy($items)->dividedBy($base, 0, RoundingMode::HalfUp)
            : BigDecimal::of(0);

        return (string) $items->minus($inside)->toScale(2);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderBy('id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }
}
