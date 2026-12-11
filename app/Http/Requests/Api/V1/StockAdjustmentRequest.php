<?php

namespace App\Http\Requests\Api\V1;

use Brick\Math\BigDecimal;

class StockAdjustmentRequest extends StockLinesRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->lineRules(['required', 'numeric', 'not_in:0', 'min:-10000000']),
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return list<array{ingredient_id: int, quantity: BigDecimal}> */
    public function lines(): array
    {
        return array_values(array_map(fn (array $item): array => [
            'ingredient_id' => (int) $item['ingredient_id'],
            'quantity' => $this->inBaseUnit($item),
        ], (array) $this->validated('items')));
    }
}
