<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Inventory\Actions\OpnameWorkflow;
use App\Domain\Inventory\Enums\OpnameStatus;
use App\Domain\Inventory\Models\StockOpname;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StockOpnameCountRequest;
use App\Http\Resources\StockOpnameResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class StockOpnameController extends Controller
{
    public function index(Request $request, Branch $branch): AnonymousResourceCollection
    {
        Gate::authorize(Permission::InventoryView->value);

        return StockOpnameResource::collection(
            StockOpname::query()->where('branch_id', $branch->id)->with('starter', 'approver')->withCount('items')->latest('id')->paginate($this->perPage($request)),
        );
    }

    public function store(Request $request, Branch $branch, OpnameWorkflow $workflow): StockOpnameResource
    {
        Gate::authorize(Permission::InventoryManage->value);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:255']])['note'] ?? null;

        return $this->present($request, $workflow->start($branch, $this->actor($request), $note));
    }

    public function show(Request $request, Branch $branch, StockOpname $stockOpname): StockOpnameResource
    {
        Gate::authorize(Permission::InventoryView->value);
        $this->ensureBelongs($branch, $stockOpname);

        return $this->present($request, $stockOpname);
    }

    public function items(StockOpnameCountRequest $request, Branch $branch, StockOpname $stockOpname, OpnameWorkflow $workflow): StockOpnameResource
    {
        $this->ensureBelongs($branch, $stockOpname);
        $workflow->count($stockOpname, $request->counts());

        return $this->present($request, $stockOpname->refresh());
    }

    public function submit(Request $request, Branch $branch, StockOpname $stockOpname, OpnameWorkflow $workflow): StockOpnameResource
    {
        Gate::authorize(Permission::InventoryManage->value);
        $this->ensureBelongs($branch, $stockOpname);
        $workflow->submit($stockOpname, $this->actor($request));

        return $this->present($request, $stockOpname->refresh());
    }

    public function approve(Request $request, Branch $branch, StockOpname $stockOpname, OpnameWorkflow $workflow): StockOpnameResource
    {
        Gate::authorize(Permission::InventoryApprove->value);
        $this->ensureBelongs($branch, $stockOpname);
        $workflow->approve($branch, $stockOpname, $this->actor($request));

        return $this->present($request, $stockOpname->refresh());
    }

    public function cancel(Request $request, Branch $branch, StockOpname $stockOpname, OpnameWorkflow $workflow): StockOpnameResource
    {
        Gate::authorize(Permission::InventoryManage->value);
        $this->ensureBelongs($branch, $stockOpname);
        $workflow->cancel($stockOpname, $this->actor($request));

        return $this->present($request, $stockOpname->refresh());
    }

    private function ensureBelongs(Branch $branch, StockOpname $opname): void
    {
        abort_unless($opname->branch_id === $branch->id, 404);
    }

    private function present(Request $request, StockOpname $opname): StockOpnameResource
    {
        $user = $this->actor($request);
        $manage = $user->can(Permission::InventoryManage->value);

        return (new StockOpnameResource($opname->load('items.ingredient', 'starter', 'approver')))->additional(['can' => [
            'count' => $manage && $opname->status === OpnameStatus::Counting,
            'cancel' => $manage && in_array($opname->status, OpnameStatus::open(), true),
            'approve' => $opname->status === OpnameStatus::Submitted
                && $user->can(Permission::InventoryApprove->value)
                && ($opname->submitted_by !== $user->id || $user->isOwner()),
        ]]);
    }
}
