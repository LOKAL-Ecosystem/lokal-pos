<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $order_item_id
 * @property int $ingredient_id
 * @property string $quantity for the whole line, in base units
 * @property string $unit_cost
 */
class OrderItemConsumption extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_cost' => 'decimal:6'];
    }
}
