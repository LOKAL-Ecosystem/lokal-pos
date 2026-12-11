<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::CatalogManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $category = $this->route('category');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')
                ->where('organization_id', $this->user()?->getAttribute('organization_id'))
                ->whereNull('deleted_at')
                ->ignore($category instanceof Category ? $category->id : null)],
            'sort_order' => ['sometimes', 'integer', 'between:0,65535'],
        ];
    }
}
