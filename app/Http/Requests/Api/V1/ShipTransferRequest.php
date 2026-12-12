<?php

namespace App\Http\Requests\Api\V1;

class ShipTransferRequest extends TransferLinesRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->lineRules(['required', 'numeric', 'min:0']),
            // Left out, everything asked for is sent.
            'items' => ['nullable', 'array', 'min:1', 'max:100'],
        ];
    }
}
