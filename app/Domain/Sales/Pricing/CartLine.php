<?php

namespace App\Domain\Sales\Pricing;

use App\Domain\Catalog\Models\Modifier;
use App\Domain\Catalog\Models\ProductVariant;
use Brick\Math\BigDecimal;

/** One requested line, resolved against the menu of the branch. */
final readonly class CartLine
{
    /**
     * @param  list<array{modifier: Modifier, group: string}>  $modifiers
     * @param  array<int, BigDecimal>  $consumption  for the whole line, by ingredient id
     * @param  BigDecimal  $baseCost  per unit: the typed cost of a variant without a recipe
     * @param  array{type: string, value: string}|null  $discount
     */
    public function __construct(
        public ProductVariant $variant,
        public int $quantity,
        public BigDecimal $unitPrice,
        public array $modifiers,
        public array $consumption,
        public BigDecimal $baseCost,
        public ?array $discount,
        public ?string $notes,
    ) {}

    /** What one unit sells for, modifiers included. */
    public function sellingPrice(): BigDecimal
    {
        return array_reduce(
            $this->modifiers,
            fn (BigDecimal $total, array $chosen): BigDecimal => $total->plus($chosen['modifier']->price),
            $this->unitPrice,
        );
    }
}
