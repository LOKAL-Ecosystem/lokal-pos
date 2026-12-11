<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Models\ProductBranchSetting;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Identity\Models\Branch;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

class SetBranchVariant
{
    /**
     * @param  string|null  $price  null returns the branch to the central price
     */
    public function __invoke(Branch $branch, ProductVariant $variant, ?string $price, bool $available): void
    {
        DB::transaction(function () use ($branch, $variant, $price, $available): void {
            $setting = ProductBranchSetting::query()
                ->where('branch_id', $branch->id)
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            $before = ['price' => $setting?->price, 'is_available' => $setting->is_available ?? true];

            if ($price === null && $available) {
                $setting?->delete();
            } else {
                $setting ??= new ProductBranchSetting(['branch_id' => $branch->id, 'product_variant_id' => $variant->id]);
                $setting->fill(['price' => $price, 'is_available' => $available])->save();
            }

            $after = ['price' => $price === null ? null : number_format((float) $price, 2, '.', ''), 'is_available' => $available];

            if ($before !== $after) {
                Audit::record('catalog.branch_setting_updated', $variant, $before, $after, $branch->id);
            }
        });
    }
}
