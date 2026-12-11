<?php

namespace App\Domain\Catalog\Models;

use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $category_id
 * @property string $name
 * @property string|null $code
 * @property string|null $description
 * @property string|null $image_path
 * @property bool $needs_preparation
 * @property bool $is_active
 * @property-read Category $category
 * @property-read Collection<int, ProductVariant> $variants
 * @property-read Collection<int, ModifierGroup> $modifierGroups
 */
#[Fillable(['category_id', 'name', 'code', 'description', 'needs_preparation', 'is_active'])]
class Product extends Model
{
    use BelongsToOrganization, SoftDeletes;

    /** @var array<string, mixed> */
    protected $attributes = ['needs_preparation' => true, 'is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['needs_preparation' => 'boolean', 'is_active' => 'boolean'];
    }

    /** Relative, so it works behind the dev proxy and in production alike. */
    public function imageUrl(): ?string
    {
        return $this->image_path === null ? null : '/storage/'.$this->image_path;
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return BelongsToMany<ModifierGroup, $this> */
    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class, 'product_modifier_group')->orderByPivot('sort_order');
    }
}
