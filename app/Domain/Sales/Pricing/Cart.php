<?php

namespace App\Domain\Sales\Pricing;

use App\Domain\Customers\Models\Customer;
use App\Domain\Sales\Enums\OrderType;
use Brick\Math\BigDecimal;

/**
 * A priced order that has not been saved.
 *
 * @phpstan-import-type Totals from PriceCalculator
 */
final readonly class Cart
{
    /**
     * @param  list<CartLine>  $lines
     * @param  Totals  $totals  with one entry per line, in the same order
     */
    public function __construct(
        public OrderType $type,
        public array $lines,
        public array $totals,
        public string $serviceRate,
        public bool $needsPreparation,
        public ?Customer $customer = null,
        public int $pointsRedeemed = 0,
        public ?BigDecimal $pointsValue = null,
    ) {}

    /** @return array<int, BigDecimal> everything the order takes from stock */
    public function consumption(): array
    {
        $total = [];

        foreach ($this->lines as $line) {
            foreach ($line->consumption as $ingredient => $quantity) {
                $total[$ingredient] = isset($total[$ingredient]) ? $total[$ingredient]->plus($quantity) : $quantity;
            }
        }

        return $total;
    }
}
