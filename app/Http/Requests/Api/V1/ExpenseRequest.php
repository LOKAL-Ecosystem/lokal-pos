<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ExpensesManage->value);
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
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')
                ->where('organization_id', $this->user()?->getAttribute('organization_id'))
                ->where('is_active', true)
                ->whereNull('deleted_at')],
            'expense_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow', 'after:'.now()->subYear()->toDateString()],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999'],
            'description' => ['required', 'string', 'max:255'],
            'payee' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => [Rule::requiredIf($this->isMethod('POST')), 'nullable', 'string', 'max:64'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'expense_category_id' => 'kategori',
            'expense_date' => 'tanggal',
            'amount' => 'jumlah',
            'description' => 'keterangan',
            'payee' => 'penerima',
        ];
    }

    /** @return array{expense_category_id: int, expense_date: string, amount: string, description: string, payee: string|null} */
    public function expense(): array
    {
        return [
            'expense_category_id' => $this->integer('expense_category_id'),
            'expense_date' => $this->string('expense_date')->toString(),
            'amount' => (string) $this->input('amount'),
            'description' => trim($this->string('description')->toString()),
            'payee' => $this->filled('payee') ? trim($this->string('payee')->toString()) : null,
        ];
    }
}
