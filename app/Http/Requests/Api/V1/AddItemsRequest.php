<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Support\Arr;

/** More lines for an order that already has a type and a discount. */
class AddItemsRequest extends CartRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...Arr::except(parent::rules(), ['type', 'discount', 'discount.type', 'discount.value']),
            'idempotency_key' => ['required', 'string', 'max:64'],
        ];
    }
}
