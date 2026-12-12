<?php

namespace App\Domain\Finance\Models;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money that came in from something other than selling: it is not a sale, so it
 * has no tax, no cost and no stock.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $branch_id
 * @property CarbonImmutable $income_date
 * @property string $amount
 * @property string $description
 * @property string|null $payer
 * @property int $created_by
 * @property string $idempotency_key
 * @property string $request_hash
 * @property CarbonImmutable $created_at
 * @property-read User $creator
 */
class IncomeRecord extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['income_date' => 'immutable_date', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
