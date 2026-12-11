<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return (bool) ($employee instanceof Employee
            ? $this->user()?->can('update', $employee)
            : $this->user()?->can('create', Employee::class));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User $actor */
        $actor = $this->user();
        $employee = $this->route('employee');
        $existing = $employee instanceof Employee ? $employee : null;
        $required = $existing === null ? 'required' : 'sometimes';

        $rules = [
            'name' => [$required, 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:30',
                Rule::unique('employees', 'code')->where('organization_id', $actor->organization_id)->ignore($existing?->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'hired_at' => ['nullable', 'date_format:Y-m-d'],
        ];

        // Branches of an existing employee change through their own endpoint.
        if ($existing === null) {
            // Without a branch a non-owner could never see the record again.
            $rules['branch_ids'] = $actor->isOwner() ? ['sometimes', 'array'] : ['required', 'array', 'min:1'];
            $rules['branch_ids.*'] = ['integer', 'distinct', Rule::in($actor->accessibleBranchIds())];
        }

        return $rules;
    }
}
