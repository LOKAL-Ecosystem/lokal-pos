<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Sales\Enums\OrderStatus;
use App\Domain\Sales\Enums\OrderType;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Pricing\Cart;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One-step checkout (with payments) or an open bill (without). Recorded once per
 * order uuid and Idempotency-Key: sending it again returns the first result.
 */
class PlaceOrder
{
    public function __construct(
        private BuildCart $cart,
        private StockShortages $shortages,
        private DocumentNumber $numbers,
        private TakingMoney $money,
        private SettleOrder $settle,
    ) {}

    /**
     * @param  array<string, mixed>  $input  validated by OrderRequest
     * @return array{Order, bool} the order, and whether this request created it
     */
    public function __invoke(Branch $branch, User $user, array $input, string $key): array
    {
        $hash = hash('sha256', (string) json_encode($input));

        // Before anything else: a repeat must succeed even if the drawer has since closed.
        if ($done = $this->recorded($branch, $input['uuid'], $key, $hash)) {
            return [$done, false];
        }

        $payments = array_values($input['payments'] ?? []);
        $sessionId = $payments === [] ? null : $this->money->sessionId($branch, $user);

        try {
            return DB::transaction(function () use ($branch, $user, $input, $key, $hash, $payments, $sessionId): array {
                $session = $sessionId === null ? null : $this->money->lock($sessionId);

                if ($done = $this->recorded($branch, $input['uuid'], $key, $hash)) {
                    return [$done, false];
                }

                $cart = ($this->cart)($branch, $user, $input);

                // The POS shows a total; money is never taken for a different one.
                if (! $cart->totals['total']->isEqualTo((string) $input['expected_total'])) {
                    throw ValidationException::withMessages([
                        'expected_total' => 'Harga berubah. Total sekarang Rp'.number_format($cart->totals['total']->toFloat(), 0, ',', '.').', periksa lagi pesanannya.',
                    ]);
                }

                if ($session === null) {
                    $this->checkOpenBill($branch, $cart);
                }

                $order = $this->save($branch, $user, $cart, $input, $key, $hash);

                if ($session === null) {
                    Audit::record('order.opened', $order, [], ['order_number' => $order->order_number, 'total' => $order->total], $branch->id, $user);
                } else {
                    ($this->settle)($order, $branch, $session, $user, $payments, served: false);
                }

                return [$order, true];
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $e) {
            // The same request arrived twice at once and the other one won.
            $done = $this->recorded($branch, $input['uuid'], $key, $hash);

            return $done ? [$done, false] : throw $e;
        }
    }

    private function recorded(Branch $branch, string $uuid, string $key, string $hash): ?Order
    {
        $order = Order::query()
            ->where(fn ($query) => $query->where('uuid', $uuid)
                ->orWhere(fn ($q) => $q->where('branch_id', $branch->id)->where('idempotency_key', $key)))
            ->first();

        abort_if(
            $order !== null && ($order->branch_id !== $branch->id || $order->request_hash !== $hash),
            409,
            'Pesanan ini sudah dikirim dengan data lain.',
        );

        return $order;
    }

    private function checkOpenBill(Branch $branch, Cart $cart): void
    {
        if (! $branch->allow_open_bill || $cart->type !== OrderType::DineIn) {
            throw ValidationException::withMessages(['payments' => 'Pesanan ini harus dibayar langsung.']);
        }

        // It will be served before it is paid, so stock is checked now.
        $short = ($this->shortages)($branch, $cart->consumption());

        if ($short !== []) {
            throw ValidationException::withMessages(['items' => $short]);
        }
    }

    /** @param array<string, mixed> $input */
    private function save(Branch $branch, User $user, Cart $cart, array $input, string $key, string $hash): Order
    {
        $date = now()->setTimezone($branch->timezone ?? $branch->organization->timezone)->startOfDay();
        $totals = $cart->totals;
        $money = fn (BigDecimal $amount): string => (string) $amount->toScale(2);

        $order = Order::query()->create([
            'uuid' => $input['uuid'],
            'organization_id' => $branch->organization_id,
            'branch_id' => $branch->id,
            'order_number' => $this->numbers->next($branch, DocumentNumber::ORDER, $date),
            'business_date' => $date->toDateString(),
            'type' => $cart->type,
            'customer_name' => $input['customer_name'] ?? null,
            'notes' => $input['notes'] ?? null,
            // Nothing for the kitchen means nothing left to do.
            'status' => $cart->needsPreparation ? OrderStatus::Confirmed : OrderStatus::Completed,
            'payment_status' => PaymentStatus::Unpaid,
            'cashier_id' => $user->id,
            'gross_amount' => $money($totals['gross']),
            'item_discount' => $money($totals['item_discount']),
            'order_discount' => $money($totals['order_discount']),
            'service_charge' => $money($totals['service_charge']),
            'tax_amount' => $money($totals['tax']),
            'total' => $money($totals['total']),
            'tax_rate' => $branch->tax_rate,
            'tax_inclusive' => $branch->tax_inclusive,
            'tax_on_service' => $branch->tax_on_service,
            'service_charge_rate' => $cart->serviceRate,
            'idempotency_key' => $key,
            'request_hash' => $hash,
            'confirmed_at' => now(),
            'completed_at' => $cart->needsPreparation ? null : now(),
        ]);

        foreach ($cart->lines as $index => $line) {
            $item = $order->items()->create([
                'product_variant_id' => $line->variant->id,
                'product_name' => $line->variant->product->name,
                'variant_name' => $line->variant->name,
                'category_name' => $line->variant->product->category->name,
                'quantity' => $line->quantity,
                'unit_price' => $money($line->unitPrice),
                'gross_amount' => $money($totals['lines'][$index]['gross']),
                'discount' => $money($totals['lines'][$index]['discount']),
                'allocated_order_discount' => $money($totals['lines'][$index]['allocated']),
                'line_total' => $money($totals['lines'][$index]['total']),
                'unit_cost' => (string) $line->baseCost->toScale(6),
                'notes' => $line->notes,
            ]);

            foreach ($line->modifiers as $chosen) {
                $item->modifiers()->create([
                    'modifier_id' => $chosen['modifier']->id,
                    'group_name' => $chosen['group'],
                    'name' => $chosen['modifier']->name,
                    'price' => $chosen['modifier']->price,
                ]);
            }

            foreach ($line->consumption as $ingredient => $quantity) {
                $item->consumptions()->create(['ingredient_id' => $ingredient, 'quantity' => (string) $quantity->toScale(3)]);
            }
        }

        return $order;
    }
}
