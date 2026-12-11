<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\Models\Modifier;
use App\Domain\Catalog\Models\ModifierGroup;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductBranchSetting;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Inventory\Models\Ingredient;
use App\Domain\Recipes\Actions\Consumption;
use App\Domain\Recipes\Actions\IngredientCosts;
use App\Domain\Recipes\Actions\SaveRecipe;
use App\Domain\Recipes\Models\Recipe;
use App\Domain\Recipes\Models\RecipeItem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RecipeRequest;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class RecipeController extends Controller
{
    /** Recipes of a product with theoretical cost, at one branch's prices or overall. */
    public function product(Request $request, Product $product, IngredientCosts $costs): JsonResponse
    {
        Gate::authorize(Permission::CatalogManage->value);
        $actor = $this->actor($request);
        $branchId = $request->integer('branch_id');
        $branch = $branchId > 0 ? Branch::query()->visibleTo($actor)->findOrFail($branchId) : null;

        $variants = $product->variants;
        $modifiers = $product->modifierGroups->load('modifiers')->flatMap(fn (ModifierGroup $g) => $g->modifiers->where('is_active', true));
        $recipes = Recipe::query()->whereIn('product_variant_id', $variants->modelKeys())->with('items')->get()->keyBy('product_variant_id');
        $extras = Recipe::query()->whereIn('modifier_id', $modifiers->pluck('id'))->with('items')->get()->keyBy('modifier_id');
        $prices = $branch
            ? ProductBranchSetting::query()->where('branch_id', $branch->id)->whereNotNull('price')->pluck('price', 'product_variant_id')
            : collect();
        $unitCosts = $costs->for($actor, $branch);
        $names = Ingredient::withTrashed()->where('organization_id', $actor->organization_id)->pluck('name', 'id');

        return response()->json(['data' => [
            'name' => $product->name,
            'variants' => $variants->map(function (ProductVariant $variant) use ($recipes, $extras, $modifiers, $prices, $unitCosts, $names): array {
                $items = $recipes->get($variant->id)->items ?? collect();
                $price = BigDecimal::of((string) $prices->get($variant->id, $variant->price));
                $used = Consumption::of($items);
                $base = $this->total($used, $unitCosts);
                // Without a recipe the cost typed on the variant stands in.
                $cost = $items->isEmpty() ? BigDecimal::ofNullable($variant->manual_cost) : $base;
                $margin = $cost === null ? null : $price->minus($cost);

                return [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'price' => (string) $price->toScale(2),
                    'items' => $this->presentItems($items),
                    'cost' => $cost === null ? null : (string) $cost->toScale(2, RoundingMode::HalfUp),
                    'cost_source' => $items->isNotEmpty() ? 'recipe' : ($cost === null ? null : 'manual'),
                    'margin' => $margin === null ? null : (string) $margin->toScale(2, RoundingMode::HalfUp),
                    'margin_percent' => $margin === null || $price->isZero()
                        ? null
                        : (string) $margin->multipliedBy(100)->dividedBy($price, 1, RoundingMode::HalfUp),
                    // Ingredients counted as free because they were never bought.
                    'missing_cost' => collect(array_keys($used))->reject(fn (int $id) => isset($unitCosts[$id]))->map(fn (int $id) => $names->get($id))->values(),
                    'modifiers' => $modifiers->map(function (Modifier $modifier) use ($items, $extras, $base, $unitCosts): array {
                        $recipe = $extras->get($modifier->id);
                        $with = Consumption::of($items, $recipe ? [$recipe->items] : []);

                        return [
                            'id' => $modifier->id,
                            'name' => $modifier->name,
                            'price' => $modifier->price,
                            // Unknown without a base recipe: there is nothing to swap in it.
                            'added_cost' => $recipe && $items->isNotEmpty() ? (string) $this->total($with, $unitCosts)->minus($base)->toScale(2, RoundingMode::HalfUp) : null,
                        ];
                    })->values(),
                ];
            }),
        ]]);
    }

    public function group(ModifierGroup $modifierGroup): JsonResponse
    {
        Gate::authorize(Permission::CatalogManage->value);
        $modifiers = $modifierGroup->modifiers;
        $recipes = Recipe::query()->whereIn('modifier_id', $modifiers->modelKeys())->with('items')->get()->keyBy('modifier_id');

        return response()->json(['data' => [
            'name' => $modifierGroup->name,
            'modifiers' => $modifiers->map(fn (Modifier $modifier): array => [
                'id' => $modifier->id,
                'name' => $modifier->name,
                'items' => $this->presentItems($recipes->get($modifier->id)->items ?? collect()),
            ]),
        ]]);
    }

    public function updateVariant(RecipeRequest $request, ProductVariant $variant, SaveRecipe $save): Response
    {
        $save($variant, $this->actor($request)->organization_id, $request->items());

        return response()->noContent();
    }

    public function updateModifier(RecipeRequest $request, Modifier $modifier, SaveRecipe $save): Response
    {
        $save($modifier, $this->actor($request)->organization_id, $request->items());

        return response()->noContent();
    }

    /**
     * @param  array<int, BigDecimal>  $used
     * @param  array<int, BigDecimal>  $unitCosts
     */
    private function total(array $used, array $unitCosts): BigDecimal
    {
        $total = BigDecimal::of(0);

        foreach ($used as $ingredient => $quantity) {
            $total = $total->plus($quantity->multipliedBy($unitCosts[$ingredient] ?? 0));
        }

        return $total;
    }

    /**
     * @param  Collection<int, RecipeItem>  $items
     * @return list<array<string, mixed>>
     */
    private function presentItems(Collection $items): array
    {
        return array_values($items->map(fn (RecipeItem $item): array => [
            'ingredient_id' => $item->ingredient_id,
            'replaces_ingredient_id' => $item->replaces_ingredient_id,
            'quantity' => $item->quantity,
        ])->all());
    }
}
