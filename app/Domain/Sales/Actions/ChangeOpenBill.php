<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Actions\StockLedger;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Sales\Enums\OrderStatus;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\OrderChange;
use App\Domain\Sales\Models\OrderItem;
use App\Domain\Sales\Pricing\CartLine;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adding to and taking off an unpaid order. Both are recorded once per
 * Idempotency-Key, and both lock the order, so neither can race a payment.
 */
class ChangeOpenBill
{
    public function __construct(
        private BuildCart $cart,
        private SaveLines $lines,
        private RepriceOrder $reprice,
        private StockShortages $shortages,
        private StockLedger $ledger,
    ) {}

    /** @param list<array<string, mixed>> $items as for a new order */
    public function add(Order $order, Branch $branch, User $user, array $items, string $key): Order
    {
        return $this->once($order, $key, [OrderChange::ADD, $items], function (Order $bill, string $hash) use ($branch, $user, $items, $key): void {
            $cart = ($this->cart)($branch, $user, ['type' => $bill->type->value, 'items' => $items]);

            // Served before it is paid, so stock is checked now.
            $short = ($this->shortages)($branch, $cart->consumption());

            if ($short !== []) {
                throw ValidationException::withMessages(['items' => $short]);
            }

            ($this->lines)($bill, $cart);

            if ($cart->needsPreparation) {
                $bill->fill(['status' => OrderStatus::Confirmed, 'preparing_at' => null, 'ready_at' => null, 'completed_at' => null])->save();
            }

            ($this->reprice)($bill);

            if (! $cart->totals['item_discount']->isZero()) {
                $this->checkLimit($branch, $user, $bill);
            }

            $added = array_map(fn (CartLine $line): array => [
                'name' => $line->variant->product->name,
                'variant' => $line->variant->name,
                'quantity' => $line->quantity,
            ], $cart->lines);

            $this->record($bill, $user, OrderChange::ADD, $added, $key, $hash);
            Audit::record('order.items_added', $bill, [], ['items' => $added, 'total' => $bill->total], $branch->id, $user);
        });
    }

    /** @param bool $wasted already made, so its ingredients are gone */
    public function remove(Order $order, Branch $branch, User $user, int $itemId, int $quantity, string $reason, bool $wasted, string $key): Order
    {
        return $this->once($order, $key, [OrderChange::REMOVE, $itemId, $quantity, $reason, $wasted], function (Order $bill, string $hash) use ($branch, $user, $itemId, $quantity, $reason, $wasted, $key): void {
            $item = $bill->items()->with('consumptions')->find($itemId);
            abort_if($item === null, 404);

            if ($quantity > $item->quantity) {
                throw ValidationException::withMessages(['quantity' => "Hanya ada {$item->quantity} di pesanan."]);
            }

            abort_if(
                $quantity === $item->quantity && $bill->items()->count() === 1,
                409,
                'Ini item terakhir. Batalkan pesanannya saja.',
            );

            $removed = [['name' => $item->product_name, 'variant' => $item->variant_name, 'quantity' => $quantity]];
            $change = $this->record($bill, $user, OrderChange::REMOVE, $removed, $key, $hash, $reason, $wasted);
            $gone = $this->shrink($item, $quantity);

            if ($wasted && $gone !== []) {
                $this->ledger->post($branch, MovementType::Waste, $change, $user, $gone, $reason, allowNegative: true);
            }

            $before = $bill->total;
            ($this->reprice)($bill);

            Audit::record('order.items_removed', $bill, ['total' => $before], [
                'items' => $removed, 'reason' => $reason, 'wasted' => $wasted, 'total' => $bill->total,
            ], $branch->id, $user);
        });
    }

    /**
     * @param  list<mixed>  $request
     * @param  Closure(Order, string): void  $change
     */
    private function once(Order $order, string $key, array $request, Closure $change): Order
    {
        $hash = hash('sha256', (string) json_encode($request));

        return DB::transaction(function () use ($order, $key, $hash, $change): Order {
            $bill = Order::query()->lockForUpdate()->findOrFail($order->id);
            $done = OrderChange::query()->where('order_id', $bill->id)->where('idempotency_key', $key)->first();

            if ($done !== null) {
                abort_if($done->request_hash !== $hash, 409, 'Idempotency-Key sudah dipakai untuk data lain.');

                return $bill;
            }

            abort_unless($bill->paid_at === null, 409, 'Pesanan sudah dibayar.');
            abort_unless($bill->cancelled_at === null, 409, 'Pesanan sudah dibatalkan.');
            $change($bill, $hash);

            return $bill;
        }, attempts: 3);
    }

    /**
     * Takes units off a line, and with them their share of the ingredients.
     *
     * @return list<array{ingredient_id: int, quantity: BigDecimal}> what the removed units would have used, negative
     */
    private function shrink(OrderItem $item, int $quantity): array
    {
        $left = $item->quantity - $quantity;
        $gone = [];

        foreach ($item->consumptions as $used) {
            $share = BigDecimal::of($used->quantity)->multipliedBy($quantity)->dividedBy($item->quantity, 3, RoundingMode::HalfUp);
            $gone[] = ['ingredient_id' => $used->ingredient_id, 'quantity' => $share->negated()];

            if ($left > 0) {
                $used->update(['quantity' => (string) BigDecimal::of($used->quantity)->minus($share)]);
            }
        }

        if ($left > 0) {
            $item->update(['quantity' => $left]);
        } else {
            $item->consumptions()->delete();
            $item->modifiers()->delete();
            $item->delete();
        }

        return $gone;
    }

    /** @param list<array<string, mixed>> $items */
    private function record(Order $bill, User $user, string $type, array $items, string $key, string $hash, ?string $reason = null, bool $wasted = false): OrderChange
    {
        return OrderChange::query()->create([
            'order_id' => $bill->id,
            'user_id' => $user->id,
            'type' => $type,
            'items' => $items,
            'reason' => $reason,
            'wasted' => $wasted,
            'idempotency_key' => $key,
            'request_hash' => $hash,
            'occurred_at' => now(),
        ]);
    }

    /** A discounted addition must not take the whole bill past the cashier limit. */
    private function checkLimit(Branch $branch, User $user, Order $bill): void
    {
        if ($user->can(Permission::SalesDiscount->value)) {
            return;
        }

        $allowed = BigDecimal::of($bill->gross_amount)->multipliedBy($branch->cashier_discount_limit)->dividedBy(100, 0, RoundingMode::HalfUp);

        if (BigDecimal::of($bill->item_discount)->plus($bill->order_discount)->isGreaterThan($allowed)) {
            throw ValidationException::withMessages(['discount' => 'Diskon melebihi batas kasir. Minta manajer.']);
        }
    }
}
