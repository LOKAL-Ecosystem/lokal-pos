<?php

namespace App\Domain\Workforce\Models;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Cash put into or taken out of the drawer outside a sale. Append-only.
 *
 * @property int $id
 * @property int $cash_register_session_id
 * @property string $type
 * @property string $amount
 * @property string $reason
 * @property int $user_id
 * @property string $idempotency_key
 * @property string $request_hash
 * @property Carbon $occurred_at
 * @property-read User $user
 */
class CashMovement extends Model
{
    public const PAY_IN = 'pay_in';

    public const PAY_OUT = 'pay_out';

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Cash movements are append-only.'));
        static::deleting(fn () => throw new LogicException('Cash movements are append-only.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
