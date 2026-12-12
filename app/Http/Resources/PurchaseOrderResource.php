<?php

namespace App\Http\Resources;

use App\Domain\Purchasing\Enums\PurchaseStatus;
use App\Domain\Purchasing\Models\GoodsReceipt;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseOrderItem;
use App\Domain\Purchasing\Models\SupplierPayment;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PurchaseOrder
 */
class PurchaseOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status->value,
            'payment_status' => $this->payment_status,
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->supplier->name,
            'note' => $this->note,
            'expected_date' => $this->expected_date?->toDateString(),
            'total' => $this->total,
            'paid_amount' => $this->paid_amount,
            'balance' => (string) BigDecimal::of($this->total)->minus($this->paid_amount)->toScale(2),
            'created_by' => $this->creator->name,
            'created_at' => $this->created_at->toIso8601String(),
            'ordered_at' => $this->ordered_at?->toIso8601String(),
            'items' => $this->items->map(fn (PurchaseOrderItem $item): array => [
                'ingredient_id' => $item->ingredient_id,
                'name' => $item->ingredient->name,
                'unit' => $item->ingredient->unit->value,
                'ordered' => $item->quantity_ordered,
                'received' => $item->quantity_received,
                'unit_cost' => $item->unit_cost,
                'line_total' => (string) $item->lineTotal(),
            ]),
            'receipts' => $this->when($this->relationLoaded('receipts'), fn () => $this->receipts->map(fn (GoodsReceipt $receipt): array => [
                'number' => $receipt->number,
                'received_by' => $receipt->receiver->name,
                'received_at' => $receipt->received_at->toIso8601String(),
                'note' => $receipt->note,
            ])),
            'payments' => $this->when($this->relationLoaded('payments'), fn () => $this->payments->map(fn (SupplierPayment $payment): array => [
                'amount' => $payment->amount,
                'method' => $payment->method->value,
                'reference' => $payment->reference,
                'note' => $payment->note,
                'paid_by' => $payment->payer->name,
                'paid_at' => $payment->paid_at->toIso8601String(),
            ])),
            'can' => [
                'edit' => $this->status === PurchaseStatus::Draft,
                'submit' => $this->status === PurchaseStatus::Draft,
                'cancel' => in_array($this->status, [PurchaseStatus::Draft, PurchaseStatus::Ordered], true),
                'receive' => $this->status->isOpen(),
                'pay' => ! in_array($this->status, [PurchaseStatus::Draft, PurchaseStatus::Cancelled], true)
                    && $this->payment_status !== 'paid',
            ],
        ];
    }
}
