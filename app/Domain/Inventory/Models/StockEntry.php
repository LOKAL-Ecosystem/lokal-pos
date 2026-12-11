<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Inventory\Enums\MovementType;
use Illuminate\Database\Eloquent\Model;

/**
 * The document behind a manual stock in, out, waste or expiry.
 *
 * @property int $id
 * @property int $branch_id
 * @property MovementType $type
 * @property string|null $note
 * @property string $idempotency_key
 * @property string $request_hash
 */
class StockEntry extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => MovementType::class];
    }
}
