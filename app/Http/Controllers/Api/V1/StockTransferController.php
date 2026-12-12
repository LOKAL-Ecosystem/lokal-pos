<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Inventory\Actions\TransferWorkflow;
use App\Domain\Inventory\Enums\TransferStatus;
use App\Domain\Inventory\Models\StockTransfer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReceiveTransferRequest;
use App\Http\Requests\Api\V1\ShipTransferRequest;
use App\Http\Requests\Api\V1\StockTransferRequest;
use App\Http\Resources\StockTransferResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Routes are under the branch whose screen it is. The receiving branch asks and
 * receives; the sending branch approves, rejects and ships.
 */
class StockTransferController extends Controller
{
    private const RELATIONS = ['from', 'to', 'requester', 'items.ingredient'];

    public function index(Request $request, Branch $branch): AnonymousResourceCollection
    {
        Gate::authorize(Permission::InventoryView->value);

        return StockTransferResource::collection(StockTransfer::query()
            ->where(fn ($query) => $query->where('from_branch_id', $branch->id)->orWhere('to_branch_id', $branch->id))
            ->with(self::RELATIONS)
            ->latest('id')
            ->paginate($this->perPage($request)));
    }

    /** Branches this one may ask for stock. */
    public function sources(Branch $branch): JsonResponse
    {
        Gate::authorize(Permission::InventoryManage->value);

        return response()->json(['data' => Branch::query()
            ->where('organization_id', $branch->organization_id)
            ->where('is_active', true)
            ->whereKeyNot($branch->id)
            ->orderBy('name')
            ->get(['id', 'name'])]);
    }

    public function store(StockTransferRequest $request, Branch $branch, TransferWorkflow $workflow): JsonResponse
    {
        $from = Branch::query()->findOrFail($request->integer('from_branch_id'));
        $transfer = $workflow->request($branch, $from, $this->actor($request), $request->input('note'), $request->lines());

        return $this->present($request, $transfer)->response()->setStatusCode(201);
    }

    public function show(Request $request, Branch $branch, StockTransfer $stockTransfer): JsonResponse
    {
        Gate::authorize(Permission::InventoryView->value);
        abort_unless($this->involves($branch, $stockTransfer), 404);

        return $this->present($request, $stockTransfer)->response();
    }

    public function approve(Request $request, Branch $branch, StockTransfer $stockTransfer, TransferWorkflow $workflow): JsonResponse
    {
        $this->asSender($branch, $stockTransfer, Permission::InventoryApprove);

        return $this->present($request, $workflow->approve($stockTransfer, $this->actor($request)))->response();
    }

    public function reject(Request $request, Branch $branch, StockTransfer $stockTransfer, TransferWorkflow $workflow): JsonResponse
    {
        $this->asSender($branch, $stockTransfer, Permission::InventoryApprove);
        $note = $request->validate(['note' => ['required', 'string', 'max:255']])['note'];

        return $this->present($request, $workflow->reject($stockTransfer, $this->actor($request), $note))->response();
    }

    public function ship(ShipTransferRequest $request, Branch $branch, StockTransfer $stockTransfer, TransferWorkflow $workflow): JsonResponse
    {
        abort_unless($stockTransfer->from_branch_id === $branch->id, 404);
        $quantities = $request->has('items') ? $request->quantities() : null;

        return $this->present($request, $workflow->ship($stockTransfer, $branch, $this->actor($request), $quantities))->response();
    }

    public function receive(ReceiveTransferRequest $request, Branch $branch, StockTransfer $stockTransfer, TransferWorkflow $workflow): JsonResponse
    {
        abort_unless($stockTransfer->to_branch_id === $branch->id, 404);

        return $this->present($request, $workflow->receive(
            $stockTransfer,
            $branch,
            $this->actor($request),
            $request->quantities(),
            $request->input('note'),
        ))->response();
    }

    private function involves(Branch $branch, StockTransfer $transfer): bool
    {
        return in_array($branch->id, [$transfer->from_branch_id, $transfer->to_branch_id], true);
    }

    private function asSender(Branch $branch, StockTransfer $transfer, Permission $permission): void
    {
        Gate::authorize($permission->value);
        abort_unless($transfer->from_branch_id === $branch->id, 404);
    }

    private function present(Request $request, StockTransfer $transfer): StockTransferResource
    {
        $user = $this->actor($request);
        /** @var Branch $branch */
        $branch = $request->route('branch');
        $sender = $transfer->from_branch_id === $branch->id;
        $pending = $transfer->status === TransferStatus::Pending;

        return (new StockTransferResource($transfer->refresh()->load(self::RELATIONS)))->additional(['can' => [
            'approve' => $sender && $pending && $user->can(Permission::InventoryApprove->value)
                && ($transfer->requested_by !== $user->id || $user->isOwner()),
            'reject' => $sender && $pending && $user->can(Permission::InventoryApprove->value),
            'ship' => $sender && $transfer->status === TransferStatus::Approved && $user->can(Permission::InventoryManage->value),
            'receive' => ! $sender && $transfer->status === TransferStatus::Shipped && $user->can(Permission::InventoryManage->value),
        ]]);
    }
}
