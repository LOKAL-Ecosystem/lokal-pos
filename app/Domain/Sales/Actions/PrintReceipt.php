<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Sales\Models\Order;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Counts and logs every printed receipt, so a second copy is marked as one.
 * The bill of an unpaid order is not a receipt and is not counted.
 */
class PrintReceipt
{
    /** @return bool whether this is a copy of a receipt already printed */
    public function __invoke(Order $order, User $user): bool
    {
        return DB::transaction(function () use ($order, $user): bool {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->paid_at === null) {
                return false;
            }

            $copy = $locked->receipt_prints > 0;
            $locked->increment('receipt_prints');
            Audit::record($copy ? 'receipt.reprinted' : 'receipt.printed', $locked, [], ['receipt_number' => $locked->receipt_number], $locked->branch_id, $user);

            return $copy;
        });
    }
}
