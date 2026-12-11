<?php

namespace App\Domain\Recipes\Models;

use App\Domain\Catalog\Models\Modifier;
use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Editable at any time: each sale will keep its own record of what it used.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $product_variant_id
 * @property int|null $modifier_id
 * @property-read Collection<int, RecipeItem> $items
 */
class Recipe extends Model
{
    protected $guarded = [];

    /** @return HasMany<RecipeItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(RecipeItem::class)->orderBy('id');
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return BelongsTo<Modifier, $this> */
    public function modifier(): BelongsTo
    {
        return $this->belongsTo(Modifier::class);
    }
}
