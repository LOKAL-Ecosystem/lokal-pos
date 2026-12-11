<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Catalog\Models\ModifierGroup;
use App\Domain\Identity\Enums\Permission;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModifierGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::CatalogManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $group = $this->route('modifierGroup');
        $own = $group instanceof ModifierGroup ? $group->modifiers()->pluck('id')->all() : [];

        return [
            'name' => ['required', 'string', 'max:100'],
            'min_select' => ['required', 'integer', 'between:0,20', 'lte:max_select', $this->enoughOptions()],
            'max_select' => ['required', 'integer', 'between:1,20'],
            'modifiers' => ['required', 'array', 'min:1', 'max:50'],
            'modifiers.*.id' => ['sometimes', 'integer', 'distinct', Rule::in($own)],
            'modifiers.*.name' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'modifiers.*.price' => ['required', 'numeric', 'decimal:0,2', 'between:0,999999999'],
            'modifiers.*.is_active' => ['required', 'boolean'],
        ];
    }

    /** A required choice must be possible to make. */
    private function enoughOptions(): Closure
    {
        return function (string $attribute, mixed $min, Closure $fail): void {
            $active = collect((array) $this->input('modifiers'))->filter(fn ($m) => (bool) ($m['is_active'] ?? false))->count();

            if ((int) $min > $active) {
                $fail('Pilihan aktif lebih sedikit daripada jumlah minimal.');
            }
        };
    }
}
