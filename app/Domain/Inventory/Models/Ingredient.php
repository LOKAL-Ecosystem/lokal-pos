<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Inventory\Enums\Unit;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string|null $sku
 * @property Unit $unit
 * @property bool $is_active
 */
#[Fillable(['name', 'sku', 'unit', 'is_active'])]
class Ingredient extends Model
{
    use BelongsToOrganization, SoftDeletes;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['unit' => Unit::class, 'is_active' => 'boolean'];
    }
}
