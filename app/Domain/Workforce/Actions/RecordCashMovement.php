<?php

namespace App\Domain\Workforce\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Workforce\Models\CashMovement;
use App\Domain\Workforce\Models\CashSession;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordCashMovement
{
    /** Records once per key: a repeated request changes nothing. */
    public function __invoke(CashSession $session, User $user, string $type, string $amount, string $reason, string $key): void
    {
        $amount = (string) BigDecimal::of($amount)->toScale(2);
        $hash = hash('sha256', (string) json_encode([$type, $amount, $reason]));

        DB::transaction(function () use ($session, $user, $type, $amount, $reason, $key, $hash): void {
            // Everything that changes a drawer takes this lock first.
            $locked = CashSession::query()->lockForUpdate()->findOrFail($session->id);

            $existing = $locked->movements()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                abort_if($existing->request_hash !== $hash, 409, 'Idempotency-Key sudah dipakai untuk data lain.');

                return;
            }

            abort_unless($locked->isOpen(), 409, 'Sesi kas sudah ditutup.');

            $available = $locked->totals()['expected'];

            if ($type === CashMovement::PAY_OUT && $available->isLessThan($amount)) {
                throw ValidationException::withMessages([
                    'amount' => 'Melebihi uang di laci (Rp'.number_format($available->toFloat(), 0, ',', '.').').',
                ]);
            }

            $locked->movements()->create([
                'type' => $type,
                'amount' => $amount,
                'reason' => $reason,
                'user_id' => $user->id,
                'idempotency_key' => $key,
                'request_hash' => $hash,
                'occurred_at' => now(),
            ]);

            Audit::record('cash_session.'.$type, $locked, [], ['amount' => $amount, 'reason' => $reason], $locked->branch_id, $user);
        }, attempts: 3);
    }
}
