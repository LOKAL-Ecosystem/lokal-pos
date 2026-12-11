<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Sales\Actions\BuildCart;
use App\Domain\Sales\Actions\PayOrder;
use App\Domain\Sales\Actions\PlaceOrder;
use App\Domain\Sales\Actions\StockShortages;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Pricing\CartLine;
use App\Domain\Sales\Pricing\PriceCalculator;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CartRequest;
use App\Http\Requests\Api\V1\OrderRequest;
use App\Http\Requests\Api\V1\PaymentRequest;
use App\Http\Resources\OrderResource;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    /** Prices a cart without saving anything. */
    public function quote(CartRequest $request, Branch $branch, BuildCart $build, StockShortages $shortages): JsonResponse
    {
        $cart = $build($branch, $this->actor($request), $request->validated());
        $totals = $cart->totals;
        $money = fn (BigDecimal $amount): string => (string) $amount->toScale(2);

        return response()->json(['data' => [
            'items' => array_map(fn (CartLine $line, array $amounts): array => [
                'variant_id' => $line->variant->id,
                'product_name' => $line->variant->product->name,
                'variant_name' => $line->variant->name,
                'quantity' => $line->quantity,
                'unit_price' => $money($line->sellingPrice()),
                'gross_amount' => $money($amounts['gross']),
                'discount' => $money($amounts['discount']),
                'line_total' => $money($amounts['total']),
            ], $cart->lines, $totals['lines']),
            'gross_amount' => $money($totals['gross']),
            'item_discount' => $money($totals['item_discount']),
            'order_discount' => $money($totals['order_discount']),
            'service_charge' => $money($totals['service_charge']),
            'tax_amount' => $money($totals['tax']),
            'tax_inclusive' => $branch->tax_inclusive,
            'total' => $money($totals['total']),
            // What is due if all of it is paid in cash.
            'cash_total' => $money(PriceCalculator::roundCash($totals['total'], $branch->cash_rounding)),
            'shortages' => $shortages($branch, $cart->consumption()),
        ]]);
    }

    public function store(OrderRequest $request, Branch $branch, PlaceOrder $place): JsonResponse
    {
        $data = $request->validated();

        [$order, $created] = $place($branch, $this->actor($request), Arr::except($data, 'idempotency_key'), $data['idempotency_key']);

        return $this->present($order)->response()->setStatusCode($created ? 201 : 200);
    }

    public function show(Request $request, Branch $branch, Order $order): OrderResource
    {
        Gate::authorize(Permission::SalesOperate->value);
        abort_unless($order->branch_id === $branch->id, 404);

        return $this->present($order);
    }

    public function pay(PaymentRequest $request, Branch $branch, Order $order, PayOrder $pay): OrderResource
    {
        abort_unless($order->branch_id === $branch->id, 404);

        return $this->present($pay(
            $order,
            $branch,
            $this->actor($request),
            array_values($request->validated('payments')),
            $request->string('idempotency_key')->value(),
        ));
    }

    private function present(Order $order): OrderResource
    {
        return new OrderResource($order->refresh()->load('cashier', 'items.modifiers', 'payments'));
    }
}
