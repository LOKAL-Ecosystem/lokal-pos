<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $modifier_group_id
 * @property string $name
 * @property string $price
 * @property bool $is_active
 * @property int $sort_order
 */
#[Fillable(['name', 'price', 'is_active', 'sort_order'])]
class Modifier extends Model
{
    use SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean'];
    }
}
