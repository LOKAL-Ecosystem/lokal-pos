<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class BranchVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The branch binding already limits this to branches the user can access.
        return (bool) $this->user()?->can(Permission::CatalogBranchPricing->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'price' => ['present', 'nullable', 'numeric', 'decimal:0,2', 'between:0,999999999'],
            'is_available' => ['required', 'boolean'],
        ];
    }
}
