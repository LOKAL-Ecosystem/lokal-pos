<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class ExpenseAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ExpensesManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['file' => 'lampiran'];
    }
}
