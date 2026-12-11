<?php

namespace App\Http\Resources;

use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockOpnameItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockOpname
 */
class StockOpnameResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'note' => $this->note,
            'started_by' => $this->starter->name,
            'created_at' => $this->created_at->toIso8601String(),
            'approved_by' => $this->approver?->name,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'items_count' => $this->whenCounted('items'),
            'items' => $this->whenLoaded('items', fn () => $this->items
                ->sortBy(fn (StockOpnameItem $item): string => $item->ingredient->name)
                ->values()
                ->map(fn (StockOpnameItem $item): array => [
                    'ingredient_id' => $item->ingredient_id,
                    'name' => $item->ingredient->name,
                    'unit' => $item->ingredient->unit->value,
                    'system_quantity' => $item->system_quantity,
                    'counted_quantity' => $item->counted_quantity,
                ])),
        ];
    }
}
