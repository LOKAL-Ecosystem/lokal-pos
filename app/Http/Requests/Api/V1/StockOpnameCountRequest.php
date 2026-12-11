<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Inventory\Models\StockOpname;
use Brick\Math\BigDecimal;
use Illuminate\Validation\Rule;

class StockOpnameCountRequest extends StockLinesRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $opname = $this->route('stockOpname');
        $rules = $this->lineRules(['present', 'nullable', 'numeric', 'min:0'], 1000);
        $rules['items.*.ingredient_id'] = ['required', 'integer', 'distinct', Rule::exists('stock_opname_items', 'ingredient_id')
            ->where('stock_opname_id', $opname instanceof StockOpname ? $opname->id : 0)];

        return $rules;
    }

    /** @return array<int, BigDecimal|null> */
    public function counts(): array
    {
        $counts = [];

        foreach ((array) $this->validated('items') as $item) {
            $counts[(int) $item['ingredient_id']] = $item['quantity'] === null ? null : $this->inBaseUnit($item);
        }

        return $counts;
    }
}
