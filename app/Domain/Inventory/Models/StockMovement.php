<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Enums\MovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One line of the stock ledger. Append-only.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $ingredient_id
 * @property MovementType $type
 * @property string $quantity
 * @property string $unit_cost
 * @property string $balance_after
 * @property string $reference_type
 * @property int $reference_id
 * @property int $user_id
 * @property string|null $reason
 * @property Carbon $occurred_at
 * @property-read Ingredient $ingredient
 * @property-read User $user
 */
class StockMovement extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Stock movements cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Stock movements cannot be deleted.'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:6',
            'balance_after' => 'decimal:3',
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Ingredient, $this> */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
