<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Sales\Enums\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int $user_id
 * @property string $amount
 * @property PaymentMethod $method
 * @property string|null $reference
 * @property string|null $note
 * @property string $idempotency_key
 * @property string $request_hash
 * @property CarbonImmutable $paid_at
 * @property-read User $payer
 */
class SupplierPayment extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'method' => PaymentMethod::class, 'paid_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
