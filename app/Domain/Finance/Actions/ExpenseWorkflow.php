<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Enums\ExpenseStatus;
use App\Domain\Finance\Models\Attachment;
use App\Domain\Finance\Models\Expense;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Notifier;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A spend is recorded, then approved by someone else. Only approved spending
 * reaches the reports. Every step locks the expense, so a repeated click or a
 * second device cannot decide it twice.
 */
class ExpenseWorkflow
{
    /** What a manager may approve alone; owners and admins have no limit. */
    public const MANAGER_LIMIT = '1000000';

    public const MAX_ATTACHMENTS = 5;

    public function __construct(private Notifier $notifier) {}

    /**
     * @param  array{expense_category_id: int, expense_date: string, amount: string, description: string, payee: string|null}  $data
     * @return array{Expense, bool} the expense, and whether this request made it
     */
    public function record(Branch $branch, User $user, array $data, string $key): array
    {
        $hash = hash('sha256', (string) json_encode($data));

        return DB::transaction(function () use ($branch, $user, $data, $key, $hash): array {
            // Serialises recording for the branch, so one key cannot be inserted twice.
            Branch::query()->lockForUpdate()->findOrFail($branch->id);

            $done = Expense::query()->where('branch_id', $branch->id)->where('idempotency_key', $key)->first();

            if ($done !== null) {
                abort_if($done->request_hash !== $hash, 409, 'Idempotency-Key sudah dipakai untuk data lain.');

                return [$done, false];
            }

            // An owner answers to no one, so their spending needs no second pair of eyes.
            $own = $user->isOwner();
            $expense = Expense::query()->create([
                ...$data,
                'organization_id' => $branch->organization_id,
                'branch_id' => $branch->id,
                'status' => $own ? ExpenseStatus::Approved : ExpenseStatus::Pending,
                'created_by' => $user->id,
                'decided_by' => $own ? $user->id : null,
                'decided_at' => $own ? now() : null,
                'idempotency_key' => $key,
                'request_hash' => $hash,
            ]);
            Audit::record('expense.created', $expense, [], ['amount' => $expense->amount, 'status' => $expense->status->value], $branch->id, $user);

            if (! $own) {
                $this->notifier->expensePending($expense);
            }

            return [$expense, true];
        }, attempts: 3);
    }

    /** @param  array{expense_category_id: int, expense_date: string, amount: string, description: string, payee: string|null}  $data */
    public function update(Expense $expense, User $user, array $data): Expense
    {
        return $this->whilePending($expense, 'Pengeluaran yang sudah diputuskan tidak bisa diubah.', function (Expense $locked) use ($user, $data): void {
            $before = $locked->only(array_keys($data));
            $locked->update($data);
            Audit::record('expense.updated', $locked, $before, $data, $locked->branch_id, $user);
        });
    }

    public function delete(Expense $expense, User $user): void
    {
        $this->whilePending($expense, 'Pengeluaran yang sudah diputuskan tidak bisa dihapus.', function (Expense $locked) use ($user): void {
            Audit::record('expense.deleted', $locked, ['amount' => $locked->amount, 'description' => $locked->description], [], $locked->branch_id, $user);

            foreach ($locked->attachments as $attachment) {
                Storage::disk('local')->delete($attachment->path);
            }

            $locked->attachments()->delete();
            $locked->delete();
        });
    }

    public function approve(Expense $expense, User $user): Expense
    {
        return $this->whilePending($expense, 'Pengeluaran ini sudah diputuskan.', function (Expense $locked) use ($user): void {
            abort_if($locked->created_by === $user->id && ! $user->isOwner(), 403, 'Anda tidak bisa menyetujui pengeluaran sendiri.');
            abort_if(
                ! $user->isOwner() && ! $user->hasRole(RoleName::Admin->value) && BigDecimal::of($locked->amount)->isGreaterThan(self::MANAGER_LIMIT),
                403,
                'Jumlah ini di atas batas persetujuan manajer. Minta admin atau pemilik menyetujuinya.',
            );

            $this->decide($locked, $user, ExpenseStatus::Approved, null);
        });
    }

    public function reject(Expense $expense, User $user, string $note): Expense
    {
        return $this->whilePending($expense, 'Pengeluaran ini sudah diputuskan.', function (Expense $locked) use ($user, $note): void {
            $this->decide($locked, $user, ExpenseStatus::Rejected, $note);
        });
    }

    public function attach(Expense $expense, User $user, UploadedFile $file): Attachment
    {
        $attachment = null;

        $this->whilePending($expense, 'Lampiran hanya bisa ditambah selama pengeluaran menunggu.', function (Expense $locked) use ($user, $file, &$attachment): void {
            abort_if($locked->attachments()->count() >= self::MAX_ATTACHMENTS, 422, 'Paling banyak '.self::MAX_ATTACHMENTS.' lampiran per pengeluaran.');

            $path = $file->store("expenses/{$locked->organization_id}", 'local');
            $attachment = $locked->attachments()->create([
                'organization_id' => $locked->organization_id,
                'path' => (string) $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime' => (string) $file->getMimeType(),
                'size' => (int) $file->getSize(),
                'uploaded_by' => $user->id,
            ]);
            Audit::record('expense.attachment_added', $locked, [], ['name' => $attachment->original_name], $locked->branch_id, $user);
        });

        return $attachment ?? throw new \LogicException('Attachment was not stored.');
    }

    public function detach(Expense $expense, Attachment $attachment, User $user): void
    {
        $this->whilePending($expense, 'Lampiran hanya bisa dihapus selama pengeluaran menunggu.', function (Expense $locked) use ($attachment, $user): void {
            Storage::disk('local')->delete($attachment->path);
            $attachment->delete();
            Audit::record('expense.attachment_removed', $locked, ['name' => $attachment->original_name], [], $locked->branch_id, $user);
        });
    }

    private function decide(Expense $expense, User $user, ExpenseStatus $status, ?string $note): void
    {
        $expense->update(['status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
        Audit::record('expense.'.$status->value, $expense, ['status' => 'pending'], ['status' => $status->value, 'note' => $note], $expense->branch_id, $user);
        $this->notifier->expenseDecided($expense);
    }

    /** @param  \Closure(Expense): void  $act */
    private function whilePending(Expense $expense, string $refusal, \Closure $act): Expense
    {
        return DB::transaction(function () use ($expense, $refusal, $act): Expense {
            $locked = Expense::query()->lockForUpdate()->findOrFail($expense->id);
            abort_unless($locked->status === ExpenseStatus::Pending, 409, $refusal);
            $act($locked);

            return $locked;
        }, attempts: 3);
    }
}
