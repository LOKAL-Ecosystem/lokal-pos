<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Identity\Enums\Permission;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::CatalogManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $organization = $this->user()?->getAttribute('organization_id');
        $product = $this->route('product');
        $product = $product instanceof Product ? $product : null;
        $own = $product?->variants()->pluck('id')->all() ?? [];
        $money = ['numeric', 'decimal:0,2', 'between:0,999999999'];

        return [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('organization_id', $organization)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:40', Rule::unique('products', 'code')->where('organization_id', $organization)->ignore($product?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'needs_preparation' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],

            'modifier_group_ids' => ['present', 'array'],
            'modifier_group_ids.*' => ['integer', 'distinct', Rule::exists('modifier_groups', 'id')->where('organization_id', $organization)->whereNull('deleted_at')],

            'variants' => ['required', 'array', 'min:1', 'max:20', $this->exactlyOneDefault()],
            'variants.*.id' => ['sometimes', 'integer', 'distinct', Rule::in($own)],
            'variants.*.name' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'variants.*.sku' => ['nullable', 'string', 'max:40', 'distinct:ignore_case', $this->unusedSku($organization)],
            'variants.*.price' => ['required', ...$money],
            'variants.*.manual_cost' => ['nullable', ...$money],
            'variants.*.is_default' => ['required', 'boolean'],
            'variants.*.is_active' => ['required', 'boolean'],
        ];
    }

    private function exactlyOneDefault(): Closure
    {
        return function (string $attribute, mixed $variants, Closure $fail): void {
            $defaults = collect((array) $variants)->filter(fn ($v) => (bool) ($v['is_default'] ?? false));

            if ($defaults->count() !== 1) {
                $fail('Pilih tepat satu varian utama.');
            } elseif (! ($defaults->first()['is_active'] ?? false)) {
                $fail('Varian utama harus aktif.');
            }
        };
    }

    /** A SKU belongs to one variant for good, including removed ones. */
    private function unusedSku(mixed $organization): Closure
    {
        return function (string $attribute, mixed $sku, Closure $fail) use ($organization): void {
            $index = explode('.', $attribute)[1];
            $own = $this->input("variants.{$index}.id");

            $taken = ProductVariant::withTrashed()
                ->where('organization_id', $organization)
                ->where('sku', $sku)
                ->when($own, fn ($query) => $query->whereKeyNot($own))
                ->exists();

            if ($taken) {
                $fail('validation.unique')->translate();
            }
        };
    }
}
