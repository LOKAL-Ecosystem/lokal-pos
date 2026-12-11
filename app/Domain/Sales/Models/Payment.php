<?php

namespace App\Domain\Sales\Models;

use App\Domain\Sales\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property int $cash_register_session_id
 * @property int $user_id
 * @property PaymentMethod $method
 * @property string $amount what it settles; for cash, what stays in the drawer
 * @property string|null $tendered
 * @property string|null $change_amount
 * @property string|null $reference
 * @property string $status
 * @property Carbon $paid_at
 */
class Payment extends Model
{
    public const CONFIRMED = 'confirmed';

    public const VOIDED = 'voided';

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'tendered' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }
}
