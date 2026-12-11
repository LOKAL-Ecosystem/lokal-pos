<?php

namespace App\Http\Resources;

use App\Domain\Sales\Models\Refund;
use App\Domain\Sales\Models\RefundItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Refund
 */
class RefundResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'receipt_number' => $this->order->receipt_number,
            'type' => $this->type,
            'status' => $this->status,
            'reason' => $this->reason,
            'method' => $this->method,
            'reference' => $this->reference,
            'amount' => $this->amount,
            'requested_by' => $this->requester->name,
            'decided_by' => $this->decider?->name,
            'decision_note' => $this->decision_note,
            'created_at' => $this->created_at->toIso8601String(),
            'items' => $this->items->map(fn (RefundItem $item): array => [
                'id' => $item->id,
                'order_item_id' => $item->order_item_id,
                'product_name' => $item->orderItem->product_name,
                'variant_name' => $item->orderItem->variant_name,
                'quantity' => $item->quantity,
                'restock' => $item->restock,
            ]),
        ];
    }
}
