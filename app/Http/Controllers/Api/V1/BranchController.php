<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Actions\SaveBranch;
use App\Domain\Identity\Models\Branch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BranchRequest;
use App\Http\Resources\BranchResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BranchController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $request->string('search')->trim()->value();

        return BranchResource::collection(
            Branch::query()
                ->visibleTo($this->actor($request))
                ->with('manager')
                ->when($search !== '', fn ($query) => $query->whereAny(['name', 'code'], 'like', "%{$search}%"))
                ->orderBy('name')
                ->paginate($this->perPage($request)),
        );
    }

    public function store(BranchRequest $request, SaveBranch $save): BranchResource
    {
        $branch = new Branch;
        $branch->organization_id = $this->actor($request)->organization_id;

        return new BranchResource($save($branch, $request->validated()));
    }

    public function show(Request $request, Branch $branch): BranchResource
    {
        $actor = $this->actor($request);

        return (new BranchResource($branch))->additional(['can' => [
            'update' => $actor->can('update', $branch),
            'change_status' => $actor->can('update', $branch) && $actor->can('create', Branch::class),
        ]]);
    }

    public function update(BranchRequest $request, Branch $branch, SaveBranch $save): BranchResource
    {
        return new BranchResource($save($branch, $request->validated()));
    }
}
