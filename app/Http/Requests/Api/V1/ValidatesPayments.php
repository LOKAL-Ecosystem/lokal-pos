<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Sales\Enums\PaymentMethod;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesPayments
{
    /**
     * @param  list<string>  $list  rules for the list itself
     * @return array<string, mixed>
     */
    protected function paymentRules(array $list): array
    {
        return [
            'payments' => $list,
            'payments.*.method' => ['required', Rule::enum(PaymentMethod::class)],
            // Cash settles whatever the others leave, so it has no amount of its own.
            'payments.*.amount' => ['required_unless:payments.*.method,cash', 'prohibited_if:payments.*.method,cash', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999'],
            'payments.*.tendered' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,999999999999'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $methods = array_column((array) $this->input('payments', []), 'method');

            if (count(array_keys($methods, PaymentMethod::Cash->value, true)) > 1) {
                $validator->errors()->add('payments', 'Tunai cukup dicatat satu kali.');
            }
        }];
    }
}
