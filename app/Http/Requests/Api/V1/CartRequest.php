<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Sales\Enums\OrderType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What is being bought. Prices are never accepted from the client. */
class CartRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The branch binding already limits this to branches the user can access.
        return (bool) $this->user()?->can(Permission::SalesOperate->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(OrderType::class)],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.variant_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'between:1,999'],
            'items.*.modifier_ids' => ['sometimes', 'array', 'max:20'],
            // Repeats are caught against the menu: "distinct" would compare across lines.
            'items.*.modifier_ids.*' => ['integer'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
            // A member of this business, so that points can be earned and spent.
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')
                ->where('organization_id', $this->user()?->getAttribute('organization_id'))
                ->where('is_active', true)
                ->whereNull('deleted_at')],
            'redeem_points' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            ...$this->discountRules('items.*.discount'),
            ...$this->discountRules('discount'),
        ];
    }

    /** @return array<string, mixed> */
    private function discountRules(string $field): array
    {
        return [
            $field => ['nullable', 'array'],
            "{$field}.type" => ["required_with:{$field}", Rule::in(['percent', 'amount'])],
            "{$field}.value" => ["required_with:{$field}", 'numeric', 'decimal:0,2', 'between:0,999999999'],
        ];
    }
}
