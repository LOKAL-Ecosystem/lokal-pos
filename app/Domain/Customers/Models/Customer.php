<?php

namespace App\Domain\Customers\Models;

use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $notes
 * @property bool $is_active
 * @property-read LoyaltyAccount|null $loyalty
 */
#[Fillable(['name', 'phone', 'email', 'notes', 'is_active'])]
class Customer extends Model
{
    use BelongsToOrganization, SoftDeletes;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasOne<LoyaltyAccount, $this> */
    public function loyalty(): HasOne
    {
        return $this->hasOne(LoyaltyAccount::class);
    }
}
