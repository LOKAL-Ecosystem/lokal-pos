<?php

namespace App\Domain\Recipes\Actions;

use App\Domain\Recipes\Models\RecipeItem;
use Brick\Math\BigDecimal;

/**
 * What one sold unit uses. The single definition: cost figures use it now and
 * the stock deduction at checkout will use it too.
 */
class Consumption
{
    /**
     * Additions are totalled first, replacements applied last, so "oat milk"
     * also covers milk that another modifier added.
     *
     * @param  iterable<RecipeItem>  $variant  the variant's recipe
     * @param  iterable<iterable<RecipeItem>>  $modifiers  one recipe per chosen modifier, in menu order
     * @return array<int, BigDecimal> quantity in base units by ingredient id
     */
    public static function of(iterable $variant, iterable $modifiers = []): array
    {
        $total = [];
        $replacements = [];

        $add = function (int $ingredient, BigDecimal|string $quantity) use (&$total): void {
            $total[$ingredient] = ($total[$ingredient] ?? BigDecimal::of('0.000'))->plus($quantity);
        };

        foreach ($variant as $item) {
            $add($item->ingredient_id, (string) $item->quantity);
        }

        foreach ($modifiers as $items) {
            foreach ($items as $item) {
                if ($item->replaces_ingredient_id === null) {
                    $add($item->ingredient_id, (string) $item->quantity);
                } else {
                    // The first replacement of an ingredient wins.
                    $replacements[$item->replaces_ingredient_id] ??= $item->ingredient_id;
                }
            }
        }

        // Decided against the totals before any swap, so swaps never chain.
        $swapped = array_intersect_key($total, $replacements);
        $total = array_diff_key($total, $replacements);

        foreach ($swapped as $from => $quantity) {
            $add($replacements[$from], $quantity);
        }

        return $total;
    }
}
