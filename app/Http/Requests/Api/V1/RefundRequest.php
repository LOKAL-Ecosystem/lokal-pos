<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Sales\Enums\PaymentMethod;
use App\Domain\Sales\Models\Refund;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Anyone who sells may ask; approving is a separate permission.
        return (bool) $this->user()?->can(Permission::SalesOperate->value);
    }

    /** @return array{type: string, reason: string, method: string|null, reference: string|null, items: list<array{order_item_id: int, quantity: int, restock: bool}>} */
    public function reversal(): array
    {
        $items = [];

        foreach ((array) $this->validated('items', []) as $line) {
            $items[] = [
                'order_item_id' => (int) $line['order_item_id'],
                'quantity' => (int) ($line['quantity'] ?? 0),
                'restock' => (bool) ($line['restock'] ?? false),
            ];
        }

        return [
            'type' => $this->string('type')->value(),
            'reason' => $this->string('reason')->value(),
            'method' => $this->string('method')->value() ?: null,
            'reference' => $this->string('reference')->value() ?: null,
            'items' => $items,
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([Refund::VOID, Refund::REFUND])],
            'reason' => ['required', 'string', 'max:255'],
            'method' => ['required_if:type,refund', 'nullable', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
            'items' => ['required_if:type,refund', 'array', 'max:100'],
            'items.*.order_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['sometimes', 'integer', 'between:0,999'],
            'items.*.restock' => ['sometimes', 'boolean'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ];
    }
}
