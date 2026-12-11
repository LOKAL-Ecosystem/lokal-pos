<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Workforce\Models\CashRegister;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CashRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::CashManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $branch = $this->route('branch');
        $register = $this->route('cashRegister');

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('cash_registers', 'name')
                ->where('branch_id', $branch instanceof Branch ? $branch->id : null)
                ->ignore($register instanceof CashRegister ? $register->id : null)],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
