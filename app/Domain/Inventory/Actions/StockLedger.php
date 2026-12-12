<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\BranchInventory;
use App\Domain\Inventory\Models\Ingredient;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Notifications\Notifier;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The only writer of stock balances: every change leaves a ledger line. */
class StockLedger
{
    public function __construct(private Notifier $notifier) {}

    /**
     * @param  list<array{ingredient_id: int, quantity: BigDecimal, unit_cost?: BigDecimal|null, field?: string}>  $lines
     *                                                                                                                     quantity is signed, in base units; unit_cost revalues inbound stock
     * @param  Model  $reference  the document that caused the movement
     * @param  bool  $allowNegative  true when the movement records what physically happened
     *
     * @throws ValidationException when stock is insufficient
     */
    public function post(
        Branch $branch,
        MovementType $type,
        Model $reference,
        User $user,
        array $lines,
        ?string $reason = null,
        bool $allowNegative = false,
    ): void {
        // Always lock in the same order, so two postings cannot deadlock.
        usort($lines, fn (array $a, array $b): int => $a['ingredient_id'] <=> $b['ingredient_id']);

        DB::transaction(function () use ($branch, $type, $reference, $user, $lines, $reason, $allowNegative): void {
            $errors = [];
            $fallen = [];

            foreach ($lines as $line) {
                $stock = $this->lock($branch, $line['ingredient_id']);
                $before = BigDecimal::of($stock->quantity);
                $after = $before->plus($line['quantity']);
                $average = BigDecimal::of($stock->average_cost);
                $unitCost = $line['unit_cost'] ?? null;

                if ($line['quantity']->isNegative() && $after->isNegative() && ! $allowNegative && ! $branch->allow_negative_stock) {
                    $errors[$line['field'] ?? 'items'][] = $this->shortage($line['ingredient_id'], $before);

                    continue;
                }

                if ($unitCost !== null && $line['quantity']->isPositive()) {
                    // Moving weighted average. Nothing (or a shortfall) on hand has no value to blend.
                    $average = $before->isPositive()
                        ? $before->multipliedBy($average)->plus($line['quantity']->multipliedBy($unitCost))->dividedBy($after, 6, RoundingMode::HalfUp)
                        : $unitCost->toScale(6, RoundingMode::HalfUp);
                }

                if (! $this->isLow($before, $stock->minimum_quantity) && $this->isLow($after, $stock->minimum_quantity)) {
                    $fallen[] = $line['ingredient_id'];
                }

                $stock->quantity = (string) $after->toScale(3);
                $stock->average_cost = (string) $average->toScale(6, RoundingMode::HalfUp);
                $stock->save();

                StockMovement::query()->create([
                    'organization_id' => $branch->organization_id,
                    'branch_id' => $branch->id,
                    'ingredient_id' => $line['ingredient_id'],
                    'type' => $type,
                    'quantity' => (string) $line['quantity']->toScale(3),
                    'unit_cost' => (string) ($unitCost ?? $average)->toScale(6, RoundingMode::HalfUp),
                    'balance_after' => $stock->quantity,
                    'reference_type' => $reference->getMorphClass(),
                    'reference_id' => $reference->getKey(),
                    'user_id' => $user->id,
                    'reason' => $reason,
                    'occurred_at' => now(),
                ]);
            }

            // Thrown inside the transaction: no line of a failed document is kept.
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $this->notifier->lowStock($branch, $fallen);
        });
    }

    /** Same rule as the stock screen: below zero, or at or under a minimum that is set. */
    private function isLow(BigDecimal $quantity, ?string $minimum): bool
    {
        $minimum = BigDecimal::of($minimum ?? '0');

        return $quantity->isNegative() || ($minimum->isPositive() && $quantity->isLessThanOrEqualTo($minimum));
    }

    public function shortage(int $ingredientId, BigDecimal $available): string
    {
        $ingredient = Ingredient::withTrashed()->findOrFail($ingredientId);
        // Written the Indonesian way, without the trailing zeros: 3.000 or 2,5.
        $text = rtrim(rtrim(number_format($available->toFloat(), 3, ',', '.'), '0'), ',');

        return "Stok {$ingredient->name} tidak cukup. Tersedia {$text} {$ingredient->unit->value}.";
    }

    /** The balance row, created if needed and locked until the transaction ends. */
    public function lock(Branch $branch, int $ingredientId): BranchInventory
    {
        $key = ['branch_id' => $branch->id, 'ingredient_id' => $ingredientId];

        // Inserting over an existing row would take a shared lock on it, and two
        // postings upgrading that to the exclusive lock below deadlock.
        if (! BranchInventory::query()->where($key)->exists()) {
            BranchInventory::query()->insertOrIgnore([
                ...$key,
                'organization_id' => $branch->organization_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return BranchInventory::query()->where($key)->lockForUpdate()->firstOrFail();
    }
}
