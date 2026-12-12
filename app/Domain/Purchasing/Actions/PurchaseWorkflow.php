<?php

namespace App\Domain\Purchasing\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Actions\StockLedger;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Purchasing\Enums\PurchaseStatus;
use App\Domain\Purchasing\Models\GoodsReceipt;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseOrderItem;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Actions\DocumentNumber;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Buying from a supplier: an order is drafted, sent, received in one or more
 * deliveries and paid in one or more instalments. Stock changes only through
 * goods receipts. Every step locks the order first, so a repeated click or a
 * second device cannot do it twice.
 */
class PurchaseWorkflow
{
    public function __construct(private StockLedger $ledger, private DocumentNumber $numbers) {}

    /** @param list<array{ingredient_id: int, quantity: BigDecimal, unit_cost: BigDecimal}> $lines */
    public function create(Branch $branch, User $user, int $supplierId, ?string $note, ?string $expected, array $lines): PurchaseOrder
    {
        return DB::transaction(function () use ($branch, $user, $supplierId, $note, $expected, $lines): PurchaseOrder {
            $order = PurchaseOrder::query()->create([
                'organization_id' => $branch->organization_id,
                'branch_id' => $branch->id,
                'supplier_id' => $supplierId,
                'number' => 'PO-'.$this->numbers->next($branch, DocumentNumber::PURCHASE, $this->today($branch)),
                'status' => PurchaseStatus::Draft,
                'note' => $note,
                'expected_date' => $expected,
                'created_by' => $user->id,
            ]);
            $this->writeLines($order, $lines);
            Audit::record('purchase_order.created', $order, [], ['number' => $order->number, 'total' => $order->total], $branch->id, $user);

            return $order;
        });
    }

    /** @param list<array{ingredient_id: int, quantity: BigDecimal, unit_cost: BigDecimal}> $lines */
    public function update(PurchaseOrder $order, User $user, int $supplierId, ?string $note, ?string $expected, array $lines): PurchaseOrder
    {
        return $this->step($order, 'Hanya draf yang bisa diubah.', fn (PurchaseOrder $o): bool => $o->status === PurchaseStatus::Draft, function (PurchaseOrder $locked) use ($user, $supplierId, $note, $expected, $lines): void {
            $locked->items()->delete();
            $locked->update(['supplier_id' => $supplierId, 'note' => $note, 'expected_date' => $expected]);
            $this->writeLines($locked, $lines);
            Audit::record('purchase_order.updated', $locked, [], ['total' => $locked->total], $locked->branch_id, $user);
        });
    }

    public function submit(PurchaseOrder $order, User $user): PurchaseOrder
    {
        return $this->step($order, 'Hanya draf yang bisa dikirim ke pemasok.', fn (PurchaseOrder $o): bool => $o->status === PurchaseStatus::Draft, function (PurchaseOrder $locked) use ($user): void {
            $locked->update(['status' => PurchaseStatus::Ordered, 'ordered_at' => now()]);
            Audit::record('purchase_order.ordered', $locked, [], ['total' => $locked->total], $locked->branch_id, $user);
        });
    }

    public function cancel(PurchaseOrder $order, User $user, string $reason): PurchaseOrder
    {
        return $this->step($order, 'Pesanan ini tidak bisa dibatalkan lagi.', fn (PurchaseOrder $o): bool => in_array($o->status, [PurchaseStatus::Draft, PurchaseStatus::Ordered], true), function (PurchaseOrder $locked) use ($user, $reason): void {
            // Money paid or goods in hand mean it is no longer a plain order.
            abort_if($locked->payments()->exists() || $locked->receipts()->exists(), 409, 'Sudah ada pembayaran atau barang diterima, jadi tidak bisa dibatalkan.');
            $locked->update(['status' => PurchaseStatus::Cancelled, 'cancelled_at' => now()]);
            Audit::record('purchase_order.cancelled', $locked, [], ['reason' => $reason], $locked->branch_id, $user);
        });
    }

