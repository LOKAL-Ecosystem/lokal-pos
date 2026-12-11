<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Inventory\Enums\MovementType;
use Brick\Math\BigDecimal;
use Illuminate\Validation\Rule;

class StockEntryRequest extends StockLinesRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->lineRules(['required', 'numeric', 'gt:0']),
            'type' => ['required', Rule::enum(MovementType::class)->only(MovementType::manual())],
            // Stock that disappears needs an explanation.
            'note' => [Rule::requiredIf(fn () => $this->input('type') !== MovementType::ManualIn->value), 'nullable', 'string', 'max:255'],
            'items.*.total_cost' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,999999999999'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ];
    }

    /** @return list<array{ingredient_id: int, quantity: BigDecimal, total_cost: string|null}> */
    public function lines(): array
    {
        return array_values(array_map(fn (array $item): array => [
            'ingredient_id' => (int) $item['ingredient_id'],
            'quantity' => $this->inBaseUnit($item),
            'total_cost' => isset($item['total_cost']) ? (string) $item['total_cost'] : null,
        ], (array) $this->validated('items')));
    }
}
