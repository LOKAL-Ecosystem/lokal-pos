<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Sales\Models\DiningTable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DiningTableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::SalesManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $branch = $this->route('branch');
        $table = $this->route('table');

        return [
            'name' => ['required', 'string', 'max:40', Rule::unique('dining_tables', 'name')
                ->where('branch_id', $branch instanceof Branch ? $branch->id : null)
                ->ignore($table instanceof DiningTable ? $table->id : null)],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
