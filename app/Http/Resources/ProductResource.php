<?php

namespace App\Http\Resources;

use App\Domain\Catalog\Models\ModifierGroup;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Central catalog view, cost included: only for those who manage it.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'description' => $this->description,
            'image_url' => $this->imageUrl(),
            'needs_preparation' => $this->needs_preparation,
            'is_active' => $this->is_active,
            'category' => ['id' => $this->category->id, 'name' => $this->category->name],
            'variants' => $this->variants->map(fn (ProductVariant $v): array => [
                'id' => $v->id,
                'name' => $v->name,
                'sku' => $v->sku,
                'price' => $v->price,
                'manual_cost' => $v->manual_cost,
                'is_default' => $v->is_default,
                'is_active' => $v->is_active,
            ]),
            'modifier_group_ids' => $this->modifierGroups->map(fn (ModifierGroup $g): int => $g->id),
        ];
    }
}
