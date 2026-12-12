<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Enums\TransferStatus;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Notifications\Notifier;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock between branches: asked for by the one that needs it, approved and sent
 * by the one that has it. It leaves the sender when shipped and joins the
 * receiver when received; in between it belongs to neither. Every step locks the
 * transfer first and checks its status, so repeating a step changes nothing.
 */
class TransferWorkflow
{
    public function __construct(private StockLedger $ledger, private Notifier $notifier) {}

    /** @param list<array{ingredient_id: int, quantity: BigDecimal}> $lines */
    public function request(Branch $to, Branch $from, User $user, ?string $note, array $lines): StockTransfer
    {
        return DB::transaction(function () use ($to, $from, $user, $note, $lines): StockTransfer {
            $transfer = StockTransfer::query()->create([
                'organization_id' => $to->organization_id,
                'from_branch_id' => $from->id,
                'to_branch_id' => $to->id,
                'status' => TransferStatus::Pending,
                'note' => $note,
                'requested_by' => $user->id,
            ]);

            foreach ($lines as $line) {
                $transfer->items()->create([
                    'ingredient_id' => $line['ingredient_id'],
                    'quantity_requested' => (string) $line['quantity']->toScale(3),
                ]);
            }

            Audit::record('stock_transfer.requested', $transfer, [], ['from' => $from->name, 'to' => $to->name, 'note' => $note], $to->id, $user);
            $this->notifier->transferPending($transfer);

            return $transfer;
        });
    }

    public function approve(StockTransfer $transfer, User $user): StockTransfer
    {
        abort_if($transfer->requested_by === $user->id && ! $user->isOwner(), 403, 'Permintaan sendiri harus disetujui orang lain.');

        return $this->step($transfer, TransferStatus::Pending, 'Permintaan ini sudah diputuskan.', function (StockTransfer $locked) use ($user): void {
            $locked->update(['status' => TransferStatus::Approved, 'decided_by' => $user->id, 'decided_at' => now()]);
            Audit::record('stock_transfer.approved', $locked, [], [], $locked->from_branch_id, $user);
            $this->notifier->transferDecided($locked, $user);
        });
    }

    public function reject(StockTransfer $transfer, User $user, string $note): StockTransfer
    {
        return $this->step($transfer, TransferStatus::Pending, 'Permintaan ini sudah diputuskan.', function (StockTransfer $locked) use ($user, $note): void {
            $locked->update(['status' => TransferStatus::Rejected, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
            Audit::record('stock_transfer.rejected', $locked, [], ['note' => $note], $locked->from_branch_id, $user);
            $this->notifier->transferDecided($locked, $user);
        });
    }

    /**
     * @param  array<int, BigDecimal>|null  $quantities  shipped per ingredient; omitted means as requested
     */
    public function ship(StockTransfer $transfer, Branch $from, User $user, ?array $quantities): StockTransfer
    {
        return $this->step($transfer, TransferStatus::Approved, 'Transfer ini belum disetujui atau sudah dikirim.', function (StockTransfer $locked) use ($from, $user, $quantities): void {
            $lines = [];

            foreach ($locked->items as $item) {
                $asked = BigDecimal::of($item->quantity_requested);
                $send = $quantities === null ? $asked : ($quantities[$item->ingredient_id] ?? BigDecimal::of(0));

                if ($send->isGreaterThan($asked)) {
                    throw ValidationException::withMessages(['items' => "{$item->ingredient->name}: tidak boleh lebih dari yang diminta."]);
                }

                $item->quantity_shipped = (string) $send->toScale(3);

                if ($send->isPositive()) {
                    $lines[] = ['ingredient_id' => $item->ingredient_id, 'quantity' => $send->negated(), 'field' => 'items'];
                }
            }

            if ($lines === []) {
                throw ValidationException::withMessages(['items' => 'Isi jumlah yang dikirim.']);
            }

            $this->ledger->post($from, MovementType::TransferOut, $locked, $user, $lines, $locked->note);

            // Priced at the sender's average at that moment; the receiver takes it over at this value.
            $costs = StockMovement::query()
                ->where('reference_type', $locked->getMorphClass())
                ->where('reference_id', $locked->id)
                ->where('type', MovementType::TransferOut)
                ->pluck('unit_cost', 'ingredient_id');

            foreach ($locked->items as $item) {
                $item->unit_cost = $costs->get($item->ingredient_id);
                $item->save();
            }

            $locked->update(['status' => TransferStatus::Shipped, 'shipped_by' => $user->id, 'shipped_at' => now()]);
            Audit::record('stock_transfer.shipped', $locked, [], ['lines' => count($lines)], $from->id, $user);
            $this->notifier->transferShipped($locked, $user);
        });
    }

    /** @param array<int, BigDecimal> $quantities received per ingredient */
    public function receive(StockTransfer $transfer, Branch $to, User $user, array $quantities, ?string $note): StockTransfer
    {
        return $this->step($transfer, TransferStatus::Shipped, 'Transfer ini belum dikirim atau sudah diterima.', function (StockTransfer $locked) use ($to, $user, $quantities, $note): void {
            $lines = [];
            $short = false;

            foreach ($locked->items as $item) {
                $sent = BigDecimal::of($item->quantity_shipped ?? '0');

                if ($sent->isZero()) {
                    $item->update(['quantity_received' => '0.000']);

                    continue;
                }

                $got = $quantities[$item->ingredient_id] ?? null;

                if ($got === null) {
                    throw ValidationException::withMessages(['items' => "{$item->ingredient->name}: isi jumlah yang diterima."]);
                }

                if ($got->isGreaterThan($sent)) {
                    throw ValidationException::withMessages(['items' => "{$item->ingredient->name}: tidak boleh lebih dari yang dikirim."]);
                }

                $short = $short || $got->isLessThan($sent);
                $item->quantity_received = (string) $got->toScale(3);
                $item->save();

                if ($got->isPositive()) {
                    $lines[] = ['ingredient_id' => $item->ingredient_id, 'quantity' => $got, 'unit_cost' => BigDecimal::of($item->unit_cost ?? '0')];
                }
            }

            if ($short && blank($note)) {
                throw ValidationException::withMessages(['note' => 'Jelaskan kenapa jumlah yang diterima kurang.']);
            }

            if ($lines !== []) {
                $this->ledger->post($to, MovementType::TransferIn, $locked, $user, $lines, $locked->note);
            }

            $locked->update(['status' => TransferStatus::Received, 'received_by' => $user->id, 'received_at' => now(), 'receive_note' => $note]);
            Audit::record('stock_transfer.received', $locked, [], ['short' => $short, 'note' => $note], $to->id, $user);
        });
    }

    /** @param Closure(StockTransfer): void $act */
    private function step(StockTransfer $transfer, TransferStatus $expected, string $refusal, Closure $act): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $expected, $refusal, $act): StockTransfer {
            // Locked and re-read, so two people pressing the same button act once.
            $locked = StockTransfer::query()->lockForUpdate()->findOrFail($transfer->id);
            abort_if($locked->status !== $expected, 409, $refusal);
            $locked->load('items.ingredient');
            $act($locked);

            return $locked;
        }, attempts: 3);
    }
}
