<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;

class ReceiveGoodsRequest extends TransferLinesRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::PurchasingManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->lineRules(['required', 'numeric', 'min:0']),
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }
}
