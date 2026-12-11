<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class PaymentRequest extends FormRequest
{
    use ValidatesPayments;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::SalesOperate->value);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->paymentRules(['required', 'array', 'min:1', 'max:5']),
            // The total on the bill the cashier is looking at.
            'expected_total' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ];
    }
}
