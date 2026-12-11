<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Inventory\Actions\AdjustmentWorkflow;
use App\Domain\Inventory\Enums\AdjustmentStatus;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StockAdjustmentRequest;
use App\Http\Resources\StockAdjustmentResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class StockAdjustmentController extends Controller
{
    private const RELATIONS = ['items.ingredient', 'requester', 'decider'];

    public function index(Request $request, Branch $branch): AnonymousResourceCollection
    {
        Gate::authorize(Permission::InventoryView->value);

        return StockAdjustmentResource::collection(
            StockAdjustment::query()->where('branch_id', $branch->id)->with(self::RELATIONS)->latest('id')->paginate($this->perPage($request)),
        );
    }

    public function store(StockAdjustmentRequest $request, Branch $branch, AdjustmentWorkflow $workflow): StockAdjustmentResource
    {
        $adjustment = $workflow->request($branch, $this->actor($request), (string) $request->validated('reason'), $request->lines());

        return new StockAdjustmentResource($adjustment->load(self::RELATIONS));
    }

    public function show(Request $request, Branch $branch, StockAdjustment $stockAdjustment): StockAdjustmentResource
    {
        Gate::authorize(Permission::InventoryView->value);
        $this->ensureBelongs($branch, $stockAdjustment);

        return $this->present($request, $stockAdjustment);
    }

    public function approve(Request $request, Branch $branch, StockAdjustment $stockAdjustment, AdjustmentWorkflow $workflow): StockAdjustmentResource
    {
        Gate::authorize(Permission::InventoryApprove->value);
        $this->ensureBelongs($branch, $stockAdjustment);
        $workflow->approve($branch, $stockAdjustment, $this->actor($request));

        return $this->present($request, $stockAdjustment->refresh());
    }

    public function reject(Request $request, Branch $branch, StockAdjustment $stockAdjustment, AdjustmentWorkflow $workflow): StockAdjustmentResource
    {
        Gate::authorize(Permission::InventoryApprove->value);
        $this->ensureBelongs($branch, $stockAdjustment);
        $note = $request->validate(['note' => ['required', 'string', 'max:255']])['note'];
        $workflow->reject($stockAdjustment, $this->actor($request), $note);

        return $this->present($request, $stockAdjustment->refresh());
    }

    private function ensureBelongs(Branch $branch, StockAdjustment $adjustment): void
    {
        abort_unless($adjustment->branch_id === $branch->id, 404);
    }

    private function present(Request $request, StockAdjustment $adjustment): StockAdjustmentResource
    {
        $user = $this->actor($request);
        $pending = $adjustment->status === AdjustmentStatus::Pending;
        $mayDecide = $pending && $user->can(Permission::InventoryApprove->value);

        return (new StockAdjustmentResource($adjustment->load(self::RELATIONS)))->additional(['can' => [
            'approve' => $mayDecide && ($adjustment->requested_by !== $user->id || $user->isOwner()),
            // Withdrawing one's own request is harmless.
            'reject' => $mayDecide,
        ]]);
    }
}
