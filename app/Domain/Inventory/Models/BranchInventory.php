<?php

namespace App\Domain\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Current balance. Quantity and cost are written only by StockLedger.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $branch_id
 * @property int $ingredient_id
 * @property string $quantity
 * @property string $average_cost
 * @property string $minimum_quantity
 */
class BranchInventory extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'average_cost' => 'decimal:6', 'minimum_quantity' => 'decimal:3'];
    }
}
