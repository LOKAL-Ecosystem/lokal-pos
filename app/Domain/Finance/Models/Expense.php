<?php

namespace App\Domain\Finance\Models;

use App\Domain\Finance\Enums\ExpenseStatus;
use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $branch_id
 * @property int $expense_category_id
 * @property CarbonImmutable $expense_date
 * @property string $amount
 * @property string $description
 * @property string|null $payee
 * @property ExpenseStatus $status
 * @property int $created_by
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property CarbonImmutable $created_at
 * @property-read ExpenseCategory $category
 * @property-read User $creator
 * @property-read User|null $decider
 * @property-read Collection<int, Attachment> $attachments
 */
class Expense extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ExpenseStatus::class,
            'expense_date' => 'immutable_date',
            'decided_at' => 'immutable_datetime',
            'amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<ExpenseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
