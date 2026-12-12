<?php

namespace App\Domain\Workforce\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Notifier;
use App\Domain\Workforce\Models\CashSession;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Records what was counted against what should be there. Final. */
class CloseCashSession
{
    public function __construct(private Notifier $notifier) {}

    public function __invoke(CashSession $session, User $user, string $countedCash, ?string $note): void
    {
        DB::transaction(function () use ($session, $user, $countedCash, $note): void {
            $locked = CashSession::query()->lockForUpdate()->findOrFail($session->id);
            abort_unless($locked->isOpen(), 409, 'Sesi kas sudah ditutup.');

            $expected = $locked->totals()['expected'];
            $counted = BigDecimal::of($countedCash)->toScale(2);
            $difference = $counted->minus($expected);

            if ($note === null && (! $difference->isZero() || $locked->user_id !== $user->id)) {
                throw ValidationException::withMessages([
                    'closing_note' => $difference->isZero()
                        ? 'Tulis alasan menutup sesi milik orang lain.'
                        : 'Tulis penjelasan untuk selisih kas.',
                ]);
            }

            $result = [
                'expected_cash' => (string) $expected,
                'counted_cash' => (string) $counted,
                'difference' => (string) $difference,
            ];

            $locked->update([
                ...$result,
                'closed_at' => now(),
                'closed_by' => $user->id,
                'closing_note' => $note,
                'open_register_id' => null,
                'open_user_id' => null,
            ]);

            Audit::record('cash_session.closed', $locked, [], $result, $locked->branch_id, $user);
            $this->notifier->cashDifference($locked);
        }, attempts: 3);
    }
}
