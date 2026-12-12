<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Finance\Models\ExpenseCategory;
use App\Domain\Identity\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::CatalogManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $category = $this->route('expenseCategory');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('expense_categories', 'name')
                ->where('organization_id', $this->user()?->getAttribute('organization_id'))
                ->whereNull('deleted_at')
                ->ignore($category instanceof ExpenseCategory ? $category->id : null)],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
