<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Sales\Enums\OrderStatus;
use App\Domain\Sales\Models\Order;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Moves an order along the kitchen steps. The caller says what it saw, so a
 * screen that is out of date cannot undo what a colleague just did; asking for
 * the state the order is already in changes nothing.
 */
class MoveKitchenOrder
{
    public function __invoke(Order $order, Branch $branch, User $user, OrderStatus $from, OrderStatus $to): Order
    {
        return DB::transaction(function () use ($order, $branch, $user, $from, $to): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status === $to) {
                return $locked;
            }

            abort_if($locked->cancelled_at !== null, 409, 'Pesanan ini sudah dibatalkan.');
            abort_if($locked->status !== $from, 409, 'Status pesanan sudah berubah. Layar diperbarui.');
            abort_unless($from->canMoveTo($to), 422, 'Langkah ini tidak diizinkan.');

            $now = now();
            $locked->fill([
                'status' => $to,
                // Going back wipes the later marks, so timers stay truthful.
                'preparing_at' => match ($to) {
                    OrderStatus::Confirmed => null,
                    OrderStatus::Preparing => $locked->preparing_at ?? $now,
                    default => $locked->preparing_at,
                },
                'ready_at' => match ($to) {
                    OrderStatus::Ready => $now,
                    OrderStatus::Confirmed, OrderStatus::Preparing => null,
                    default => $locked->ready_at,
                },
                'completed_at' => $to === OrderStatus::Completed ? $now : null,
            ])->save();

            Audit::record('order.kitchen_status', $locked, ['status' => $from->value], ['status' => $to->value], $branch->id, $user);

            return $locked;
        }, attempts: 3);
    }
}
