<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Customers\Actions\LoyaltyLedger;
use App\Domain\Customers\Models\LoyaltyAccount;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Sales\Actions\BuildCart;
use App\Domain\Sales\Actions\CancelOrder;
use App\Domain\Sales\Actions\ChangeOpenBill;
use App\Domain\Sales\Actions\PayOrder;
use App\Domain\Sales\Actions\PlaceOrder;
use App\Domain\Sales\Actions\PrintReceipt;
use App\Domain\Sales\Actions\StockShortages;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Pricing\Cart;
use App\Domain\Sales\Pricing\CartLine;
use App\Domain\Sales\Pricing\PriceCalculator;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AddItemsRequest;
use App\Http\Requests\Api\V1\CancelOrderRequest;
use App\Http\Requests\Api\V1\CartRequest;
use App\Http\Requests\Api\V1\OrderRequest;
use App\Http\Requests\Api\V1\PaymentRequest;
use App\Http\Requests\Api\V1\RemoveItemRequest;
use App\Http\Resources\OrderResource;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    /**
     * Open bills, receipts, or the history. Without sales.manage only today's
     * orders are listed, though an exact number finds any day.
     */
    public function index(Request $request, Branch $branch): JsonResponse
    {
        Gate::authorize(Permission::SalesOperate->value);
        $actor = $this->actor($request);
        $request->validate([
            'state' => ['nullable', Rule::in(['open', 'paid', 'refunded', 'voided', 'cancelled', 'all'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:40'],
        ]);

        $state = $request->string('state')->value() ?: 'open';
        $search = trim($request->string('search')->value());
        $limited = $state !== 'open' && ! $actor->can(Permission::SalesManage->value);
        $today = now($branch->timezone ?? $branch->organization->timezone)->toDateString();

        $orders = Order::query()
            ->where('branch_id', $branch->id)
            ->when($state === 'open', fn ($q) => $q->whereNull('paid_at')->whereNull('cancelled_at'))
            ->when($state === 'paid', fn ($q) => $q->whereNotNull('paid_at'))
            ->when($state === 'refunded', fn ($q) => $q->whereIn('payment_status', [PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded]))
            ->when($state === 'voided', fn ($q) => $q->where('payment_status', PaymentStatus::Voided))
            ->when($state === 'cancelled', fn ($q) => $q->whereNull('paid_at')->whereNotNull('cancelled_at'))
            ->when($request->string('date_from')->value(), fn ($q, $date) => $q->where('business_date', '>=', $date))
            ->when($request->string('date_to')->value(), fn ($q, $date) => $q->where('business_date', '<=', $date))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $limited
                ? $q->where('receipt_number', $search)->orWhere('order_number', $search)
                : $q->where('receipt_number', 'like', "%{$search}%")->orWhere('order_number', 'like', "%{$search}%")->orWhere('customer_name', 'like', "%{$search}%")))
            ->when($limited && $search === '', fn ($q) => $q->where('business_date', $today))
            ->with('table', 'cashier')
            ->withSum('items', 'quantity')
            ->latest($state === 'paid' ? 'paid_at' : 'created_at')
            ->latest('id')
            ->paginate($this->perPage($request));

        return response()->json([
            'data' => collect($orders->items())->map(fn (Order $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'receipt_number' => $order->receipt_number,
                'type' => $order->type,
                'table' => $order->table?->name,
                'customer_name' => $order->customer_name,
                'cashier' => $order->cashier->name,
                'quantity' => (int) $order->getAttribute('items_sum_quantity'),
                'total' => $order->total,
                'payment_status' => $order->payment_status,
                'status' => $order->status,
                'created_at' => $order->created_at->toIso8601String(),
                'paid_at' => $order->paid_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'per_page' => $orders->perPage(), 'total' => $orders->total()],
        ]);
    }

    /** Prices a cart without saving anything. */
    public function quote(CartRequest $request, Branch $branch, BuildCart $build, StockShortages $shortages, LoyaltyLedger $loyalty): JsonResponse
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
            'cash_rounding' => $branch->cash_rounding,
            'allow_open_bill' => $branch->allow_open_bill,
            'loyalty' => $this->loyaltyQuote($cart, $branch, $loyalty),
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
            (string) $request->string('expected_total'),
            $request->string('idempotency_key')->value(),
        ));
    }

    public function addItems(AddItemsRequest $request, Branch $branch, Order $order, ChangeOpenBill $bills): OrderResource
    {
        abort_unless($order->branch_id === $branch->id, 404);

        return $this->present($bills->add(
            $order,
            $branch,
            $this->actor($request),
            array_values($request->validated('items')),
            $request->string('idempotency_key')->value(),
        ));
    }

    public function removeItem(RemoveItemRequest $request, Branch $branch, Order $order, int $item, ChangeOpenBill $bills): OrderResource
    {
        abort_unless($order->branch_id === $branch->id, 404);

        return $this->present($bills->remove(
            $order,
            $branch,
            $this->actor($request),
            $item,
            $request->integer('quantity'),
            $request->string('reason')->value(),
            $request->boolean('wasted'),
            $request->string('idempotency_key')->value(),
        ));
    }

    /** What goes on paper. Each call is one print, and is logged. */
    public function receipt(Request $request, Branch $branch, Order $order, PrintReceipt $print): JsonResponse
    {
        Gate::authorize(Permission::SalesOperate->value);
        abort_unless($order->branch_id === $branch->id, 404);

        $copy = $print($order, $this->actor($request));
        $settings = $branch->receipt_settings ?? [];

        return response()->json(['data' => [
            'copy' => $copy,
            'business' => $branch->organization->name,
            'branch' => ['name' => $branch->name, 'address' => $branch->address, 'phone' => $branch->phone],
            'header' => $settings['header'] ?? null,
            'footer' => $settings['footer'] ?? null,
            'paper_width' => (int) ($settings['paper_width'] ?? 80),
            'order' => $this->present($order),
        ]]);
    }

    public function cancel(CancelOrderRequest $request, Branch $branch, Order $order, CancelOrder $cancel): OrderResource
    {
        abort_unless($order->branch_id === $branch->id, 404);

        return $this->present($cancel(
            $order,
            $branch,
            $this->actor($request),
            $request->string('reason')->value(),
            $request->boolean('wasted'),
            $request->string('idempotency_key')->value(),
        ));
    }

    /**
     * What the customer has, may spend on this bill, and would earn by paying it.
     *
     * @return array<string, mixed>|null
     */
    private function loyaltyQuote(Cart $cart, Branch $branch, LoyaltyLedger $loyalty): ?array
    {
        if ($cart->customer === null) {
            return null;
        }

        $account = LoyaltyAccount::query()->where('customer_id', $cart->customer->id)->first();
        $balance = $account->points_balance ?? 0;
        $totals = $cart->totals;
        $before = $totals['gross']->minus($totals['item_discount'])->minus($totals['order_discount'])->plus($cart->pointsValue ?? 0);
        $basis = $loyalty->basis(
            $totals['gross']->minus($totals['item_discount'])->minus($totals['order_discount']),
            $totals['tax'],
            $totals['service_charge'],
            $branch->tax_inclusive,
            $branch->tax_on_service,
        );

        return [
            'customer' => ['id' => $cart->customer->id, 'name' => $cart->customer->name],
            'level' => $loyalty->levelOf($account, $branch->organization_id)->name,
            'balance' => $balance,
            'points_redeemed' => $cart->pointsRedeemed,
            'discount' => (string) ($cart->pointsValue ?? BigDecimal::of(0))->toScale(2),
            'max_redeemable' => $loyalty->redeemable($balance, $before),
            'points_to_earn' => $loyalty->pointsFor($basis, $loyalty->multiplier($account, $branch->organization_id)),
        ];
    }

    private function present(Order $order): OrderResource
    {
        return new OrderResource($order->refresh()->load('branch', 'table', 'cashier', 'items.modifiers', 'payments', 'refunds.items'));
    }
}
