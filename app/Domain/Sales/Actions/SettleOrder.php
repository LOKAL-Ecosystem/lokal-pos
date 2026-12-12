<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Customers\Actions\LoyaltyLedger;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Actions\StockLedger;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Sales\Enums\PaymentMethod;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\OrderItem;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Pricing\PriceCalculator;
use App\Domain\Workforce\Models\CashSession;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * The moment a sale becomes final: payments, stock and receipt number together.
 * Runs inside the caller's transaction, with the session (and a saved order) locked.
 */
class SettleOrder
{
    public function __construct(private StockLedger $ledger, private DocumentNumber $numbers, private LoyaltyLedger $loyalty) {}

    /**
     * @param  list<array{method: string, amount?: mixed, tendered?: mixed, reference?: string|null}>  $payments
     *                                                                                                            they must cover the order in full
     * @param  bool  $served  true for an open bill: the goods are already gone, so stock may go negative
     *
     * @throws ValidationException
     */
    public function __invoke(Order $order, Branch $branch, CashSession $session, User $user, array $payments, bool $served): void
    {
        abort_if($order->stock_deducted_at !== null, 409, 'Pesanan sudah dibayar.');
        abort_if($order->cancelled_at !== null, 409, 'Pesanan sudah dibatalkan.');

        [$rows, $rounding] = $this->payments(BigDecimal::of($order->total), $branch->cash_rounding, $payments);

        $order->fill([
            'rounding' => (string) $rounding->toScale(2),
            'total' => (string) BigDecimal::of($order->total)->plus($rounding)->toScale(2),
            'payment_status' => PaymentStatus::Paid,
            'paid_at' => now(),
            'cash_register_session_id' => $session->id,
            'receipt_number' => $this->numbers->next($branch, DocumentNumber::RECEIPT, $order->business_date),
        ]);

        foreach ($rows as $row) {
            $order->payments()->create([
                ...$row,
                'cash_register_session_id' => $session->id,
                'user_id' => $user->id,
                'status' => Payment::CONFIRMED,
                'paid_at' => now(),
            ]);
        }

        $order->cogs_total = (string) $this->deductStock($order, $branch, $user, $served)->toScale(2, RoundingMode::HalfUp);
        $order->stock_deducted_at = now();
        $this->loyalty->settle($order, $user);
        $order->save();

        Audit::record('order.paid', $order, [], [
            'receipt_number' => $order->receipt_number,
            'total' => $order->total,
            'discount' => (string) BigDecimal::of($order->item_discount)->plus($order->order_discount),
        ], $branch->id, $user);
    }

    /**
     * @param  list<array{method: string, amount?: mixed, tendered?: mixed, reference?: string|null}>  $payments
     * @return array{list<array<string, mixed>>, BigDecimal} payment rows and the cash rounding
     */
    private function payments(BigDecimal $due, int $step, array $payments): array
    {
        $rows = [];
        $cash = null;
        $remaining = $due;

        foreach ($payments as $payment) {
            if ($payment['method'] === PaymentMethod::Cash->value) {
                $cash = $payment;

                continue;
            }

            $amount = BigDecimal::of((string) ($payment['amount'] ?? '0'));
            $remaining = $remaining->minus($amount);
            $rows[] = [
                'method' => $payment['method'],
                'amount' => (string) $amount->toScale(2),
                'reference' => $payment['reference'] ?? null,
            ];
        }

        // Without cash the others must match exactly; with cash they must leave something for it.
        $covered = $cash === null
            ? $remaining->isZero()
            : $remaining->isPositive() || ($remaining->isZero() && $rows === []);

        if (! $covered) {
            throw ValidationException::withMessages(['payments' => 'Jumlah pembayaran tidak sama dengan total '.$this->rupiah($due).'.']);
        }

        if ($cash === null) {
            return [$rows, BigDecimal::of(0)];
        }

        $owed = PriceCalculator::roundCash($remaining, $step);
        $tendered = BigDecimal::of((string) ($cash['tendered'] ?? $owed));

        if ($tendered->isLessThan($owed)) {
            throw ValidationException::withMessages(['payments' => 'Uang diterima kurang. Tagihan tunai '.$this->rupiah($owed).'.']);
        }

        $rows[] = [
            'method' => PaymentMethod::Cash->value,
            'amount' => (string) $owed->toScale(2),
            'tendered' => (string) $tendered->toScale(2),
            'change_amount' => (string) $tendered->minus($owed)->toScale(2),
        ];

        return [$rows, $owed->minus($remaining)];
    }

    /** @return BigDecimal the cost of what was sold */
    private function deductStock(Order $order, Branch $branch, User $user, bool $served): BigDecimal
    {
        $order->load('items.consumptions');

        $needed = [];

        foreach ($order->items as $item) {
            foreach ($item->consumptions as $used) {
                $needed[$used->ingredient_id] = ($needed[$used->ingredient_id] ?? BigDecimal::of(0))->plus($used->quantity);
            }
        }

        $costs = [];

        if ($needed !== []) {
            $lines = [];

            foreach ($needed as $ingredient => $quantity) {
                $lines[] = ['ingredient_id' => $ingredient, 'quantity' => $quantity->negated(), 'field' => 'items'];
            }

            $this->ledger->post($branch, MovementType::Sale, $order, $user, $lines, allowNegative: $served);

            // The ledger priced each line at the average it held under the lock.
            $costs = StockMovement::query()
                ->where('reference_type', $order->getMorphClass())
                ->where('reference_id', $order->id)
                ->where('type', MovementType::Sale)
                ->pluck('unit_cost', 'ingredient_id')
                ->all();
        }

        return $order->items->reduce(function (BigDecimal $total, OrderItem $item) use ($costs): BigDecimal {
            $cost = BigDecimal::of($item->unit_cost)->multipliedBy($item->quantity);

            foreach ($item->consumptions as $used) {
                $used->unit_cost = (string) ($costs[$used->ingredient_id] ?? '0');
                $used->save();
                $cost = $cost->plus(BigDecimal::of($used->quantity)->multipliedBy($used->unit_cost));
            }

            $item->unit_cost = (string) $cost->dividedBy($item->quantity, 6, RoundingMode::HalfUp);
            $item->save();

            return $total->plus($cost);
        }, BigDecimal::of(0));
    }

    private function rupiah(BigDecimal $amount): string
    {
        return 'Rp'.number_format($amount->toFloat(), 0, ',', '.');
    }
}
