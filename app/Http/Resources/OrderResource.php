<?php

namespace App\Http\Resources;

use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\OrderItem;
use App\Domain\Sales\Models\OrderItemModifier;
use App\Domain\Sales\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cashiers read this, so it carries no cost figures.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'order_number' => $this->order_number,
            'receipt_number' => $this->receipt_number,
            'type' => $this->type,
            'table' => $this->table?->name,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'customer_name' => $this->customer_name,
            'notes' => $this->notes,
            'cashier' => $this->cashier->name,
            'gross_amount' => $this->gross_amount,
            'item_discount' => $this->item_discount,
            'order_discount' => $this->order_discount,
            'service_charge' => $this->service_charge,
            'tax_amount' => $this->tax_amount,
            'tax_inclusive' => $this->tax_inclusive,
            'rounding' => $this->rounding,
            'total' => $this->total,
            // Needed to work out the cash due while the bill is unpaid.
            'cash_rounding' => $this->branch->cash_rounding,
            'created_at' => $this->created_at->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'items' => $this->items->map(fn (OrderItem $item): array => [
                'id' => $item->id,
                'product_name' => $item->product_name,
                'variant_name' => $item->variant_name,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'gross_amount' => $item->gross_amount,
                'discount' => $item->discount,
                'line_total' => $item->line_total,
                'notes' => $item->notes,
                'modifiers' => $item->modifiers->map(fn (OrderItemModifier $m): array => ['name' => $m->name, 'price' => $m->price]),
            ]),
            'payments' => $this->payments->map(fn (Payment $payment): array => [
                'method' => $payment->method,
                'amount' => $payment->amount,
                'tendered' => $payment->tendered,
                'change' => $payment->change_amount,
                'reference' => $payment->reference,
            ]),
        ];
    }
}
