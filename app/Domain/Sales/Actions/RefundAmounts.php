<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Sales\Enums\PaymentMethod;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\Refund;
use App\Domain\Sales\Pricing\PriceCalculator;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * What returning some units of a paid order is worth. Shares are rounded on the
 * running total, so refunding everything in pieces returns exactly what was paid.
 */
class RefundAmounts
{
    /**
     * @param  array<int, int>  $quantities  units to return, by order item id
     * @return array{amount: BigDecimal, rounding: BigDecimal, net: BigDecimal, service: BigDecimal, tax: BigDecimal}
     *
     * @throws ValidationException
     */
    public function __invoke(Order $order, array $quantities, PaymentMethod $method, int $cashRounding): array
    {
        $order->loadMissing('items', 'payments');
        $done = $this->refunded($order);

        $zero = BigDecimal::of(0);
        $paid = BigDecimal::of($order->total);
        $lineSum = $order->items->reduce(fn (BigDecimal $sum, $item) => $sum->plus($item->line_total), $zero);

        // Each line's part of what was paid (service, tax and rounding included),
        // and then the part of it that belongs to the returned units.
        $running = $value = $items = $zero;
        $complete = true;

        foreach ($order->items as $item) {
            $before = $running;
            $running = $running->plus($item->line_total);
            $share = $this->portion($paid, $running, $lineSum)->minus($this->portion($paid, $before, $lineSum));

            $returned = $done[$item->id] ?? 0;
            $now = $quantities[$item->id] ?? 0;

            if ($now > $item->quantity - $returned) {
                throw ValidationException::withMessages(['items' => "{$item->product_name}: tinggal ".($item->quantity - $returned).' yang bisa dikembalikan.']);
            }

            $complete = $complete && $returned + $now === $item->quantity;
            $units = fn (BigDecimal $of): BigDecimal => $this->portion($of, BigDecimal::of($returned + $now), BigDecimal::of($item->quantity))
                ->minus($this->portion($of, BigDecimal::of($returned), BigDecimal::of($item->quantity)));

            $value = $value->plus($units($share));
            $items = $items->plus($units(BigDecimal::of($item->line_total)));
        }

        $earlier = Refund::query()->where('order_id', $order->id)->where('status', Refund::APPROVED)->get();
        $left = $earlier->reduce(fn (BigDecimal $rest, Refund $r) => $rest->minus($r->amount), $paid);

        // The last piece takes whatever rounding left behind.
        if ($complete) {
            $value = $left;
        }

        $value = BigDecimal::min($value, $left);
        $amount = $value;

        if ($method === PaymentMethod::Cash) {
            $amount = PriceCalculator::roundCash($value, $cashRounding);

            // Never more than is still held.
            if ($amount->isGreaterThan($left)) {
                $amount = $amount->minus($cashRounding);
            }
        } else {
            $this->checkMethod($order, $method, $amount, $earlier->all());
        }

        $itemTaxBase = $order->tax_on_service ? $lineSum->plus($order->service_charge) : $lineSum;
        $itemTax = $order->tax_inclusive ? $this->portion(BigDecimal::of($order->tax_amount), $items, $itemTaxBase) : $zero;

        return [
            'amount' => $amount,
            'rounding' => $amount->minus($value),
            'net' => $items->minus($itemTax),
            'service' => $this->portion(BigDecimal::of($order->service_charge), $items, $lineSum),
            'tax' => $this->portion(BigDecimal::of($order->tax_amount), $items, $lineSum),
        ];
    }

    /** @return array<int, int> units already returned, by order item id */
    public function refunded(Order $order): array
    {
        $units = [];

        $refunds = Refund::query()->where('order_id', $order->id)->where('status', Refund::APPROVED)->with('items')->get();

        foreach ($refunds as $refund) {
            foreach ($refund->items as $item) {
                $units[$item->order_item_id] = ($units[$item->order_item_id] ?? 0) + $item->quantity;
            }
        }

        return $units;
    }

    /** @param array<int, Refund> $earlier */
    private function checkMethod(Order $order, PaymentMethod $method, BigDecimal $amount, array $earlier): void
    {
        $paid = BigDecimal::of(0);

        foreach ($order->payments as $payment) {
            if ($payment->method === $method) {
                $paid = $paid->plus($payment->amount);
            }
        }

        foreach ($earlier as $refund) {
            if ($refund->method === $method) {
                $paid = $paid->minus($refund->amount);
            }
        }

        if ($paid->isZero()) {
            throw ValidationException::withMessages(['method' => 'Uang hanya bisa kembali lewat metode yang dipakai membayar, atau tunai.']);
        }

        if ($amount->isGreaterThan($paid)) {
            throw ValidationException::withMessages(['method' => 'Melebihi yang dibayar lewat metode ini (Rp'.number_format($paid->toFloat(), 0, ',', '.').'). Kembalikan tunai.']);
        }
    }

    /** amount × part ÷ whole, in whole rupiah. */
    private function portion(BigDecimal $amount, BigDecimal $part, BigDecimal $whole): BigDecimal
    {
        return $whole->isZero()
            ? BigDecimal::of(0)
            : $amount->multipliedBy($part)->dividedBy($whole, 0, RoundingMode::HalfUp);
    }
}
