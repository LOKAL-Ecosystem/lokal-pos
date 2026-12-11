<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class RemoveItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Taking served items off a bill is not for the person holding the money.
        return (bool) $this->user()?->can(Permission::SalesManage->value);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'between:1,999'],
            'reason' => ['required', 'string', 'max:255'],
            'wasted' => ['required', 'boolean'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ];
    }
}
