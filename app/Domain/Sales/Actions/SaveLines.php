<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Pricing\Cart;
use App\Domain\Sales\Pricing\CartLine;
use Brick\Math\BigDecimal;

/** Writes cart lines onto an order, copying names, prices and recipes. */
class SaveLines
{
    public function __invoke(Order $order, Cart $cart): void
    {
        foreach ($cart->lines as $index => $line) {
            $this->line($order, $line, $cart->totals['lines'][$index]);
        }
    }

    /** @param array{gross: BigDecimal, discount: BigDecimal, allocated: BigDecimal, total: BigDecimal} $amounts */
    private function line(Order $order, CartLine $line, array $amounts): void
    {
        $item = $order->items()->create([
            'product_variant_id' => $line->variant->id,
            'product_name' => $line->variant->product->name,
            'variant_name' => $line->variant->name,
            'category_name' => $line->variant->product->category->name,
            'quantity' => $line->quantity,
            'unit_price' => (string) $line->unitPrice->toScale(2),
            'gross_amount' => (string) $amounts['gross']->toScale(2),
            'discount' => (string) $amounts['discount']->toScale(2),
            'discount_type' => $line->discount['type'] ?? null,
            'discount_value' => $line->discount['value'] ?? null,
            'allocated_order_discount' => (string) $amounts['allocated']->toScale(2),
            'line_total' => (string) $amounts['total']->toScale(2),
            'unit_cost' => (string) $line->baseCost->toScale(6),
            'notes' => $line->notes,
            'needs_preparation' => $line->variant->product->needs_preparation,
        ]);

        foreach ($line->modifiers as $chosen) {
            $item->modifiers()->create([
                'modifier_id' => $chosen['modifier']->id,
                'group_name' => $chosen['group'],
                'name' => $chosen['modifier']->name,
                'price' => $chosen['modifier']->price,
            ]);
        }

        foreach ($line->consumption as $ingredient => $quantity) {
            $item->consumptions()->create(['ingredient_id' => $ingredient, 'quantity' => (string) $quantity->toScale(3)]);
        }
    }
}
