<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Actions\StockLedger;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Sales\Enums\OrderStatus;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\OrderChange;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** Drops an unpaid order. No money moves; what was already made is waste. */
class CancelOrder
{
    public function __construct(private StockLedger $ledger) {}

    public function __invoke(Order $order, Branch $branch, User $user, string $reason, bool $wasted, string $key): Order
    {
        $hash = hash('sha256', (string) json_encode([OrderChange::CANCEL, $reason, $wasted]));

        return DB::transaction(function () use ($order, $branch, $user, $reason, $wasted, $key, $hash): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $done = OrderChange::query()->where('order_id', $locked->id)->where('idempotency_key', $key)->first();

            if ($done !== null) {
                abort_if($done->request_hash !== $hash, 409, 'Idempotency-Key sudah dipakai untuk data lain.');

                return $locked;
            }

            abort_unless($locked->paid_at === null, 409, 'Pesanan sudah dibayar. Gunakan void atau refund.');
            abort_unless($locked->cancelled_at === null, 409, 'Pesanan sudah dibatalkan.');

            $locked->load('items.consumptions');

            $change = OrderChange::query()->create([
                'order_id' => $locked->id,
                'user_id' => $user->id,
                'type' => OrderChange::CANCEL,
                'items' => $locked->items->map(fn ($item): array => [
                    'name' => $item->product_name, 'variant' => $item->variant_name, 'quantity' => $item->quantity,
                ])->all(),
                'reason' => $reason,
                'wasted' => $wasted,
                'idempotency_key' => $key,
                'request_hash' => $hash,
                'occurred_at' => now(),
            ]);

            $used = [];

            foreach ($locked->items as $item) {
                foreach ($item->consumptions as $line) {
                    $used[$line->ingredient_id] = ($used[$line->ingredient_id] ?? BigDecimal::of(0))->plus($line->quantity);
                }
            }

            if ($wasted && $used !== []) {
                $lines = [];

                foreach ($used as $ingredient => $quantity) {
                    $lines[] = ['ingredient_id' => $ingredient, 'quantity' => $quantity->negated()];
                }

                $this->ledger->post($branch, MovementType::Waste, $change, $user, $lines, $reason, allowNegative: true);
            }

            $locked->update(['status' => OrderStatus::Cancelled, 'cancelled_at' => now()]);
            Audit::record('order.cancelled', $locked, [], ['reason' => $reason, 'wasted' => $wasted, 'total' => $locked->total], $branch->id, $user);

            return $locked;
        }, attempts: 3);
    }
}
