<?php

namespace App\Http\Resources;

use App\Domain\Identity\Models\Branch;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Models\StockTransferItem;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockTransfer
 */
class StockTransferResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Branch $viewing */
        $viewing = $request->route('branch');

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            // Seen from the branch whose screen this is.
            'direction' => $this->to_branch_id === $viewing->id ? 'incoming' : 'outgoing',
            'from' => $this->from->name,
            'to' => $this->to->name,
            'note' => $this->note,
            'requested_by' => $this->requester->name,
            'created_at' => $this->created_at->toIso8601String(),
            'decision_note' => $this->decision_note,
            'shipped_at' => $this->shipped_at?->toIso8601String(),
            'received_at' => $this->received_at?->toIso8601String(),
            'receive_note' => $this->receive_note,
            'items' => $this->items->map(fn (StockTransferItem $item): array => [
                'ingredient_id' => $item->ingredient_id,
                'name' => $item->ingredient->name,
                'unit' => $item->ingredient->unit->value,
                'requested' => $item->quantity_requested,
                'shipped' => $item->quantity_shipped,
                'received' => $item->quantity_received,
                'lost' => $this->lost($item),
            ]),
        ];
    }

    /** Quantity that left the sender and never arrived. */
    private function lost(StockTransferItem $item): ?string
    {
        if ($item->quantity_received === null || $item->quantity_shipped === null) {
            return null;
        }

        return (string) BigDecimal::of($item->quantity_shipped)->minus($item->quantity_received)->toScale(3, RoundingMode::HalfUp);
    }
}
