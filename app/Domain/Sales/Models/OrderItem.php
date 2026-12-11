<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $order_id
 * @property int $product_variant_id
 * @property string $product_name
 * @property string $variant_name
 * @property string $category_name
 * @property int $quantity
 * @property string $unit_price
 * @property string $gross_amount
 * @property string $discount
 * @property string|null $discount_type
 * @property string|null $discount_value
 * @property string $allocated_order_discount
 * @property string $line_total
 * @property string $unit_cost
 * @property string|null $notes
 * @property bool $needs_preparation
 * @property-read Collection<int, OrderItemModifier> $modifiers
 * @property-read Collection<int, OrderItemConsumption> $consumptions
 */
class OrderItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'needs_preparation' => 'boolean',
            'unit_price' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'discount' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'allocated_order_discount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'unit_cost' => 'decimal:6',
        ];
    }

    /** @return HasMany<OrderItemModifier, $this> */
    public function modifiers(): HasMany
    {
        return $this->hasMany(OrderItemModifier::class)->orderBy('id');
    }

    /** @return HasMany<OrderItemConsumption, $this> */
    public function consumptions(): HasMany
    {
        return $this->hasMany(OrderItemConsumption::class)->orderBy('id');
    }
}
