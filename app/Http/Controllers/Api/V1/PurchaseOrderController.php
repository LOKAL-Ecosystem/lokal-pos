<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Purchasing\Actions\PurchaseWorkflow;
use App\Domain\Purchasing\Enums\PurchaseStatus;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PurchaseOrderRequest;
use App\Http\Requests\Api\V1\ReceiveGoodsRequest;
use App\Http\Requests\Api\V1\SupplierPaymentRequest;
use App\Http\Resources\PurchaseOrderResource;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Purchase orders of one branch: draft, order, receive in parts, pay in parts. */
class PurchaseOrderController extends Controller
{
    private const RELATIONS = ['supplier', 'creator', 'items.ingredient'];

    public function index(Request $request, Branch $branch): AnonymousResourceCollection
    {
        Gate::authorize(Permission::PurchasingManage->value);
        $status = $request->query('status');

        return PurchaseOrderResource::collection(PurchaseOrder::query()
            ->where('branch_id', $branch->id)
            ->when(is_string($status) && PurchaseStatus::tryFrom($status) !== null, fn ($query) => $query->where('status', $status))
            ->with(self::RELATIONS)
            ->latest('id')
            ->paginate($this->perPage($request)));
    }

    public function store(PurchaseOrderRequest $request, Branch $branch, PurchaseWorkflow $workflow): JsonResponse
    {
        $order = $workflow->create(
            $branch,
            $this->actor($request),
            $request->integer('supplier_id'),
            $request->input('note'),
            $request->input('expected_date'),
            $request->lines(),
        );

        return $this->present($order)->response()->setStatusCode(201);
    }

    public function show(Branch $branch, PurchaseOrder $purchaseOrder): JsonResponse
    {
        Gate::authorize(Permission::PurchasingManage->value);
        $this->own($branch, $purchaseOrder);

        return $this->present($purchaseOrder)->response();
    }

    public function update(PurchaseOrderRequest $request, Branch $branch, PurchaseOrder $purchaseOrder, PurchaseWorkflow $workflow): JsonResponse
    {
        $this->own($branch, $purchaseOrder);

        return $this->present($workflow->update(
            $purchaseOrder,
            $this->actor($request),
            $request->integer('supplier_id'),
            $request->input('note'),
            $request->input('expected_date'),
            $request->lines(),
        ))->response();
    }

    public function submit(Request $request, Branch $branch, PurchaseOrder $purchaseOrder, PurchaseWorkflow $workflow): JsonResponse
    {
        Gate::authorize(Permission::PurchasingManage->value);
        $this->own($branch, $purchaseOrder);

        return $this->present($workflow->submit($purchaseOrder, $this->actor($request)))->response();
    }

    public function cancel(Request $request, Branch $branch, PurchaseOrder $purchaseOrder, PurchaseWorkflow $workflow): JsonResponse
    {
        Gate::authorize(Permission::PurchasingManage->value);
        $this->own($branch, $purchaseOrder);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        return $this->present($workflow->cancel($purchaseOrder, $this->actor($request), $reason))->response();
    }

    public function receipts(ReceiveGoodsRequest $request, Branch $branch, PurchaseOrder $purchaseOrder, PurchaseWorkflow $workflow): JsonResponse
    {
        $this->own($branch, $purchaseOrder);
        [, $created] = $workflow->receive(
            $purchaseOrder,
            $branch,
            $this->actor($request),
            $request->quantities(),
            $request->input('note'),
            $request->string('idempotency_key')->toString(),
        );

        return $this->present($purchaseOrder)->response()->setStatusCode($created ? 201 : 200);
    }

    public function payments(SupplierPaymentRequest $request, Branch $branch, PurchaseOrder $purchaseOrder, PurchaseWorkflow $workflow): JsonResponse
    {
        $this->own($branch, $purchaseOrder);
        [, $created] = $workflow->pay(
            $purchaseOrder,
            $this->actor($request),
            BigDecimal::of($request->string('amount')->toString()),
            $request->string('method')->toString(),
            $request->input('reference'),
            $request->input('note'),
            $request->string('idempotency_key')->toString(),
        );

        return $this->present($purchaseOrder)->response()->setStatusCode($created ? 201 : 200);
    }

    /** An order of another branch looks like it does not exist. */
    private function own(Branch $branch, PurchaseOrder $order): void
    {
        abort_unless($order->branch_id === $branch->id, 404);
    }

    private function present(PurchaseOrder $order): PurchaseOrderResource
    {
        return new PurchaseOrderResource($order->refresh()->load([...self::RELATIONS, 'receipts.receiver', 'payments.payer']));
    }
}
