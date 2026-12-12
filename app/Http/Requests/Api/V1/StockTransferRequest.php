<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Models\Branch;
use Brick\Math\BigDecimal;
use Illuminate\Validation\Rule;

class StockTransferRequest extends TransferLinesRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Branch $to */
        $to = $this->route('branch');

        return [
            ...$this->lineRules(['required', 'numeric', 'gt:0']),
            'from_branch_id' => ['required', 'integer', Rule::notIn([$to->id]), Rule::exists('branches', 'id')
                ->where('organization_id', $to->organization_id)
                ->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return list<array{ingredient_id: int, quantity: BigDecimal}> */
    public function lines(): array
    {
        $lines = [];

        foreach ($this->quantities() as $ingredient => $quantity) {
            $lines[] = ['ingredient_id' => $ingredient, 'quantity' => $quantity];
        }

        return $lines;
    }
}
