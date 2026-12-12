<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Inventory\Models\Ingredient;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int $ingredient_id
 * @property string $quantity_ordered
 * @property string $quantity_received
 * @property string $unit_cost per base unit
 * @property-read Ingredient $ingredient
 */
class PurchaseOrderItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<Ingredient, $this> */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }

    public function remaining(): BigDecimal
    {
        return BigDecimal::of($this->quantity_ordered)->minus($this->quantity_received);
    }

    public function lineTotal(): BigDecimal
    {
        return BigDecimal::of($this->quantity_ordered)->multipliedBy($this->unit_cost)->toScale(2, RoundingMode::HalfUp);
    }
}
