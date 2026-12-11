<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Workforce\Models\CashMovement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CashMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::CashOperate->value);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([CashMovement::PAY_IN, CashMovement::PAY_OUT])],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
            'reason' => ['required', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ];
    }
}
