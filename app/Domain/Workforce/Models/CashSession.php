<?php

namespace App\Domain\Workforce\Models;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Sales\Enums\PaymentMethod;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\Refund;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One cashier at one register, from opening float to counted cash.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $branch_id
 * @property int $cash_register_id
 * @property int $user_id
 * @property string $opening_float
 * @property Carbon $opened_at
 * @property Carbon|null $closed_at
 * @property int|null $closed_by
 * @property string|null $expected_cash
 * @property string|null $counted_cash
 * @property string|null $difference
 * @property string|null $closing_note
 * @property-read Branch $branch
 * @property-read CashRegister $register
 * @property-read User $cashier
 * @property-read User|null $closer
 * @property-read Collection<int, CashMovement> $movements
 */
class CashSession extends Model
{
    protected $table = 'cash_register_sessions';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'opening_float' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'difference' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /** Cashiers handle their own session; managers any in their branch. */
    public function isAccessibleBy(User $user): bool
    {
        return $user->can(Permission::CashManage->value)
            || ($this->user_id === $user->id && $user->can(Permission::CashOperate->value));
    }

    /**
     * What should be in the drawer. Voided payments no longer count at all.
     *
     * @return array{cash_sales: BigDecimal, cash_refunds: BigDecimal, pay_in: BigDecimal, pay_out: BigDecimal, expected: BigDecimal}
     */
    public function totals(): array
    {
        $sum = fn (string $type): BigDecimal => BigDecimal::of(
            (string) $this->movements()->where('type', $type)->sum('amount'),
        )->toScale(2);

        $sales = BigDecimal::of((string) Payment::query()
            ->where('cash_register_session_id', $this->id)
            ->where('method', PaymentMethod::Cash)
            ->where('status', Payment::CONFIRMED)
            ->sum('amount'))->toScale(2);
        $refunds = BigDecimal::of((string) Refund::query()
            ->where('cash_register_session_id', $this->id)
            ->where('status', Refund::APPROVED)
            ->sum('amount'))->toScale(2);
        $in = $sum(CashMovement::PAY_IN);
        $out = $sum(CashMovement::PAY_OUT);

        return [
            'cash_sales' => $sales,
            'cash_refunds' => $refunds,
            'pay_in' => $in,
            'pay_out' => $out,
            'expected' => BigDecimal::of($this->opening_float)->plus($sales)->minus($refunds)->plus($in)->minus($out),
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<CashRegister, $this> */
    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id');
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<CashMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class, 'cash_register_session_id');
    }
}
