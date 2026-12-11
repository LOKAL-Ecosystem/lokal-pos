<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

class SaveEmployee
{
    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>|null  $branchIds  null leaves assignments unchanged
     */
    public function __invoke(Employee $employee, array $data, ?array $branchIds = null): Employee
    {
        return DB::transaction(function () use ($employee, $data, $branchIds): Employee {
            $employee->fill($data);
            $current = $employee->exists ? $employee->branches()->pluck('branches.id')->all() : [];
            $final = $branchIds ?? $current;
            Audit::save($employee, 'employee', count($final) === 1 ? (int) $final[0] : null);

            // The account shows the same name as the staff profile.
            $employee->user?->update(['name' => $employee->name]);

            if ($branchIds !== null) {
                $this->assignBranches($employee, $current, $branchIds);
            }

            return $employee->load('branches', 'user.roles');
        });
    }

    /**
     * @param  array<int, mixed>  $before
     * @param  list<int>  $branchIds
     */
    private function assignBranches(Employee $employee, array $before, array $branchIds): void
    {
        $changes = $employee->branches()->sync($branchIds);
        $changed = [...$changes['attached'], ...$changes['detached']];

        // A manager who leaves a branch no longer manages it.
        Branch::query()
            ->where('manager_employee_id', $employee->id)
            ->whereIn('id', $changes['detached'])
            ->update(['manager_employee_id' => null]);

        // Logged once per affected branch, so each branch sees its own history.
        foreach ($changed as $branchId) {
            Audit::record('employee.branches_changed', $employee, ['branch_ids' => $before], ['branch_ids' => $branchIds], (int) $branchId);
        }
    }
}
