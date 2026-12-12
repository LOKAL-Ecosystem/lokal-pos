<?php

namespace App\Http\Resources;

use App\Domain\Identity\Models\Branch;
use App\Domain\Workforce\Models\EmployeeAttendance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmployeeAttendance
 */
class AttendanceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Branch $branch */
        $branch = $request->route('branch');
        $zone = $branch->zone();
        $in = $this->clock_in_at->setTimezone($zone);
        $out = $this->clock_out_at?->setTimezone($zone);

        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'employee' => $this->employee->name,
            'date' => $in->toDateString(),
            'clock_in' => $in->format('H:i'),
            'clock_out' => $out?->format('H:i'),
            // The same instants in the form the correction screen edits.
            'clock_in_local' => $in->format('Y-m-d\TH:i'),
            'clock_out_local' => $out?->format('Y-m-d\TH:i'),
            'clock_in_at' => $this->clock_in_at->toIso8601String(),
            'worked_minutes' => $this->clock_out_at ? (int) floor($this->clock_in_at->diffInSeconds($this->clock_out_at) / 60) : null,
            'late_minutes' => $this->late_minutes,
            'overtime_minutes' => $this->overtime_minutes,
            'shift' => $this->shift ? [
                'start_time' => $this->shift->starts_at->setTimezone($zone)->format('H:i'),
                'end_time' => $this->shift->ends_at->setTimezone($zone)->format('H:i'),
            ] : null,
            'corrected' => $this->corrected_at !== null,
            'correction_reason' => $this->correction_reason,
        ];
    }
}
