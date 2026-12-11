<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Models\Branch;
use Illuminate\Validation\Rule;

class OrderRequest extends CartRequest
{
    use ValidatesPayments;

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $branch = $this->route('branch');

        return [
            ...parent::rules(),
            'uuid' => ['required', 'uuid'],
            'dining_table_id' => ['nullable', 'prohibited_unless:type,dine_in', 'integer', Rule::exists('dining_tables', 'id')
                ->where('branch_id', $branch instanceof Branch ? $branch->id : null)
                ->where('is_active', true)],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
            // The total the customer was shown, before cash rounding.
            'expected_total' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            // Left out for an open bill.
            ...$this->paymentRules(['sometimes', 'array', 'max:5']),
            'idempotency_key' => ['required', 'string', 'max:64'],
        ];
    }
}
