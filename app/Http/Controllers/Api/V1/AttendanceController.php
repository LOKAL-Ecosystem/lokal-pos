<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use App\Domain\Workforce\Actions\AttendanceWorkflow;
use App\Domain\Workforce\Models\EmployeeAttendance;
use App\Domain\Workforce\Models\Shift;
use App\Http\Controllers\Concerns\ReadsDateRange;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AttendanceCorrectionRequest;
use App\Http\Resources\AttendanceResource;
use App\Http\Resources\ShiftResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Clocking in and out at a branch, and the records it leaves. */
class AttendanceController extends Controller
{
    use ReadsDateRange;

    private const RELATIONS = ['employee', 'shift'];

    public function index(Request $request, Branch $branch): AnonymousResourceCollection
    {
        abort_unless(Gate::any([Permission::ShiftsManage->value, Permission::AttendanceClock->value]), 403);
        [$from, $to] = $this->dayRange($request, $branch, past: true);
        $user = $this->actor($request);
        $manages = $user->can(Permission::ShiftsManage->value);

        return AttendanceResource::collection(EmployeeAttendance::query()
            ->where('branch_id', $branch->id)
            ->where('clock_in_at', '>=', $from)
            ->where('clock_in_at', '<', $to)
            ->when(! $manages, fn ($query) => $query->where('employee_id', (int) $user->employee()->value('id')))
            ->when($manages && $request->filled('employee_id'), fn ($query) => $query->where('employee_id', $request->integer('employee_id')))
            ->with(self::RELATIONS)
            ->orderByDesc('clock_in_at')
            ->get());
    }

    /** What the signed-in person sees on the clock screen. */
    public function mine(Request $request, Branch $branch): JsonResponse
    {
        Gate::authorize(Permission::AttendanceClock->value);
        $employee = $this->employee($request, $branch);
        $open = EmployeeAttendance::query()->with(self::RELATIONS)->where('employee_id', $employee->id)->whereNull('clock_out_at')->first();
        $now = CarbonImmutable::now();

        return response()->json([
            'now' => $now->toIso8601String(),
            'open' => $open ? [...(new AttendanceResource($open))->resolve($request), 'here' => $open->branch_id === $branch->id] : null,
            'shifts' => ShiftResource::collection(Shift::query()
                ->where('employee_id', $employee->id)
                ->where('branch_id', $branch->id)
                ->where('ends_at', '>', $now)
                ->where('starts_at', '<', $now->addDays(7))
                ->with('employee')
                ->orderBy('starts_at')
                ->get())->resolve($request),
        ]);
    }

    public function clockIn(Request $request, Branch $branch, AttendanceWorkflow $workflow): JsonResponse
    {
        Gate::authorize(Permission::AttendanceClock->value);
        $attendance = $workflow->clockIn($branch, $this->employee($request, $branch));

        return (new AttendanceResource($attendance->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function clockOut(Request $request, Branch $branch, AttendanceWorkflow $workflow): JsonResponse
    {
        Gate::authorize(Permission::AttendanceClock->value);

        return (new AttendanceResource($workflow->clockOut($branch, $this->employee($request, $branch))->load(self::RELATIONS)))->response();
    }

    public function correct(AttendanceCorrectionRequest $request, Branch $branch, EmployeeAttendance $attendance, AttendanceWorkflow $workflow): JsonResponse
    {
        abort_unless($attendance->branch_id === $branch->id, 404);
        [$in, $out] = $request->moments($branch);

        return (new AttendanceResource($workflow->correct($attendance, $this->actor($request), $in, $out, $request->string('reason')->toString())->load(self::RELATIONS)))->response();
    }

    /** The signed-in person's employee record, which must work at this branch. */
    private function employee(Request $request, Branch $branch): Employee
    {
        $employee = $this->actor($request)->employee;
        abort_unless($employee !== null && $employee->branches()->whereKey($branch->id)->exists(), 403, 'Akun ini tidak terdaftar sebagai karyawan cabang ini.');

        return $employee;
    }
}
