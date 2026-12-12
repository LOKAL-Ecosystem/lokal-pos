<?php

namespace App\Domain\Workforce\Models;

use App\Domain\Identity\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $branch_id
 * @property int $employee_id
 * @property int|null $shift_id
 * @property CarbonImmutable $clock_in_at
 * @property CarbonImmutable|null $clock_out_at
 * @property int $late_minutes
 * @property int $overtime_minutes
 * @property CarbonImmutable|null $original_clock_in_at
 * @property CarbonImmutable|null $original_clock_out_at
 * @property string|null $correction_reason
 * @property CarbonImmutable|null $corrected_at
 * @property-read Employee $employee
 * @property-read Shift|null $shift
 */
class EmployeeAttendance extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'clock_in_at' => 'immutable_datetime',
            'clock_out_at' => 'immutable_datetime',
            'original_clock_in_at' => 'immutable_datetime',
            'original_clock_out_at' => 'immutable_datetime',
            'corrected_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
