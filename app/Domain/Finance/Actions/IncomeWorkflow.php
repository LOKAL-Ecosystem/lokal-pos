<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\IncomeRecord;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Other income has no approval step, so every change is logged with what it
 * replaced: the activity log is what makes an edit or a deletion traceable.
 */
class IncomeWorkflow
{
    /**
     * @param  array{income_date: string, amount: string, description: string, payer: string|null}  $data
     * @return array{IncomeRecord, bool} the record, and whether this request made it
     */
    public function record(Branch $branch, User $user, array $data, string $key): array
    {
        $hash = hash('sha256', (string) json_encode($data));

        return DB::transaction(function () use ($branch, $user, $data, $key, $hash): array {
            // Serialises recording for the branch, so one key cannot be inserted twice.
            Branch::query()->lockForUpdate()->findOrFail($branch->id);

            $done = IncomeRecord::query()->where('branch_id', $branch->id)->where('idempotency_key', $key)->first();

            if ($done !== null) {
                abort_if($done->request_hash !== $hash, 409, 'Idempotency-Key sudah dipakai untuk data lain.');

                return [$done, false];
            }

            $income = IncomeRecord::query()->create([
                ...$data,
                'organization_id' => $branch->organization_id,
                'branch_id' => $branch->id,
                'created_by' => $user->id,
                'idempotency_key' => $key,
                'request_hash' => $hash,
            ]);
            Audit::record('income.created', $income, [], $data, $branch->id, $user);

            return [$income, true];
        }, attempts: 3);
    }

    /** @param  array{income_date: string, amount: string, description: string, payer: string|null}  $data */
    public function update(IncomeRecord $income, User $user, array $data): IncomeRecord
    {
        return DB::transaction(function () use ($income, $user, $data): IncomeRecord {
            $locked = IncomeRecord::query()->lockForUpdate()->findOrFail($income->id);
            $before = [
                'income_date' => $locked->income_date->toDateString(),
                'amount' => $locked->amount,
                'description' => $locked->description,
                'payer' => $locked->payer,
            ];
            $locked->update($data);
            Audit::record('income.updated', $locked, $before, $data, $locked->branch_id, $user);

            return $locked;
        }, attempts: 3);
    }

    public function delete(IncomeRecord $income, User $user): void
    {
        DB::transaction(function () use ($income, $user): void {
            $locked = IncomeRecord::query()->lockForUpdate()->find($income->id);

            if ($locked === null) {
                return;
            }

            Audit::record('income.deleted', $locked, ['amount' => $locked->amount, 'description' => $locked->description, 'income_date' => $locked->income_date->toDateString()], [], $locked->branch_id, $user);
            $locked->delete();
        });
    }
}
