<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Inventory\Enums\Unit;
use App\Domain\Inventory\Models\Ingredient;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class IngredientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::CatalogManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $organization = $this->user()?->getAttribute('organization_id');
        $ingredient = $this->route('ingredient');
        $ingredient = $ingredient instanceof Ingredient ? $ingredient : null;

        return [
            'name' => ['required', 'string', 'max:150', Rule::unique('ingredients', 'name')
                ->where('organization_id', $organization)->whereNull('deleted_at')->ignore($ingredient?->id)],
            'sku' => ['nullable', 'string', 'max:40', Rule::unique('ingredients', 'sku')
                ->where('organization_id', $organization)->ignore($ingredient?->id)],
            // Only base units: quantities are stored in them.
            'unit' => ['required', Rule::enum(Unit::class)->only([Unit::Gram, Unit::Millilitre, Unit::Piece]), $this->unitStaysOnceUsed($ingredient)],
            'is_active' => ['required', 'boolean'],
        ];
    }

    private function unitStaysOnceUsed(?Ingredient $ingredient): Closure
    {
        return function (string $attribute, mixed $unit, Closure $fail) use ($ingredient): void {
            if ($ingredient === null || $ingredient->unit->value === $unit) {
                return;
            }

            foreach (['stock_movements', 'stock_adjustment_items', 'stock_opname_items', 'recipe_items'] as $table) {
                if (DB::table($table)->where('ingredient_id', $ingredient->id)->exists()) {
                    $fail('Satuan tidak bisa diubah setelah bahan punya riwayat stok atau dipakai resep.');

                    return;
                }
            }

            if (DB::table('recipe_items')->where('replaces_ingredient_id', $ingredient->id)->exists()) {
                $fail('Satuan tidak bisa diubah selama bahan diganti oleh sebuah tambahan.');
            }
        };
    }
}
