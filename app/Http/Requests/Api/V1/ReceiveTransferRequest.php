<?php

namespace App\Http\Requests\Api\V1;

class ReceiveTransferRequest extends TransferLinesRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->lineRules(['required', 'numeric', 'min:0']),
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
