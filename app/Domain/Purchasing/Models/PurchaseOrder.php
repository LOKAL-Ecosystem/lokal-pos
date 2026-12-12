<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Purchasing\Enums\PurchaseStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $branch_id
 * @property int $supplier_id
 * @property string $number
 * @property PurchaseStatus $status
 * @property string $payment_status unpaid, partial or paid
 * @property string|null $note
 * @property CarbonImmutable|null $expected_date
 * @property string $total
 * @property string $paid_amount
 * @property int $created_by
 * @property CarbonImmutable|null $ordered_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable $created_at
 * @property-read Branch $branch
 * @property-read Supplier $supplier
 * @property-read User $creator
 * @property-read Collection<int, PurchaseOrderItem> $items
 * @property-read Collection<int, GoodsReceipt> $receipts
 * @property-read Collection<int, SupplierPayment> $payments
 */
class PurchaseOrder extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => PurchaseStatus::class,
            'expected_date' => 'date',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'ordered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<PurchaseOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('id');
    }

    /** @return HasMany<GoodsReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class)->orderBy('id');
    }

    /** @return HasMany<SupplierPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class)->orderBy('id');
    }
}
