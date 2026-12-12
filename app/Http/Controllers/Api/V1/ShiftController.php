<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Workforce\Actions\ShiftScheduler;
use App\Domain\Workforce\Models\Shift;
use App\Http\Controllers\Concerns\ReadsDateRange;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ShiftRequest;
use App\Http\Resources\ShiftResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Shifts of one branch. Managers plan them; everyone else sees only their own. */
class ShiftController extends Controller
{
    use ReadsDateRange;

    public function index(Request $request, Branch $branch): AnonymousResourceCollection
    {
        abort_unless(Gate::any([Permission::ShiftsManage->value, Permission::AttendanceClock->value]), 403);
        [$from, $to] = $this->dayRange($request, $branch);
        $user = $this->actor($request);

        return ShiftResource::collection(Shift::query()
            ->where('branch_id', $branch->id)
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<', $to)
            ->when(! $user->can(Permission::ShiftsManage->value), fn ($query) => $query->where('employee_id', (int) $user->employee()->value('id')))
            ->with('employee')
            ->orderBy('starts_at')
            ->get());
    }

    /** Who can be scheduled here. */
    public function staff(Branch $branch): JsonResponse
    {
        Gate::authorize(Permission::ShiftsManage->value);

        return response()->json(['data' => $branch->employees()->orderBy('employees.name')->get(['employees.id', 'employees.name'])]);
    }

    public function store(ShiftRequest $request, Branch $branch, ShiftScheduler $scheduler): JsonResponse
    {
        [$starts, $ends] = $request->window($branch);
        $shift = $scheduler->save($branch, $this->actor($request), null, $request->employee(), $starts, $ends, $request->input('note'));

        return (new ShiftResource($shift->load('employee')))->response()->setStatusCode(201);
    }

    public function update(ShiftRequest $request, Branch $branch, Shift $shift, ShiftScheduler $scheduler): JsonResponse
    {
        abort_unless($shift->branch_id === $branch->id, 404);
        [$starts, $ends] = $request->window($branch);

        return (new ShiftResource($scheduler->save($branch, $this->actor($request), $shift, $request->employee(), $starts, $ends, $request->input('note'))->load('employee')))->response();
    }

    public function destroy(Request $request, Branch $branch, Shift $shift, ShiftScheduler $scheduler): Response
    {
        Gate::authorize(Permission::ShiftsManage->value);
        abort_unless($shift->branch_id === $branch->id, 404);
        $scheduler->delete($shift, $this->actor($request));

        return response()->noContent();
    }
}
