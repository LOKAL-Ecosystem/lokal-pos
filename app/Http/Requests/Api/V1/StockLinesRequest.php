<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Inventory\Enums\Unit;
use App\Domain\Inventory\Models\Ingredient;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Shared by every request that lists quantities of ingredients. */
abstract class StockLinesRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The branch binding already limits this to branches the user can access.
        return (bool) $this->user()?->can(Permission::InventoryManage->value);
    }

    /**
     * @param  list<mixed>  $quantity  rules for each line's quantity
     * @return array<string, mixed>
     */
    protected function lineRules(array $quantity, int $max = 100): array
    {
        return [
            'items' => ['required', 'array', 'min:1', "max:{$max}"],
            'items.*.ingredient_id' => ['required', 'integer', 'distinct', Rule::exists('ingredients', 'id')
                ->where('organization_id', $this->user()?->getAttribute('organization_id'))
                ->whereNull('deleted_at')],
            'items.*.quantity' => [...$quantity, 'decimal:0,3', 'max:10000000'],
            'items.*.unit' => ['required', Rule::enum(Unit::class)],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $items = (array) $this->input('items');
            $units = Ingredient::query()->whereKey(array_column($items, 'ingredient_id'))->get()->pluck('unit', 'id');

            foreach ($items as $index => $item) {
                if (isset($item['unit']) && Unit::from($item['unit'])->base() !== $units->get((int) $item['ingredient_id'])) {
                    $validator->errors()->add("items.{$index}.unit", 'Satuan tidak cocok dengan bahan ini.');
                }
            }
        }];
    }

    /** @param array<string, mixed> $item */
    protected function inBaseUnit(array $item): BigDecimal
    {
        return BigDecimal::of((string) $item['quantity'])->multipliedBy(Unit::from($item['unit'])->factor());
    }
}
