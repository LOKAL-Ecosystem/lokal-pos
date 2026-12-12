<?php

namespace App\Http\Resources;

use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\OrderItem;
use App\Domain\Sales\Models\OrderItemModifier;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\Refund;
use App\Domain\Sales\Models\RefundItem;
use App\Domain\Workforce\Models\CashSession;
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
            // A void is possible while the drawer that took the money is open.
            'can_void' => $this->payment_status === PaymentStatus::Paid
                && CashSession::query()->whereKey($this->cash_register_session_id)->whereNull('closed_at')->exists(),
            'customer_name' => $this->customer_name,
            'customer_id' => $this->customer_id,
            'loyalty' => [
                'points_earned' => $this->loyalty_points_earned,
                'points_redeemed' => $this->loyalty_points_redeemed,
                'discount' => $this->loyalty_discount,
            ],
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
                'refunded_quantity' => $this->refunds->where('status', Refund::APPROVED)->where('type', Refund::REFUND)
                    ->flatMap->items->where('order_item_id', $item->id)->sum('quantity'),
                'modifiers' => $item->modifiers->map(fn (OrderItemModifier $m): array => ['name' => $m->name, 'price' => $m->price]),
            ]),
            'refunds' => $this->refunds->map(fn (Refund $refund): array => [
                'id' => $refund->id,
                'type' => $refund->type,
                'status' => $refund->status,
                'amount' => $refund->amount,
                'method' => $refund->method,
                'reason' => $refund->reason,
                'decision_note' => $refund->decision_note,
                'items' => $refund->items->map(fn (RefundItem $item): array => [
                    'id' => $item->id, 'order_item_id' => $item->order_item_id, 'quantity' => $item->quantity,
                ]),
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
