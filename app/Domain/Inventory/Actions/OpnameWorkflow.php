<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Enums\OpnameStatus;
use App\Domain\Inventory\Models\BranchInventory;
use App\Domain\Inventory\Models\Ingredient;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Notifications\Notifier;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** counting → submitted → approved, or cancelled before approval. */
class OpnameWorkflow
{
    public function __construct(private StockLedger $ledger, private Notifier $notifier) {}

    /** Takes the system quantity of every active ingredient as it is now. */
    public function start(Branch $branch, User $user, ?string $note): StockOpname
    {
        return DB::transaction(function () use ($branch, $user, $note): StockOpname {
            // One open count per branch; the branch row serializes two starts.
            Branch::query()->lockForUpdate()->findOrFail($branch->id);
            abort_if($this->hasOpen($branch->id), 409, 'Masih ada opname yang belum selesai di cabang ini.');

            $ingredients = Ingredient::query()->where('organization_id', $branch->organization_id)->where('is_active', true)->pluck('id');
            abort_if($ingredients->isEmpty(), 409, 'Belum ada bahan aktif untuk dihitung.');

            $balances = BranchInventory::query()->where('branch_id', $branch->id)->pluck('quantity', 'ingredient_id');

            $opname = StockOpname::query()->create([
                'organization_id' => $branch->organization_id,
                'branch_id' => $branch->id,
                'status' => OpnameStatus::Counting,
                'note' => $note,
                'started_by' => $user->id,
            ]);

            $opname->items()->createMany($ingredients->map(fn (int $id): array => [
                'ingredient_id' => $id,
                'system_quantity' => $balances->get($id, '0'),
            ])->all());

            Audit::record('stock_opname.started', $opname, [], [], $branch->id, $user);

            return $opname;
        });
    }

    /**
     * @param  array<int, BigDecimal|null>  $counts  by ingredient id, in base units; null clears a count
     */
    public function count(StockOpname $opname, array $counts): void
    {
        $this->transition($opname, [OpnameStatus::Counting], function (StockOpname $locked) use ($counts): void {
            foreach ($counts as $ingredientId => $quantity) {
                $locked->items()->where('ingredient_id', $ingredientId)->update([
                    'counted_quantity' => $quantity === null ? null : (string) $quantity->toScale(3),
                ]);
            }
        });
    }

    public function submit(StockOpname $opname, User $user): void
    {
        $this->transition($opname, [OpnameStatus::Counting], function (StockOpname $locked) use ($user): void {
            abort_unless($locked->items()->whereNotNull('counted_quantity')->exists(), 409, 'Belum ada bahan yang dihitung.');

            $locked->update(['status' => OpnameStatus::Submitted, 'submitted_by' => $user->id, 'submitted_at' => now()]);
            Audit::record('stock_opname.submitted', $locked, [], [], $locked->branch_id, $user);
            $this->notifier->opnameSubmitted($locked, $user);
        });
    }

    /**
     * Posts counted minus system, so movements made while counting are kept.
     * Uncounted ingredients are left alone.
     */
    public function approve(Branch $branch, StockOpname $opname, User $user): void
    {
        abort_if($opname->submitted_by === $user->id && ! $user->isOwner(), 403, 'Opname yang Anda ajukan harus disetujui orang lain.');

        $this->transition($opname, [OpnameStatus::Submitted], function (StockOpname $locked) use ($branch, $user): void {
            $lines = [];

            foreach ($locked->items()->whereNotNull('counted_quantity')->get() as $item) {
                $difference = BigDecimal::of((string) $item->counted_quantity)->minus($item->system_quantity);

                if (! $difference->isZero()) {
                    $lines[] = ['ingredient_id' => $item->ingredient_id, 'quantity' => $difference];
                }
            }

            // A count states what is on the shelf, so it is never refused for going negative.
            $this->ledger->post($branch, MovementType::Opname, $locked, $user, $lines, $locked->note, allowNegative: true);

            $locked->update(['status' => OpnameStatus::Approved, 'approved_by' => $user->id, 'approved_at' => now()]);
            Audit::record('stock_opname.approved', $locked, [], ['differences' => count($lines)], $branch->id, $user);
            $this->notifier->opnameApproved($locked, $user);
        });
    }

    public function cancel(StockOpname $opname, User $user): void
    {
        $this->transition($opname, OpnameStatus::open(), function (StockOpname $locked) use ($user): void {
            $locked->update(['status' => OpnameStatus::Cancelled]);
            Audit::record('stock_opname.cancelled', $locked, [], [], $locked->branch_id, $user);
        });
    }

    private function hasOpen(int $branchId): bool
    {
        return StockOpname::query()->where('branch_id', $branchId)->whereIn('status', OpnameStatus::open())->exists();
    }

    /**
     * @param  list<OpnameStatus>  $from
     * @param  callable(StockOpname): void  $change
     */
    private function transition(StockOpname $opname, array $from, callable $change): void
    {
        DB::transaction(function () use ($opname, $from, $change): void {
            $locked = StockOpname::query()->lockForUpdate()->findOrFail($opname->id);
            abort_unless(in_array($locked->status, $from, true), 409, 'Status opname sudah berubah. Muat ulang halaman.');

            $change($locked);
        }, attempts: 3);
    }
}
