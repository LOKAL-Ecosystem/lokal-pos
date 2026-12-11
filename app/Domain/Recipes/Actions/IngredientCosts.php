<?php

namespace App\Domain\Recipes\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Models\BranchInventory;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;

class IngredientCosts
{
    /**
     * Cost per base unit. A branch's own average where it has one; otherwise the
     * average across the branches the user can see, weighted by stock on hand.
     * Ingredients never bought are absent.
     *
     * @return array<int, BigDecimal>
     */
    public function for(User $user, ?Branch $branch): array
    {
        $rows = BranchInventory::query()
            ->where('organization_id', $user->organization_id)
            ->when(! $user->isOwner(), fn ($query) => $query->whereIn('branch_id', $user->accessibleBranchIds()))
            ->where('average_cost', '>', 0)
            ->get()
            ->groupBy('ingredient_id');

        return $rows->map(function (Collection $stocks) use ($branch): BigDecimal {
            $own = $branch ? $stocks->firstWhere('branch_id', $branch->id) : null;

            if ($own instanceof BranchInventory) {
                return BigDecimal::of($own->average_cost);
            }

            $quantity = BigDecimal::of(0);
            $value = BigDecimal::of(0);
            $sum = BigDecimal::of(0);

            foreach ($stocks as $stock) {
                /** @var BranchInventory $stock */
                $sum = $sum->plus($stock->average_cost);

                if (BigDecimal::of($stock->quantity)->isPositive()) {
                    $quantity = $quantity->plus($stock->quantity);
                    $value = $value->plus(BigDecimal::of($stock->quantity)->multipliedBy($stock->average_cost));
                }
            }

            // With nothing on hand anywhere, the plain mean of the last prices.
            return $quantity->isPositive()
                ? $value->dividedBy($quantity, 6, RoundingMode::HalfUp)
                : $sum->dividedBy($stocks->count(), 6, RoundingMode::HalfUp);
        })->all();
    }
}
