<?php

namespace App\Domain\Workforce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $branch_id
 * @property string $name
 * @property bool $is_active
 * @property-read CashSession|null $openSession
 */
class CashRegister extends Model
{
    protected $guarded = [];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasOne<CashSession, $this> */
    public function openSession(): HasOne
    {
        return $this->hasOne(CashSession::class, 'open_register_id');
    }
}
