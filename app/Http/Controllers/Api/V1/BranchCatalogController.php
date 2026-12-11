<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\Actions\SetBranchVariant;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Modifier;
use App\Domain\Catalog\Models\ModifierGroup;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Identity\Models\Branch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BranchVariantRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class BranchCatalogController extends Controller
{
    /**
     * The menu as one branch sells it: what the POS will load. Anyone assigned
     * to the branch may read it, so it carries no cost figures.
     */
    public function index(Request $request, Branch $branch): JsonResponse
    {
        $actor = $this->actor($request);

        $products = Product::query()
            ->visibleTo($actor)
            ->where('is_active', true)
            ->with([
                'variants' => fn ($query) => $query->where('is_active', true),
                'variants.branchSettings' => fn ($query) => $query->where('branch_id', $branch->id),
                'modifierGroups.modifiers' => fn ($query) => $query->where('is_active', true),
            ])
            ->orderBy('name')
            ->get();

        return response()->json(['data' => [
            'categories' => Category::query()->visibleTo($actor)->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (Category $c): array => ['id' => $c->id, 'name' => $c->name]),
            'products' => $products->map(fn (Product $product): array => [
                'id' => $product->id,
                'category_id' => $product->category_id,
                'name' => $product->name,
                'image_url' => $product->imageUrl(),
                'needs_preparation' => $product->needs_preparation,
                'variants' => $product->variants->map(function (ProductVariant $variant): array {
                    $setting = $variant->branchSettings->first();

                    return [
                        'id' => $variant->id,
                        'name' => $variant->name,
                        'sku' => $variant->sku,
                        'is_default' => $variant->is_default,
                        'price' => $setting->price ?? $variant->price,
                        'central_price' => $variant->price,
                        'branch_price' => $setting?->price,
                        'is_available' => $setting->is_available ?? true,
                    ];
                }),
                'modifier_groups' => $product->modifierGroups->map(fn (ModifierGroup $group): array => [
                    'id' => $group->id,
                    'name' => $group->name,
                    'min_select' => $group->min_select,
                    'max_select' => $group->max_select,
                    'modifiers' => $group->modifiers->map(fn (Modifier $m): array => [
                        'id' => $m->id, 'name' => $m->name, 'price' => $m->price,
                    ]),
                ]),
            ]),
        ]]);
    }

    public function update(BranchVariantRequest $request, Branch $branch, ProductVariant $variant, SetBranchVariant $set): Response
    {
        $price = $request->validated('price');
        $set($branch, $variant, $price === null ? null : (string) $price, $request->boolean('is_available'));

        return response()->noContent();
    }
}
