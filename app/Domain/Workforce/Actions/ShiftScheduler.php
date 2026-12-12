<?php

namespace App\Domain\Workforce\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Workforce\Models\Shift;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Plans who works when. One person cannot be in two shifts at once. */
class ShiftScheduler
{
    public function save(Branch $branch, User $actor, ?Shift $shift, Employee $employee, CarbonImmutable $starts, CarbonImmutable $ends, ?string $note): Shift
    {
        return DB::transaction(function () use ($branch, $actor, $shift, $employee, $starts, $ends, $note): Shift {
            // Serialises planning for one person, so two managers cannot both slip in an overlap.
            Employee::query()->lockForUpdate()->findOrFail($employee->id);

            $overlaps = Shift::query()
                ->where('employee_id', $employee->id)
                ->where('starts_at', '<', $ends)
                ->where('ends_at', '>', $starts)
                ->when($shift !== null, fn ($query) => $query->whereKeyNot($shift?->id))
                ->exists();

            if ($overlaps) {
                throw ValidationException::withMessages(['start_time' => "{$employee->name} sudah punya shift di jam itu."]);
            }

            $target = $shift ?? new Shift([
                'organization_id' => $branch->organization_id,
                'branch_id' => $branch->id,
                'created_by' => $actor->id,
            ]);
            $target->fill(['employee_id' => $employee->id, 'starts_at' => $starts, 'ends_at' => $ends, 'note' => $note]);
            Audit::save($target, 'shift', $branch->id);

            return $target;
        }, attempts: 3);
    }

    public function delete(Shift $shift, User $actor): void
    {
        DB::transaction(function () use ($shift, $actor): void {
            Audit::record('shift.deleted', $shift, ['employee_id' => $shift->employee_id, 'starts_at' => $shift->starts_at->toIso8601String()], [], $shift->branch_id, $actor);
            $shift->delete();
        });
    }
}
