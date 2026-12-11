<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Inventory\Actions\StockLedger;
use App\Domain\Inventory\Models\BranchInventory;
use Brick\Math\BigDecimal;

/**
 * An early warning, without locks. The binding check is the stock ledger's,
 * inside the checkout transaction.
 */
class StockShortages
{
    public function __construct(private StockLedger $ledger) {}

    /**
     * @param  array<int, BigDecimal>  $needed  by ingredient id
     * @return list<string> empty when the branch has enough, or sells below zero
     */
    public function __invoke(Branch $branch, array $needed): array
    {
        if ($branch->allow_negative_stock || $needed === []) {
            return [];
        }

        $onHand = BranchInventory::query()
            ->where('branch_id', $branch->id)
            ->whereIn('ingredient_id', array_keys($needed))
            ->pluck('quantity', 'ingredient_id');

        $shortages = [];

        foreach ($needed as $ingredient => $quantity) {
            $available = BigDecimal::of((string) $onHand->get($ingredient, '0'));

            if ($available->isLessThan($quantity)) {
                $shortages[] = $this->ledger->shortage($ingredient, $available);
            }
        }

        return $shortages;
    }
}
