<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Inventory\Actions\RecordStockEntry;
use App\Domain\Inventory\Actions\StockLedger;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\BranchInventory;
use App\Domain\Inventory\Models\Ingredient;
use App\Domain\Inventory\Models\StockMovement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StockEntryRequest;
use App\Http\Resources\StockMovementResource;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class InventoryController extends Controller
{
    /** Active ingredients, plus inactive ones that still have stock here. */
    public function index(Request $request, Branch $branch): JsonResponse
    {
        Gate::authorize(Permission::InventoryView->value);

        $balances = BranchInventory::query()->where('branch_id', $branch->id)->get()->keyBy('ingredient_id');
        $total = BigDecimal::of(0);

        $rows = Ingredient::query()
            ->visibleTo($this->actor($request))
            ->orderBy('name')
            ->get()
            ->filter(fn (Ingredient $i): bool => $i->is_active || (float) ($balances->get($i->id)->quantity ?? 0) !== 0.0)
            ->map(function (Ingredient $ingredient) use ($balances, &$total): array {
                $stock = $balances->get($ingredient->id);
                $quantity = BigDecimal::of($stock->quantity ?? '0.000');
                $minimum = BigDecimal::of($stock->minimum_quantity ?? '0.000');
                $value = $quantity->multipliedBy($stock->average_cost ?? '0')->toScale(2, RoundingMode::HalfUp);
                $total = $total->plus($value);

                return [
                    'ingredient_id' => $ingredient->id,
                    'name' => $ingredient->name,
                    'sku' => $ingredient->sku,
                    'unit' => $ingredient->unit->value,
                    'quantity' => (string) $quantity,
                    'minimum_quantity' => (string) $minimum,
                    'average_cost' => $stock->average_cost ?? '0.000000',
                    'value' => (string) $value,
                    'is_low' => $quantity->isNegative() || ($minimum->isPositive() && $quantity->compareTo($minimum) <= 0),
                ];
            })
            ->values();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'total_value' => (string) $total->toScale(2, RoundingMode::HalfUp),
                'low_count' => $rows->where('is_low', true)->count(),
            ],
        ]);
    }

    public function setMinimum(Request $request, Branch $branch, Ingredient $ingredient, StockLedger $ledger): Response
    {
        Gate::authorize(Permission::InventoryManage->value);

        $minimum = $request->validate([
            'minimum_quantity' => ['required', 'numeric', 'decimal:0,3', 'between:0,1000000000'],
        ])['minimum_quantity'];

        DB::transaction(function () use ($branch, $ingredient, $ledger, $minimum): void {
            $stock = $ledger->lock($branch, $ingredient->id);
            $before = $stock->minimum_quantity;
            $stock->minimum_quantity = (string) $minimum;
            $stock->save();

            if ($before !== $stock->minimum_quantity) {
                Audit::record('inventory.minimum_updated', $ingredient, ['minimum_quantity' => $before], ['minimum_quantity' => $stock->minimum_quantity], $branch->id);
            }
        });

        return response()->noContent();
    }

    public function movements(Request $request, Branch $branch): AnonymousResourceCollection
    {
        Gate::authorize(Permission::InventoryView->value);
        $ingredientId = $request->integer('ingredient_id');
        $type = MovementType::tryFrom($request->string('type')->value());

        return StockMovementResource::collection(
            StockMovement::query()
                ->where('branch_id', $branch->id)
                ->when($ingredientId > 0, fn ($query) => $query->where('ingredient_id', $ingredientId))
                ->when($type, fn ($query) => $query->where('type', $type))
                ->with('ingredient', 'user')
                ->latest('id')
                ->paginate($this->perPage($request)),
        );
    }

    public function storeEntry(StockEntryRequest $request, Branch $branch, RecordStockEntry $record): JsonResponse
    {
        $entry = $record(
            $branch,
            $this->actor($request),
            MovementType::from($request->string('type')->value()),
            $request->lines(),
            $request->validated('note'),
            (string) $request->validated('idempotency_key'),
        );

        return response()->json(['data' => ['id' => $entry->id, 'type' => $entry->type->value]], 201);
    }
}
