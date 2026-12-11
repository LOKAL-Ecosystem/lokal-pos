<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A branch's deviation from the central catalog. No row means no deviation.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_variant_id
 * @property string|null $price
 * @property bool $is_available
 */
#[Fillable(['branch_id', 'product_variant_id', 'price', 'is_available'])]
class ProductBranchSetting extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_available' => 'boolean'];
    }
}