    /**
     * @param  array<int, BigDecimal>  $quantities  received per ingredient, in base units
     * @return array{GoodsReceipt, bool} the receipt, and whether this request made it
     */
    public function receive(PurchaseOrder $order, Branch $branch, User $user, array $quantities, ?string $note, string $key): array
    {
        $hash = hash('sha256', (string) json_encode([array_map(fn (BigDecimal $q): string => (string) $q->toScale(3), $quantities), $note]));

        return DB::transaction(function () use ($order, $branch, $user, $quantities, $note, $key, $hash): array {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            $done = GoodsReceipt::query()->where('purchase_order_id', $locked->id)->where('idempotency_key', $key)->first();

            if ($done !== null) {
                abort_if($done->request_hash !== $hash, 409, 'Idempotency-Key sudah dipakai untuk data lain.');

                return [$done, false];
            }

            abort_unless($locked->status->isOpen(), 409, 'Pesanan ini belum dikirim ke pemasok atau sudah selesai.');
            $locked->load('items.ingredient');

            $lines = [];
            $received = [];

            foreach ($locked->items as $item) {
                $got = $quantities[$item->ingredient_id] ?? BigDecimal::of(0);

                if ($got->isGreaterThan($item->remaining())) {
                    throw ValidationException::withMessages(['items' => "{$item->ingredient->name}: tinggal {$item->remaining()->toScale(3)} yang belum diterima."]);
                }

                if ($got->isPositive()) {
                    $lines[] = ['ingredient_id' => $item->ingredient_id, 'quantity' => $got, 'unit_cost' => BigDecimal::of($item->unit_cost)];
                    $received[$item->id] = $got;
                }
            }

            if ($lines === []) {
                throw ValidationException::withMessages(['items' => 'Isi jumlah barang yang diterima.']);
            }

            $receipt = GoodsReceipt::query()->create([
                'organization_id' => $locked->organization_id,
                'branch_id' => $locked->branch_id,
                'purchase_order_id' => $locked->id,
                'number' => 'GR-'.$this->numbers->next($branch, DocumentNumber::GOODS_RECEIPT, $this->today($branch)),
                'received_by' => $user->id,
                'note' => $note,
                'idempotency_key' => $key,
                'request_hash' => $hash,
                'received_at' => now(),
            ]);

            foreach ($lines as $line) {
                $receipt->items()->create([
                    'ingredient_id' => $line['ingredient_id'],
                    'quantity' => (string) $line['quantity']->toScale(3),
                    'unit_cost' => (string) $line['unit_cost']->toScale(6),
                ]);
            }

            // The price agreed with the supplier revalues what is on the shelf.
            $this->ledger->post($branch, MovementType::Purchase, $receipt, $user, $lines, $locked->number);

            foreach ($locked->items as $item) {
                if (isset($received[$item->id])) {
                    $item->update(['quantity_received' => (string) BigDecimal::of($item->quantity_received)->plus($received[$item->id])->toScale(3)]);
                }
            }

            $complete = $locked->items->every(fn (PurchaseOrderItem $item): bool => $item->remaining()->isZero() || $item->remaining()->isNegative());
            $locked->update(['status' => $complete ? PurchaseStatus::Received : PurchaseStatus::PartiallyReceived]);
            Audit::record('purchase_order.received', $locked, [], ['receipt' => $receipt->number, 'complete' => $complete], $branch->id, $user);

            return [$receipt, true];
        }, attempts: 3);
    }

    /** @return array{SupplierPayment, bool} the payment, and whether this request made it */
    public function pay(PurchaseOrder $order, User $user, BigDecimal $amount, string $method, ?string $reference, ?string $note, string $key): array
    {
        $hash = hash('sha256', (string) json_encode([(string) $amount->toScale(2), $method, $reference, $note]));

        return DB::transaction(function () use ($order, $user, $amount, $method, $reference, $note, $key, $hash): array {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            $done = SupplierPayment::query()->where('purchase_order_id', $locked->id)->where('idempotency_key', $key)->first();

            if ($done !== null) {
                abort_if($done->request_hash !== $hash, 409, 'Idempotency-Key sudah dipakai untuk data lain.');

                return [$done, false];
            }

            abort_if(in_array($locked->status, [PurchaseStatus::Draft, PurchaseStatus::Cancelled], true), 409, 'Pesanan ini belum dikirim atau sudah dibatalkan.');
            $due = BigDecimal::of($locked->total)->minus($locked->paid_amount);

            if ($amount->isGreaterThan($due)) {
                throw ValidationException::withMessages(['amount' => 'Melebihi sisa tagihan Rp'.number_format($due->toFloat(), 0, ',', '.').'.']);
            }

            $payment = SupplierPayment::query()->create([
                'purchase_order_id' => $locked->id,
                'user_id' => $user->id,
                'amount' => (string) $amount->toScale(2),
                'method' => $method,
                'reference' => $reference,
                'note' => $note,
                'idempotency_key' => $key,
                'request_hash' => $hash,
                'paid_at' => now(),
            ]);

            $paid = BigDecimal::of($locked->paid_amount)->plus($amount);
            $locked->update([
                'paid_amount' => (string) $paid->toScale(2),
                'payment_status' => $paid->isEqualTo($locked->total) ? 'paid' : 'partial',
            ]);
            Audit::record('purchase_order.paid', $locked, [], ['amount' => $payment->amount, 'method' => $method], $locked->branch_id, $user);

            return [$payment, true];
        }, attempts: 3);
    }

    /**
     * @param  Closure(PurchaseOrder): bool  $allowed
     * @param  Closure(PurchaseOrder): void  $act
     */
    private function step(PurchaseOrder $order, string $refusal, Closure $allowed, Closure $act): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $refusal, $allowed, $act): PurchaseOrder {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($allowed($locked), 409, $refusal);
            $act($locked);

            return $locked;
        }, attempts: 3);
    }

    /** @param list<array{ingredient_id: int, quantity: BigDecimal, unit_cost: BigDecimal}> $lines */
    private function writeLines(PurchaseOrder $order, array $lines): void
    {
        $total = BigDecimal::of(0);

        foreach ($lines as $line) {
            $item = $order->items()->create([
                'ingredient_id' => $line['ingredient_id'],
                'quantity_ordered' => (string) $line['quantity']->toScale(3),
                'unit_cost' => (string) $line['unit_cost']->toScale(6, RoundingMode::HalfUp),
            ]);
            $total = $total->plus($item->lineTotal());
        }

        $order->update(['total' => (string) $total->toScale(2)]);
    }

    private function today(Branch $branch): CarbonImmutable
    {
        return now()->toImmutable()->setTimezone($branch->timezone ?? $branch->organization->timezone)->startOfDay();
    }
}
