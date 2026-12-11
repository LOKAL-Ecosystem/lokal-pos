<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Inventory\Enums\AdjustmentStatus;
use App\Domain\Inventory\Enums\OpnameStatus;
use App\Domain\Inventory\Enums\Unit;
use App\Domain\Inventory\Models\BranchInventory;
use App\Domain\Inventory\Models\Ingredient;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Recipes\Models\Recipe;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IngredientRequest;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class IngredientController extends Controller
{
    public function units(): JsonResponse
    {
        return response()->json(['data' => array_map(fn (Unit $unit): array => [
            'code' => $unit->value,
            'label' => $unit->label(),
            'base' => $unit->base()->value,
            'factor' => $unit->factor(),
        ], Unit::cases())]);
    }

    /** Not paginated: a café keeps at most a few hundred ingredients. */
    public function index(Request $request): JsonResponse
    {
        // Stock keepers need the list to record movements.
        abort_unless(
            Gate::any([Permission::CatalogManage->value, Permission::InventoryView->value]),
            403,
        );

        return response()->json([
            'data' => Ingredient::query()->visibleTo($this->actor($request))->orderBy('name')->get()->map($this->present(...)),
        ]);
    }

    public function store(IngredientRequest $request): JsonResponse
    {
        $ingredient = new Ingredient;
        $ingredient->organization_id = $this->actor($request)->organization_id;

        return $this->save($ingredient, $request, 201);
    }

    public function update(IngredientRequest $request, Ingredient $ingredient): JsonResponse
    {
        return $this->save($ingredient, $request, 200);
    }

    public function destroy(Ingredient $ingredient): Response
    {
        Gate::authorize(Permission::CatalogManage->value);

        abort_if(
            BranchInventory::query()->where('ingredient_id', $ingredient->id)->where('quantity', '!=', 0)->exists(),
            409,
            'Bahan masih punya stok di cabang. Nonaktifkan saja, atau kosongkan stoknya dulu.',
        );

        $pending = StockAdjustment::query()->where('status', AdjustmentStatus::Pending)
            ->whereRelation('items', 'ingredient_id', $ingredient->id)->exists();
        $counting = StockOpname::query()->whereIn('status', OpnameStatus::open())
            ->whereRelation('items', 'ingredient_id', $ingredient->id)->exists();
        abort_if($pending || $counting, 409, 'Selesaikan dulu penyesuaian atau opname yang memuat bahan ini.');

        // Recipes of removed products or modifiers no longer matter.
        $inRecipe = Recipe::query()
            ->where(fn ($query) => $query->whereHas('variant.product')->orWhereHas('modifier.group'))
            ->whereHas('items', fn ($items) => $items->where('ingredient_id', $ingredient->id)->orWhere('replaces_ingredient_id', $ingredient->id))
            ->exists();
        abort_if($inRecipe, 409, 'Bahan masih dipakai di resep. Ubah resepnya dulu.');

        DB::transaction(function () use ($ingredient): void {
            $ingredient->delete();
            Audit::record('ingredient.deleted', $ingredient, ['name' => $ingredient->name]);
        });

        return response()->noContent();
    }

    private function save(Ingredient $ingredient, IngredientRequest $request, int $status): JsonResponse
    {
        DB::transaction(function () use ($ingredient, $request): void {
            $ingredient->fill($request->validated());
            Audit::save($ingredient, 'ingredient');
        });

        return response()->json(['data' => $this->present($ingredient)], $status);
    }

    /** @return array<string, mixed> */
    private function present(Ingredient $ingredient): array
    {
        return [
            'id' => $ingredient->id,
            'name' => $ingredient->name,
            'sku' => $ingredient->sku,
            'unit' => $ingredient->unit->value,
            'is_active' => $ingredient->is_active,
        ];
    }
}
