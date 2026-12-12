<?php

namespace App\Http\Requests\Api\V1;

use Brick\Math\BigDecimal;

/** Ingredient quantities of a transfer step, in the units the person chose. */
abstract class TransferLinesRequest extends StockLinesRequest
{
    /** @return array<int, BigDecimal> base units, by ingredient id */
    public function quantities(): array
    {
        $quantities = [];

        foreach ((array) $this->validated('items', []) as $item) {
            $quantities[(int) $item['ingredient_id']] = $this->inBaseUnit($item);
        }

        return $quantities;
    }
}
