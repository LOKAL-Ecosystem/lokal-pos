<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Sales\Actions\ReversalWorkflow;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\Refund;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RefundRequest;
use App\Http\Resources\RefundResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class RefundController extends Controller
{
    /** What is waiting for a decision. */
    public function index(Branch $branch): AnonymousResourceCollection
    {
        Gate::authorize(Permission::SalesReverse->value);

        return RefundResource::collection(Refund::query()
            ->where('branch_id', $branch->id)
            ->where('status', Refund::PENDING)
            ->with('order', 'requester', 'decider', 'items.orderItem')
            ->oldest('id')
            ->get());
    }

    public function store(RefundRequest $request, Branch $branch, Order $order, ReversalWorkflow $workflow): JsonResponse
    {
        abort_unless($order->branch_id === $branch->id, 404);
        [$refund, $created] = $workflow->request($order, $branch, $this->actor($request), $request->reversal(), $request->string('idempotency_key')->value());

        return $this->present($refund)->response()->setStatusCode($created ? 201 : 200);
    }

    public function approve(Request $request, Branch $branch, Refund $refund, ReversalWorkflow $workflow): RefundResource
    {
        $this->ensureApprover($branch, $refund);
        $request->validate(['restock' => ['present', 'array', 'max:100'], 'restock.*' => ['integer']]);

        return $this->present($workflow->approve(
            $refund,
            $branch,
            $this->actor($request),
            array_values(array_map(intval(...), (array) $request->input('restock'))),
        ));
    }

    public function reject(Request $request, Branch $branch, Refund $refund, ReversalWorkflow $workflow): RefundResource
    {
        $this->ensureApprover($branch, $refund);
        $request->validate(['note' => ['required', 'string', 'max:255']]);

        return $this->present($workflow->reject($refund, $branch, $this->actor($request), $request->string('note')->value()));
    }

    private function ensureApprover(Branch $branch, Refund $refund): void
    {
        Gate::authorize(Permission::SalesReverse->value);
        abort_unless($refund->branch_id === $branch->id, 404);
    }

    private function present(Refund $refund): RefundResource
    {
        return new RefundResource($refund->refresh()->load('order', 'requester', 'decider', 'items.orderItem'));
    }
}
