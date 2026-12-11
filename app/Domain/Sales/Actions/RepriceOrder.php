<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\OrderItem;
use App\Domain\Sales\Pricing\PriceCalculator;
use Brick\Math\BigDecimal;

/**
 * Totals of an unpaid order after its lines changed, from the prices and rates it
 * already carries. A discount larger than what is left shrinks with it.
 */
class RepriceOrder
{
    public function __invoke(Order $order): void
    {
        $items = $order->load('items.modifiers')->items;

        $totals = PriceCalculator::calculate(
            array_values($items->map(fn (OrderItem $item): array => [
                'unit_price' => $item->modifiers->reduce(
                    fn (BigDecimal $price, $modifier): BigDecimal => $price->plus($modifier->price),
                    BigDecimal::of($item->unit_price),
                ),
                'quantity' => $item->quantity,
                'discount' => $this->spec($item->discount_type, $item->discount_value),
            ])->all()),
            $this->spec($order->discount_type, $order->discount_value),
            $order->service_charge_rate,
            $order->tax_rate,
            $order->tax_inclusive,
            $order->tax_on_service,
            clamp: true,
        );

        $money = fn (BigDecimal $amount): string => (string) $amount->toScale(2);

        foreach ($items->values() as $index => $item) {
            $item->update([
                'gross_amount' => $money($totals['lines'][$index]['gross']),
                'discount' => $money($totals['lines'][$index]['discount']),
                'allocated_order_discount' => $money($totals['lines'][$index]['allocated']),
                'line_total' => $money($totals['lines'][$index]['total']),
            ]);
        }

        $order->update([
            'gross_amount' => $money($totals['gross']),
            'item_discount' => $money($totals['item_discount']),
            'order_discount' => $money($totals['order_discount']),
            'service_charge' => $money($totals['service_charge']),
            'tax_amount' => $money($totals['tax']),
            'total' => $money($totals['total']),
        ]);
    }

    /** @return array{type: string, value: string}|null */
    private function spec(?string $type, ?string $value): ?array
    {
        return $type === null || $value === null ? null : ['type' => $type, 'value' => $value];
    }
}
