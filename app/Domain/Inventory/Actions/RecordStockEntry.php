<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\StockEntry;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class RecordStockEntry
{
    public function __construct(private StockLedger $ledger) {}

    /**
     * Records the entry once per key: a repeated request returns the first result.
     *
     * @param  list<array{ingredient_id: int, quantity: BigDecimal, total_cost: string|null}>  $lines
     *                                                                                                 quantity is positive, in base units
     */
    public function __invoke(Branch $branch, User $user, MovementType $type, array $lines, ?string $note, string $key): StockEntry
    {
        $hash = hash('sha256', (string) json_encode([
            $type->value,
            $note,
            array_map(fn (array $l): array => [$l['ingredient_id'], (string) $l['quantity'], $l['total_cost']], $lines),
        ]));

        try {
            return $this->existing($branch, $key, $hash)
                ?? $this->record($branch, $user, $type, $lines, $note, $key, $hash);
        } catch (UniqueConstraintViolationException $exception) {
            // The same request arrived twice at once and the other one won.
            return $this->existing($branch, $key, $hash) ?? throw $exception;
        }
    }

    private function existing(Branch $branch, string $key, string $hash): ?StockEntry
    {
        $entry = StockEntry::query()->where('branch_id', $branch->id)->where('idempotency_key', $key)->first();

        abort_if($entry !== null && $entry->request_hash !== $hash, 409, 'Idempotency-Key sudah dipakai untuk data lain.');

        return $entry;
    }

    /**
     * @param  list<array{ingredient_id: int, quantity: BigDecimal, total_cost: string|null}>  $lines
     */
    private function record(Branch $branch, User $user, MovementType $type, array $lines, ?string $note, string $key, string $hash): StockEntry
    {
        return DB::transaction(function () use ($branch, $user, $type, $lines, $note, $key, $hash): StockEntry {
            $entry = StockEntry::query()->create([
                'organization_id' => $branch->organization_id,
                'branch_id' => $branch->id,
                'user_id' => $user->id,
                'type' => $type,
                'note' => $note,
                'idempotency_key' => $key,
                'request_hash' => $hash,
            ]);

            $this->ledger->post($branch, $type, $entry, $user, array_map(
                fn (array $line, int $index): array => [
                    'ingredient_id' => $line['ingredient_id'],
                    'quantity' => $type->isInbound() ? $line['quantity'] : $line['quantity']->negated(),
                    // A price paid revalues the stock; without one the average stays.
                    'unit_cost' => $type->isInbound() && $line['total_cost'] !== null
                        ? BigDecimal::of($line['total_cost'])->dividedBy($line['quantity'], 6, RoundingMode::HalfUp)
                        : null,
                    'field' => "items.{$index}.quantity",
                ],
                $lines,
                array_keys($lines),
            ), $note);

            Audit::record('stock_entry.created', $entry, [], ['type' => $type->value, 'lines' => count($lines)], $branch->id, $user);

            return $entry;
        }, attempts: 3);
    }
}
