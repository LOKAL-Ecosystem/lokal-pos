<?php

namespace App\Domain\Workforce\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Workforce\Models\EmployeeAttendance;
use App\Domain\Workforce\Models\Shift;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Clocking in and out. Each step locks the employee first, so a double tap or a
 * second device cannot open two records or close one twice.
 */
class AttendanceWorkflow
{
    /** A shift counts for a clock-in up to this long before it starts. */
    private const EARLY_WINDOW_HOURS = 2;

    public function clockIn(Branch $branch, Employee $employee): EmployeeAttendance
    {
        return DB::transaction(function () use ($branch, $employee): EmployeeAttendance {
            Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $open = EmployeeAttendance::query()->where('employee_id', $employee->id)->whereNull('clock_out_at')->first();

            abort_if($open !== null, 409, 'Anda sudah absen masuk. Absen pulang dulu, atau minta manajer mengoreksinya.');

            $now = CarbonImmutable::now();
            $shift = Shift::query()
                ->where('employee_id', $employee->id)
                ->where('branch_id', $branch->id)
                ->where('starts_at', '<=', $now->addHours(self::EARLY_WINDOW_HOURS))
                ->where('ends_at', '>', $now)
                ->orderBy('starts_at')
                ->first();

            return EmployeeAttendance::query()->create([
                'organization_id' => $branch->organization_id,
                'branch_id' => $branch->id,
                'employee_id' => $employee->id,
                'shift_id' => $shift?->id,
                'clock_in_at' => $now,
                'late_minutes' => $shift ? $this->minutesAfter($shift->starts_at, $now) : 0,
            ]);
        }, attempts: 3);
    }

    public function clockOut(Branch $branch, Employee $employee): EmployeeAttendance
    {
        return DB::transaction(function () use ($branch, $employee): EmployeeAttendance {
            Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $open = EmployeeAttendance::query()->with('shift')->where('employee_id', $employee->id)->whereNull('clock_out_at')->first();

            abort_if($open === null, 409, 'Anda belum absen masuk.');
            abort_unless($open->branch_id === $branch->id, 409, 'Absen masuk Anda tercatat di cabang lain. Absen pulang di sana.');

            $now = CarbonImmutable::now();
            $open->update([
                'clock_out_at' => $now,
                'overtime_minutes' => $open->shift ? $this->minutesAfter($open->shift->ends_at, $now) : 0,
            ]);

            return $open;
        }, attempts: 3);
    }

    public function correct(EmployeeAttendance $attendance, User $actor, CarbonImmutable $in, ?CarbonImmutable $out, string $reason): EmployeeAttendance
    {
        return DB::transaction(function () use ($attendance, $actor, $in, $out, $reason): EmployeeAttendance {
            Employee::query()->lockForUpdate()->findOrFail($attendance->employee_id);
            $locked = EmployeeAttendance::query()->with('shift')->findOrFail($attendance->id);
            $before = ['clock_in_at' => $locked->clock_in_at->toIso8601String(), 'clock_out_at' => $locked->clock_out_at?->toIso8601String()];

            // Only the first correction remembers what the person really pressed.
            $locked->update([
                'original_clock_in_at' => $locked->original_clock_in_at ?? $locked->clock_in_at,
                'original_clock_out_at' => $locked->corrected_at === null ? $locked->clock_out_at : $locked->original_clock_out_at,
                'clock_in_at' => $in,
                'clock_out_at' => $out,
                'late_minutes' => $locked->shift ? $this->minutesAfter($locked->shift->starts_at, $in) : 0,
                'overtime_minutes' => $locked->shift && $out ? $this->minutesAfter($locked->shift->ends_at, $out) : 0,
                'correction_reason' => $reason,
                'corrected_by' => $actor->id,
                'corrected_at' => CarbonImmutable::now(),
            ]);
            Audit::record('attendance.corrected', $locked, $before, ['clock_in_at' => $in->toIso8601String(), 'clock_out_at' => $out?->toIso8601String(), 'reason' => $reason], $locked->branch_id, $actor);

            return $locked;
        }, attempts: 3);
    }

    /** Whole minutes by which $moment is after $limit; zero when it is not. */
    private function minutesAfter(CarbonImmutable $limit, CarbonImmutable $moment): int
    {
        return $moment->greaterThan($limit) ? (int) floor($limit->diffInSeconds($moment) / 60) : 0;
    }
}
