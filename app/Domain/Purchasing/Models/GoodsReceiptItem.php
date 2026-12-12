<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Inventory\Models\Ingredient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $goods_receipt_id
 * @property int $ingredient_id
 * @property string $quantity
 * @property string $unit_cost
 * @property-read Ingredient $ingredient
 */
class GoodsReceiptItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<Ingredient, $this> */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }
}
