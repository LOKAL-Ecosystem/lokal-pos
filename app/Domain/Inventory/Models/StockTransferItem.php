<?php

namespace App\Domain\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $stock_transfer_id
 * @property int $ingredient_id
 * @property string $quantity_requested
 * @property string|null $quantity_shipped
 * @property string|null $quantity_received
 * @property string|null $unit_cost
 * @property-read Ingredient $ingredient
 */
class StockTransferItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<Ingredient, $this> */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }
}
