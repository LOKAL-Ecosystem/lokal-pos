<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Actions\RemoveEmployee;
use App\Domain\Identity\Actions\SaveEmployee;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\EmployeeBranchesRequest;
use App\Http\Requests\Api\V1\EmployeeRequest;
use App\Http\Resources\EmployeeResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class EmployeeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Employee::class);
        $search = $request->string('search')->trim()->value();
        $branchId = $request->integer('branch_id');

        return EmployeeResource::collection(
            Employee::query()
                ->visibleTo($this->actor($request))
                ->with('branches', 'user.roles')
                ->when($search !== '', fn ($query) => $query->whereAny(['name', 'code'], 'like', "%{$search}%"))
                ->when($branchId > 0, fn ($query) => $query->whereRelation('branches', 'branches.id', $branchId))
                ->orderBy('name')
                ->paginate($this->perPage($request)),
        );
    }

    public function store(EmployeeRequest $request, SaveEmployee $save): EmployeeResource
    {
        $employee = new Employee;
        $employee->organization_id = $this->actor($request)->organization_id;

        return new EmployeeResource($save(
            $employee,
            $request->safe()->except('branch_ids'),
            $this->branchIds($request->validated('branch_ids', [])),
        ));
    }

    public function show(Request $request, Employee $employee): EmployeeResource
    {
        Gate::authorize('view', $employee);
        $actor = $this->actor($request);
        $employee->load('branches', 'user.roles');

        // What the screen may offer; every action is still authorized itself.
        return (new EmployeeResource($employee))->additional(['can' => [
            'update' => $actor->can('update', $employee),
            'delete' => $actor->can('delete', $employee),
            'manage_account' => $employee->user === null
                ? $actor->can('create', User::class) && $actor->coversBranchesOf($employee)
                : $actor->can('update', $employee->user),
        ]]);
    }

    public function update(EmployeeRequest $request, Employee $employee, SaveEmployee $save): EmployeeResource
    {
        return new EmployeeResource($save($employee, $request->validated()));
    }

    public function branches(EmployeeBranchesRequest $request, Employee $employee, SaveEmployee $save): EmployeeResource
    {
        return new EmployeeResource($save($employee, [], $this->branchIds($request->validated('branch_ids'))));
    }

    public function destroy(Employee $employee, RemoveEmployee $remove): Response
    {
        Gate::authorize('delete', $employee);
        $remove($employee);

        return response()->noContent();
    }

    /** @return list<int> */
    private function branchIds(mixed $ids): array
    {
        return array_values(array_map(intval(...), (array) $ids));
    }
}
