<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    /** Anyone on the floor may register a customer; changing one is for managers. */
    public function authorize(): bool
    {
        $permission = $this->route('customer') instanceof Customer ? Permission::CustomersManage : Permission::CustomersOperate;

        return (bool) $this->user()?->can($permission->value);
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        // Spaces and dashes are how people write it, not part of the number.
        if (is_string($phone)) {
            $this->merge(['phone' => preg_replace('/[\s\-().]+/', '', $phone) ?: null]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'regex:/^\+?\d{6,20}$/', Rule::unique('customers', 'phone')
                ->where('organization_id', $this->user()?->getAttribute('organization_id'))
                ->whereNull('deleted_at')
                ->ignore($customer instanceof Customer ? $customer->id : null)],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => [$customer instanceof Customer ? 'required' : 'sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['phone.regex' => 'Nomor telepon hanya berisi angka (boleh diawali +), 6 sampai 20 digit.'];
    }
}
