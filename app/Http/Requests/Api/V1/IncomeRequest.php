<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IncomeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::IncomeManage->value);
    }

    protected function prepareForValidation(): void
    {
        if ($this->isMethod('POST')) {
            $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'income_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow', 'after:'.now()->subYear()->toDateString()],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999'],
            'description' => ['required', 'string', 'max:255'],
            'payer' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => [Rule::requiredIf($this->isMethod('POST')), 'nullable', 'string', 'max:64'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['income_date' => 'tanggal', 'amount' => 'jumlah', 'description' => 'keterangan', 'payer' => 'pemberi'];
    }

    /** @return array{income_date: string, amount: string, description: string, payer: string|null} */
    public function income(): array
    {
        return [
            'income_date' => $this->string('income_date')->toString(),
            'amount' => (string) $this->input('amount'),
            'description' => trim($this->string('description')->toString()),
            'payer' => $this->filled('payer') ? trim($this->string('payer')->toString()) : null,
        ];
    }
}
