<?php

namespace App\Domain\Catalog\Models;

use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Every product has at least one: price and SKU live here.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $product_id
 * @property string $name
 * @property string|null $sku
 * @property string $price
 * @property string|null $manual_cost
 * @property bool $is_default
 * @property bool $is_active
 * @property int $sort_order
 */
#[Fillable(['name', 'sku', 'price', 'manual_cost', 'is_default', 'is_active', 'sort_order'])]
class ProductVariant extends Model
{
    use BelongsToOrganization, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'manual_cost' => 'decimal:2',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<ProductBranchSetting, $this> */
    public function branchSettings(): HasMany
    {
        return $this->hasMany(ProductBranchSetting::class);
    }
}
