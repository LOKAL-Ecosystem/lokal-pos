<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Workforce\Models\CashSession;

/** Money is only taken through the cashier's own open session. */
class TakingMoney
{
    private const NO_SESSION = 'Buka kas dulu sebelum menerima pembayaran.';

    /** Looked up before the transaction, so that locking it can be its first statement. */
    public function sessionId(Branch $branch, User $user): int
    {
        $id = CashSession::query()->where('branch_id', $branch->id)->where('open_user_id', $user->id)->value('id');
        abort_if($id === null, 409, self::NO_SESSION);

        return (int) $id;
    }

    /** Held until commit, so the drawer cannot be closed under a sale. */
    public function lock(int $sessionId): CashSession
    {
        $session = CashSession::query()->lockForUpdate()->findOrFail($sessionId);
        abort_unless($session->isOpen(), 409, self::NO_SESSION);

        return $session;
    }
}
