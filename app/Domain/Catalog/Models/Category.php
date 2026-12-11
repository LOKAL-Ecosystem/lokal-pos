<?php

namespace App\Domain\Catalog\Models;

use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property int $sort_order
 * @property int|null $products_count
 */
#[Fillable(['name', 'sort_order'])]
class Category extends Model
{
    use BelongsToOrganization, SoftDeletes;

    /** @var array<string, mixed> */
    protected $attributes = ['sort_order' => 0];

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
