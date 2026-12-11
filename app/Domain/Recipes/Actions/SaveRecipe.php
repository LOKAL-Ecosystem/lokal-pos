<?php

namespace App\Domain\Recipes\Actions;

use App\Domain\Catalog\Models\Modifier;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Recipes\Models\Recipe;
use App\Domain\Recipes\Models\RecipeItem;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

class SaveRecipe
{
    /**
     * Replaces the whole recipe; no items removes it.
     *
     * @param  list<array{ingredient_id: int, replaces_ingredient_id: int|null, quantity: string|null}>  $items
     */
    public function __invoke(ProductVariant|Modifier $owner, int $organizationId, array $items): void
    {
        $column = $owner instanceof ProductVariant ? 'product_variant_id' : 'modifier_id';

        DB::transaction(function () use ($owner, $organizationId, $items, $column): void {
            // Two saves of the same recipe take turns.
            $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->first();

            $recipe = Recipe::query()->where($column, $owner->getKey())->first();
            $before = $recipe ? $this->snapshot($recipe) : [];

            if ($items === []) {
                $recipe?->delete();
            } else {
                $recipe ??= Recipe::query()->create(['organization_id' => $organizationId, $column => $owner->getKey()]);
                $recipe->items()->delete();
                $recipe->items()->createMany($items);
            }

            $after = $items === [] ? [] : $this->snapshot($recipe->load('items'));

            if ($before !== $after) {
                Audit::record('recipe.updated', $owner, ['items' => $before], ['items' => $after]);
            }
        });
    }

    /** @return list<array<string, mixed>> */
    private function snapshot(Recipe $recipe): array
    {
        return array_values($recipe->items->map(fn (RecipeItem $item): array => [
            'ingredient_id' => $item->ingredient_id,
            'replaces_ingredient_id' => $item->replaces_ingredient_id,
            'quantity' => $item->quantity,
        ])->all());
    }
}
