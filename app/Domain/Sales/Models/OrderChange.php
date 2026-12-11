<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $order_id
 * @property int $user_id
 * @property string $type
 * @property list<array<string, mixed>> $items
 * @property string|null $reason
 * @property bool $wasted
 * @property string $idempotency_key
 * @property string $request_hash
 */
class OrderChange extends Model
{
    public const ADD = 'add';

    public const REMOVE = 'remove';

    public const CANCEL = 'cancel';

    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Order changes are append-only.'));
        static::deleting(fn () => throw new LogicException('Order changes are append-only.'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['items' => 'array', 'wasted' => 'boolean', 'occurred_at' => 'datetime'];
    }
}
