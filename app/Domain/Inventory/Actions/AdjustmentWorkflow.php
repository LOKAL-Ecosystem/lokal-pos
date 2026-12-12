<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Enums\AdjustmentStatus;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockAdjustmentItem;
use App\Domain\Notifications\Notifier;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** Requested by one person, applied to stock when another approves. */
class AdjustmentWorkflow
{
    public function __construct(private StockLedger $ledger, private Notifier $notifier) {}

    /**
     * @param  list<array{ingredient_id: int, quantity: BigDecimal}>  $lines  signed, in base units
     */
    public function request(Branch $branch, User $user, string $reason, array $lines): StockAdjustment
    {
        return DB::transaction(function () use ($branch, $user, $reason, $lines): StockAdjustment {
            $adjustment = StockAdjustment::query()->create([
                'organization_id' => $branch->organization_id,
                'branch_id' => $branch->id,
                'status' => AdjustmentStatus::Pending,
                'reason' => $reason,
                'requested_by' => $user->id,
            ]);

            foreach ($lines as $line) {
                $adjustment->items()->create([
                    'ingredient_id' => $line['ingredient_id'],
                    'quantity' => (string) $line['quantity']->toScale(3),
                ]);
            }

            Audit::record('stock_adjustment.requested', $adjustment, [], ['reason' => $reason], $branch->id, $user);
            $this->notifier->adjustmentPending($adjustment);

            return $adjustment;
        });
    }

    public function approve(Branch $branch, StockAdjustment $adjustment, User $user): void
    {
        abort_if($adjustment->requested_by === $user->id && ! $user->isOwner(), 403, 'Pengajuan sendiri harus disetujui orang lain.');

        $this->decide($adjustment, $user, AdjustmentStatus::Approved, null, function (StockAdjustment $locked) use ($branch, $user): void {
            $this->ledger->post($branch, MovementType::Adjustment, $locked, $user, array_values($locked->items->map(
                fn (StockAdjustmentItem $item): array => [
                    'ingredient_id' => $item->ingredient_id,
                    'quantity' => BigDecimal::of($item->quantity),
                ],
            )->all()), $locked->reason);
        });
    }

    public function reject(StockAdjustment $adjustment, User $user, string $note): void
    {
        $this->decide($adjustment, $user, AdjustmentStatus::Rejected, $note);
    }

    /**
     * @param  (callable(StockAdjustment): void)|null  $apply
     */
    private function decide(StockAdjustment $adjustment, User $user, AdjustmentStatus $status, ?string $note, ?callable $apply = null): void
    {
        DB::transaction(function () use ($adjustment, $user, $status, $note, $apply): void {
            // Locked and re-read, so two approvals cannot both apply.
            $locked = StockAdjustment::query()->lockForUpdate()->findOrFail($adjustment->id);
            abort_if($locked->status !== AdjustmentStatus::Pending, 409, 'Pengajuan ini sudah diputuskan.');

            if ($apply !== null) {
                $apply($locked);
            }

            $locked->update([
                'status' => $status,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);

            Audit::record("stock_adjustment.{$status->value}", $locked, [], array_filter(['note' => $note]), $locked->branch_id, $user);
            $this->notifier->adjustmentDecided($locked);
        }, attempts: 3);
    }
}
