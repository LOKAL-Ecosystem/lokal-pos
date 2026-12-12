<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $branch_id
 * @property int $purchase_order_id
 * @property string $number
 * @property int $received_by
 * @property string|null $note
 * @property string $idempotency_key
 * @property string $request_hash
 * @property CarbonImmutable $received_at
 * @property-read User $receiver
 * @property-read Collection<int, GoodsReceiptItem> $items
 */
class GoodsReceipt extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['received_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** @return HasMany<GoodsReceiptItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class)->orderBy('id');
    }
}
