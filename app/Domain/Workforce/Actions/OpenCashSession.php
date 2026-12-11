<?php

namespace App\Domain\Workforce\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Workforce\Models\CashRegister;
use App\Domain\Workforce\Models\CashSession;
use App\Support\Audit\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class OpenCashSession
{
    public function __invoke(Branch $branch, CashRegister $register, User $user, string $openingFloat): CashSession
    {
        abort_unless($branch->is_active, 409, 'Cabang ini tidak aktif.');

        try {
            return DB::transaction(function () use ($branch, $register, $user, $openingFloat): CashSession {
                // The register row serializes opening against deactivation.
                $locked = CashRegister::query()->lockForUpdate()->findOrFail($register->id);
                abort_unless($locked->is_active, 409, 'Mesin kasir ini tidak aktif.');
                $this->ensureFree($register, $user);

                $session = CashSession::query()->create([
                    'organization_id' => $branch->organization_id,
                    'branch_id' => $branch->id,
                    'cash_register_id' => $register->id,
                    'user_id' => $user->id,
                    'opening_float' => $openingFloat,
                    'opened_at' => now(),
                    'open_register_id' => $register->id,
                    'open_user_id' => $user->id,
                ]);

                Audit::record('cash_session.opened', $session, [], ['register' => $locked->name, 'opening_float' => $session->opening_float], $branch->id, $user);

                return $session;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Two openings at once: say which rule the other one took.
            $this->ensureFree($register, $user);

            throw $exception;
        }
    }

    private function ensureFree(CashRegister $register, User $user): void
    {
        $own = CashSession::query()->with('branch', 'register')->where('open_user_id', $user->id)->first();

        if ($own !== null) {
            abort(409, "Anda masih punya sesi kas terbuka di {$own->branch->name} ({$own->register->name}).");
        }

        $taken = CashSession::query()->with('cashier')->where('open_register_id', $register->id)->first();

        if ($taken !== null) {
            abort(409, "Mesin kasir sedang dipakai {$taken->cashier->name}.");
        }
    }
}
