<?php

namespace App\Http\Resources;

use App\Domain\Catalog\Models\Modifier;
use App\Domain\Catalog\Models\ModifierGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ModifierGroup
 */
class ModifierGroupResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'min_select' => $this->min_select,
            'max_select' => $this->max_select,
            'products_count' => $this->products_count,
            'modifiers' => $this->modifiers->map(fn (Modifier $m): array => [
                'id' => $m->id,
                'name' => $m->name,
                'price' => $m->price,
                'is_active' => $m->is_active,
            ]),
        ];
    }
}
