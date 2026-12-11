<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BranchRequest extends FormRequest
{
    private const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public function authorize(): bool
    {
        $branch = $this->branch();

        if ($branch === null) {
            return (bool) $this->user()?->can('create', Branch::class);
        }

        // Opening or closing a branch is reserved for those who may create one.
        if ($this->has('is_active') && $this->boolean('is_active') !== $branch->is_active) {
            return $this->user()?->can('update', $branch) && $this->user()->can('create', Branch::class);
        }

        return (bool) $this->user()?->can('update', $branch);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $branch = $this->branch();
        $required = $branch === null ? 'required' : 'sometimes';

        return [
            'code' => [$required, 'string', 'alpha_dash:ascii', 'max:12',
                Rule::unique('branches', 'code')->where('organization_id', $this->user()?->getAttribute('organization_id'))->ignore($branch?->id)],
            'name' => [$required, 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:30'],
            // The manager must already be assigned to this branch.
            'manager_employee_id' => ['nullable', 'integer', Rule::in($branch?->employees()->pluck('employees.id')->all() ?? [])],
            'timezone' => ['nullable', 'timezone:all'],
            'is_active' => ['sometimes', 'boolean'],
            'tax_rate' => ['sometimes', 'numeric', 'between:0,100', 'decimal:0,2'],
            'tax_inclusive' => ['sometimes', 'boolean'],
            'tax_on_service' => ['sometimes', 'boolean'],
            'service_charge_rate' => ['sometimes', 'numeric', 'between:0,100', 'decimal:0,2'],
            'cash_rounding' => ['sometimes', 'integer', Rule::in([0, 50, 100, 500, 1000])],
            'cashier_discount_limit' => ['sometimes', 'numeric', 'between:0,100', 'decimal:0,2'],
            'allow_negative_stock' => ['sometimes', 'boolean'],
            'allow_open_bill' => ['sometimes', 'boolean'],
            'operating_hours' => ['nullable', 'array:'.implode(',', self::DAYS)],
            'operating_hours.*' => ['nullable', 'array:open,close'],
            'operating_hours.*.open' => ['required_with:operating_hours.*.close', 'date_format:H:i'],
            'operating_hours.*.close' => ['required_with:operating_hours.*.open', 'date_format:H:i'],
            'receipt_settings' => ['nullable', 'array:header,footer,paper_width'],
            'receipt_settings.header' => ['nullable', 'string', 'max:500'],
            'receipt_settings.footer' => ['nullable', 'string', 'max:500'],
            'receipt_settings.paper_width' => ['nullable', 'integer', Rule::in([58, 80])],
        ];
    }

    private function branch(): ?Branch
    {
        $branch = $this->route('branch');

        return $branch instanceof Branch ? $branch : null;
    }
}
