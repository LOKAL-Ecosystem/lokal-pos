<?php

namespace App\Http\Resources;

use App\Domain\Identity\Models\Branch;
use App\Domain\Workforce\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Shift
 */
class ShiftResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Branch $branch */
        $branch = $request->route('branch');
        $start = $this->starts_at->setTimezone($branch->zone());
        $end = $this->ends_at->setTimezone($branch->zone());

        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'employee' => $this->employee->name,
            // Wall-clock times of the branch, ready to show and to edit.
            'date' => $start->toDateString(),
            'start_time' => $start->format('H:i'),
            'end_time' => $end->format('H:i'),
            'ends_next_day' => $end->toDateString() !== $start->toDateString(),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'note' => $this->note,
        ];
    }
}
