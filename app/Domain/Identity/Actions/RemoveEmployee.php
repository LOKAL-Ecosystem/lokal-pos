<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** Soft delete: history keeps pointing at the employee. */
class RemoveEmployee
{
    public function __construct(private SetAccountStatus $setAccountStatus) {}

    public function __invoke(Employee $employee): void
    {
        DB::transaction(function () use ($employee): void {
            $branchId = $employee->soleBranchId();

            if ($employee->user !== null) {
                ($this->setAccountStatus)($employee->user, false);
            }

            Branch::query()->where('manager_employee_id', $employee->id)->update(['manager_employee_id' => null]);
            $employee->delete();

            Audit::record('employee.deleted', $employee, branchId: $branchId);
        });
    }
}
