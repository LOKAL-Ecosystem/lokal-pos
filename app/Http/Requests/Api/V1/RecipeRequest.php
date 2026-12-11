<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Inventory\Enums\Unit;
use App\Domain\Inventory\Models\Ingredient;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RecipeRequest extends StockLinesRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::CatalogManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = $this->lineRules([]);
        $exists = $rules['items.*.ingredient_id'][3];

        return [
            // An empty list removes the recipe.
            'items' => ['present', 'array', 'max:50'],
            'items.*.ingredient_id' => ['required', 'integer', $exists],
            // Only a modifier can swap one ingredient for another.
            'items.*.replaces_ingredient_id' => $this->route('modifier') === null
                ? ['prohibited']
                : ['nullable', 'integer', 'different:items.*.ingredient_id', $exists],
            'items.*.quantity' => ['nullable', 'required_without:items.*.replaces_ingredient_id', 'numeric', 'gt:0', 'decimal:0,3', 'max:100000'],
            'items.*.unit' => ['required_without:items.*.replaces_ingredient_id', Rule::enum(Unit::class)],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $added = [];
            $replaced = [];
            $items = (array) $this->input('items');
            $units = Ingredient::query()
                ->whereKey([...array_column($items, 'ingredient_id'), ...array_filter(array_column($items, 'replaces_ingredient_id'))])
                ->get()->pluck('unit', 'id');

            foreach ($items as $index => $item) {
                $ingredient = (int) $item['ingredient_id'];
                $from = isset($item['replaces_ingredient_id']) ? (int) $item['replaces_ingredient_id'] : null;

                if ($from === null) {
                    if (in_array($ingredient, $added, true)) {
                        $validator->errors()->add("items.{$index}.ingredient_id", 'Bahan ini sudah ada di atas.');
                    }
                    $added[] = $ingredient;

                    continue;
                }

                if (in_array($from, $replaced, true)) {
                    $validator->errors()->add("items.{$index}.replaces_ingredient_id", 'Bahan ini sudah diganti di atas.');
                }
                $replaced[] = $from;

                // The quantity carries over, so it must mean the same thing.
                if ($units->get($from) !== $units->get($ingredient)) {
                    $validator->errors()->add("items.{$index}.ingredient_id", 'Pengganti harus bersatuan sama.');
                }
            }
        }];
    }

    /** @return list<array{ingredient_id: int, replaces_ingredient_id: int|null, quantity: string|null}> */
    public function items(): array
    {
        return array_values(array_map(function (array $item): array {
            $from = isset($item['replaces_ingredient_id']) ? (int) $item['replaces_ingredient_id'] : null;

            return [
                'ingredient_id' => (int) $item['ingredient_id'],
                'replaces_ingredient_id' => $from,
                'quantity' => $from === null ? (string) $this->inBaseUnit($item)->toScale(3) : null,
            ];
        }, (array) $this->validated('items')));
    }
}
