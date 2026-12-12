<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Inventory\Enums\Unit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\Rule;

class PurchaseOrderRequest extends TransferLinesRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::PurchasingManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->lineRules(['required', 'numeric', 'gt:0']),
            // Per the unit chosen on the line, e.g. Rp150.000 a kg.
            'items.*.price' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:1000000000'],
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')
                ->where('organization_id', $this->user()?->getAttribute('organization_id'))
                ->where('is_active', true)
                ->whereNull('deleted_at')],
            'expected_date' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return list<array{ingredient_id: int, quantity: BigDecimal, unit_cost: BigDecimal}> */
    public function lines(): array
    {
        $lines = [];

        foreach ((array) $this->validated('items') as $item) {
            $factor = Unit::from($item['unit'])->factor();
            $lines[] = [
                'ingredient_id' => (int) $item['ingredient_id'],
                'quantity' => $this->inBaseUnit($item),
                // Price per chosen unit becomes price per base unit.
                'unit_cost' => BigDecimal::of((string) $item['price'])->dividedBy($factor, 6, RoundingMode::HalfUp),
            ];
        }

        return $lines;
    }
}
