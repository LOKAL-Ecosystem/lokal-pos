<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ShiftsManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')
                ->where('organization_id', $this->user()?->getAttribute('organization_id'))
                ->whereNull('deleted_at')],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['employee_id' => 'karyawan', 'date' => 'tanggal', 'start_time' => 'jam mulai', 'end_time' => 'jam selesai'];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $branch = $this->route('branch');
            $works = $branch instanceof Branch && $branch->employees()->whereKey($this->integer('employee_id'))->exists();

            if (! $works) {
                $validator->errors()->add('employee_id', 'Karyawan ini tidak bertugas di cabang ini.');

                return;
            }

            if ($this->input('start_time') === $this->input('end_time')) {
                $validator->errors()->add('end_time', 'Jam selesai harus berbeda dari jam mulai.');
            }
        }];
    }

    /**
     * Wall-clock times in the branch's timezone; a shift that ends earlier than it
     * starts runs past midnight.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public function window(Branch $branch): array
    {
        $zone = $branch->zone();
        $start = CarbonImmutable::parse($this->input('date').' '.$this->input('start_time'), $zone);
        $end = CarbonImmutable::parse($this->input('date').' '.$this->input('end_time'), $zone);

        if ($end->lessThanOrEqualTo($start)) {
            $end = $end->addDay();
        }

        return [$start->utc(), $end->utc()];
    }

    public function employee(): Employee
    {
        return Employee::query()->findOrFail($this->integer('employee_id'));
    }
}
