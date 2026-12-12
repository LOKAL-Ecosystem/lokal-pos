<?php

namespace App\Domain\Sales\Pricing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * The single definition of what an order costs (docs/04-business-rules.md 4.1).
 * Pure arithmetic: every amount is rounded half-up to whole rupiah.
 *
 * @phpstan-type Totals array{
 *     lines: list<array{gross: BigDecimal, discount: BigDecimal, allocated: BigDecimal, total: BigDecimal}>,
 *     gross: BigDecimal, item_discount: BigDecimal, order_discount: BigDecimal,
 *     service_charge: BigDecimal, tax: BigDecimal, total: BigDecimal
 * }
 */
class PriceCalculator
{
    /**
     * @param  list<array{unit_price: BigDecimal, quantity: int, discount: array{type: string, value: string}|null}>  $lines
     *                                                                                                                        unit_price includes the chosen modifiers
     * @param  array{type: string, value: string}|null  $orderDiscount
     * @param  bool  $clamp  shrink an oversized discount instead of refusing it
     * @param  string  $pointsOff  rupiah that loyalty points pay for, on top of the order discount
     * @return Totals
     *
     * @throws ValidationException when a discount is larger than what it applies to
     */
    public static function calculate(
        array $lines,
        ?array $orderDiscount,
        string $serviceRate,
        string $taxRate,
        bool $taxInclusive,
        bool $taxOnService,
        bool $clamp = false,
        string $pointsOff = '0',
    ): array {
        $zero = BigDecimal::of(0);
        $result = [];
        $gross = $itemDiscount = $subtotal = $zero;

        foreach ($lines as $index => $line) {
            $lineGross = self::rupiah($line['unit_price']->multipliedBy($line['quantity']));
            $discount = self::discount($line['discount'], $lineGross, "items.{$index}.discount.value", $clamp);

            $result[] = ['gross' => $lineGross, 'discount' => $discount, 'allocated' => $zero, 'total' => $lineGross->minus($discount)];
            $gross = $gross->plus($lineGross);
            $itemDiscount = $itemDiscount->plus($discount);
            $subtotal = $subtotal->plus($lineGross->minus($discount));
        }

        $promo = self::discount($orderDiscount, $subtotal, 'discount.value', $clamp);
        // Points can only pay for what is left after the promotion.
        $off = $promo->plus(BigDecimal::min(BigDecimal::of($pointsOff), $subtotal->minus($promo)));

        if ($off->isPositive()) {
            // Rounding the running total, not each share, makes the shares add up.
            $running = $given = $zero;

            foreach ($result as $index => $line) {
                $running = $running->plus($line['total']);
                $upTo = $off->multipliedBy($running)->dividedBy($subtotal, 0, RoundingMode::HalfUp);
                $share = $upTo->minus($given);
                $given = $upTo;

                $result[$index]['allocated'] = $share;
                $result[$index]['total'] = $line['total']->minus($share);
            }
        }

        $net = $subtotal->minus($off);
        $service = self::percent($net, $serviceRate);
        $base = $taxOnService ? $net->plus($service) : $net;
        $tax = $taxInclusive
            ? $base->multipliedBy($taxRate)->dividedBy(BigDecimal::of(100)->plus($taxRate), 0, RoundingMode::HalfUp)
            : self::percent($base, $taxRate);

        return [
            'lines' => $result,
            'gross' => $gross,
            'item_discount' => $itemDiscount,
            'order_discount' => $off,
            'service_charge' => $service,
            'tax' => $tax,
            'total' => $taxInclusive ? $net->plus($service) : $net->plus($service)->plus($tax),
        ];
    }

    /** The cash due: to the nearest step, halves up. A step of 0 leaves it alone. */
    public static function roundCash(BigDecimal $amount, int $step): BigDecimal
    {
        return $step > 0
            ? $amount->dividedBy($step, 0, RoundingMode::HalfUp)->multipliedBy($step)
            : $amount;
    }

    /** @param array{type: string, value: string}|null $discount */
    private static function discount(?array $discount, BigDecimal $base, string $field, bool $clamp): BigDecimal
    {
        if ($discount === null) {
            return BigDecimal::of(0);
        }

        $amount = $discount['type'] === 'percent'
            ? self::percent($base, $discount['value'])
            : self::rupiah(BigDecimal::of($discount['value']));

        if ($amount->isGreaterThan($base) && $clamp) {
            return $base;
        }

        if ($amount->isGreaterThan($base)) {
            throw ValidationException::withMessages([$field => 'Diskon melebihi nilai yang didiskon.']);
        }

        return $amount;
    }

    private static function percent(BigDecimal $amount, string $rate): BigDecimal
    {
        return $amount->multipliedBy($rate)->dividedBy(100, 0, RoundingMode::HalfUp);
    }

    private static function rupiah(BigDecimal $amount): BigDecimal
    {
        return $amount->toScale(0, RoundingMode::HalfUp);
    }
}
