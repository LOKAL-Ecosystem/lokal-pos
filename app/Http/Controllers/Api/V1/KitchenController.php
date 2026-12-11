<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Sales\Actions\MoveKitchenOrder;
use App\Domain\Sales\Enums\OrderStatus;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\OrderItem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\KitchenStatusRequest;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class KitchenController extends Controller
{
    /** What is waiting, being made or ready to hand over. */
    public function index(Branch $branch): JsonResponse
    {
        Gate::authorize(Permission::KitchenOperate->value);

        $orders = Order::query()
            ->where('branch_id', $branch->id)
            ->whereIn('status', [OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Ready])
            ->whereNull('cancelled_at')
            ->whereHas('items', fn ($query) => $query->where('needs_preparation', true))
            ->with(['table', 'items' => fn ($query) => $query->where('needs_preparation', true), 'items.modifiers'])
            ->orderByDesc('priority')
            ->oldest('created_at')
            ->oldest('id')
            ->limit(100)
            ->get();

        return response()->json([
            // The screens measure waiting time against this, not their own clock.
            'now' => now()->toIso8601String(),
            'data' => $orders->map(fn (Order $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'type' => $order->type,
                'table' => $order->table?->name,
                'customer_name' => $order->customer_name,
                'notes' => $order->notes,
                'status' => $order->status,
                'priority' => $order->priority,
                'paid' => $order->paid_at !== null,
                'created_at' => $order->created_at->toIso8601String(),
                'preparing_at' => $order->preparing_at?->toIso8601String(),
                'ready_at' => $order->ready_at?->toIso8601String(),
                'items' => $order->items->map(fn (OrderItem $item): array => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'quantity' => $item->quantity,
                    'notes' => $item->notes,
                    'modifiers' => $item->modifiers->pluck('name'),
                ]),
            ]),
        ]);
    }

    public function status(KitchenStatusRequest $request, Branch $branch, Order $order, MoveKitchenOrder $move): JsonResponse
    {
        abort_unless($order->branch_id === $branch->id, 404);

        $moved = $move(
            $order,
            $branch,
            $this->actor($request),
            OrderStatus::from($request->string('from')->value()),
            OrderStatus::from($request->string('status')->value()),
        );

        return response()->json(['data' => ['id' => $moved->id, 'status' => $moved->status]]);
    }

    public function priority(Request $request, Branch $branch, Order $order): JsonResponse
    {
        Gate::authorize(Permission::KitchenOperate->value);
        abort_unless($order->branch_id === $branch->id, 404);
        $request->validate(['priority' => ['required', 'boolean']]);

        $priority = $request->boolean('priority');
        $order->update(['priority' => $priority]);
        Audit::record('order.priority', $order, [], ['priority' => $priority], $branch->id, $this->actor($request));

        return response()->json(['data' => ['id' => $order->id, 'priority' => $priority]]);
    }
}
