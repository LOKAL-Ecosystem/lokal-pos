<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Sales\Models\Order;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Settles an open bill. Whoever takes the money records it on their own drawer. */
class PayOrder
{
    public function __construct(private TakingMoney $money, private SettleOrder $settle) {}

    /** @param list<array{method: string, amount?: mixed, tendered?: mixed, reference?: string|null}> $payments */
    public function __invoke(Order $order, Branch $branch, User $user, array $payments, string $expected, string $key): Order
    {
        $hash = hash('sha256', (string) json_encode([$payments, $expected]));

        if ($this->alreadyDone($order->refresh(), $key, $hash)) {
            return $order;
        }

        $sessionId = $this->money->sessionId($branch, $user);

        return DB::transaction(function () use ($order, $branch, $user, $payments, $expected, $key, $hash, $sessionId): Order {
            // Always the session first, then the order.
            $session = $this->money->lock($sessionId);
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($this->alreadyDone($locked, $key, $hash)) {
                return $locked;
            }

            // Items may have been added since the cashier looked at the bill.
            if (! BigDecimal::of($locked->total)->isEqualTo($expected)) {
                throw ValidationException::withMessages([
                    'expected_total' => 'Tagihan berubah. Total sekarang Rp'.number_format((float) $locked->total, 0, ',', '.').'.',
                ]);
            }

            $locked->fill(['payment_key' => $key, 'payment_hash' => $hash]);
            ($this->settle)($locked, $branch, $session, $user, $payments, served: true);

            return $locked;
        }, attempts: 3);
    }

    /** True for a repeat of the request that paid it; any other one is refused. */
    private function alreadyDone(Order $order, string $key, string $hash): bool
    {
        if ($order->stock_deducted_at === null) {
            return false;
        }

        abort_unless($order->payment_key === $key && $order->payment_hash === $hash, 409, 'Pesanan sudah dibayar.');

        return true;
    }
}
