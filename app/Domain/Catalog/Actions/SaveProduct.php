<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

class SaveProduct
{
    /**
     * Saves a product with its complete list of variants.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $variants  those left out are removed
     * @param  list<int>  $modifierGroupIds  in display order
     */
    public function __invoke(Product $product, array $data, array $variants, array $modifierGroupIds): Product
    {
        return DB::transaction(function () use ($product, $data, $variants, $modifierGroupIds): Product {
            $product->fill($data);
            Audit::save($product, 'product');

            $this->saveVariants($product, $variants);

            $product->modifierGroups()->sync(
                collect($modifierGroupIds)->mapWithKeys(fn (int $id, int $order): array => [$id => ['sort_order' => $order]])->all(),
            );

            return $product->load('category', 'variants', 'modifierGroups');
        });
    }

    /**
     * @param  list<array<string, mixed>>  $variants
     */
    private function saveVariants(Product $product, array $variants): void
    {
        $existing = $product->variants()->get()->keyBy('id');
        $kept = array_filter(array_column($variants, 'id'));

        // Soft deleted: past sales keep pointing at them.
        foreach ($existing->except($kept) as $removed) {
            $removed->delete();
            Audit::record('variant.deleted', $removed, ['name' => $removed->name]);
        }

        foreach ($variants as $order => $input) {
            $variant = isset($input['id']) ? $existing->get((int) $input['id']) : null;

            if ($variant === null) {
                $variant = new ProductVariant;
                $variant->organization_id = $product->organization_id;
                $variant->product_id = $product->id;
            }

            $variant->fill([...$input, 'sort_order' => $order]);
            // Price changes are the part of the catalog worth auditing.
            Audit::save($variant, 'variant');
        }
    }
}
