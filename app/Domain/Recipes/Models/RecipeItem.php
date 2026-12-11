<?php

namespace App\Domain\Recipes\Models;

use App\Domain\Inventory\Models\Ingredient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $recipe_id
 * @property int $ingredient_id
 * @property int|null $replaces_ingredient_id
 * @property string|null $quantity
 * @property-read Ingredient $ingredient
 */
class RecipeItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'replaces_ingredient_id' => 'integer'];
    }

    /** @return BelongsTo<Ingredient, $this> */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }
}
