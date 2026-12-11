<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $order_item_id
 * @property int $modifier_id
 * @property string $group_name
 * @property string $name
 * @property string $price
 */
class OrderItemModifier extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }
}
