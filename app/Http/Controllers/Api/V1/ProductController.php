<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ProductImageRequest;
use App\Http\Requests\Api\V1\ProductRequest;
use App\Http\Resources\ProductResource;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize(Permission::CatalogManage->value);
        $search = $request->string('search')->trim()->value();
        $categoryId = $request->integer('category_id');

        return ProductResource::collection(
            Product::query()
                ->visibleTo($this->actor($request))
                ->with('category', 'variants', 'modifierGroups')
                ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                    ->whereAny(['name', 'code'], 'like', "%{$search}%")
                    ->orWhereRelation('variants', 'sku', 'like', "%{$search}%")))
                ->when($categoryId > 0, fn ($query) => $query->where('category_id', $categoryId))
                ->orderBy('name')
                ->paginate($this->perPage($request)),
        );
    }

    public function store(ProductRequest $request, SaveProduct $save): ProductResource
    {
        $product = new Product;
        $product->organization_id = $this->actor($request)->organization_id;

        return $this->save($product, $request, $save);
    }

    public function show(Product $product): ProductResource
    {
        Gate::authorize(Permission::CatalogManage->value);

        return new ProductResource($product->load('category', 'variants', 'modifierGroups'));
    }

    public function update(ProductRequest $request, Product $product, SaveProduct $save): ProductResource
    {
        return $this->save($product, $request, $save);
    }

    public function destroy(Product $product): Response
    {
        Gate::authorize(Permission::CatalogManage->value);

        DB::transaction(function () use ($product): void {
            $product->delete();
            Audit::record('product.deleted', $product, ['name' => $product->name]);
        });

        return response()->noContent();
    }

    public function storeImage(ProductImageRequest $request, Product $product): ProductResource
    {
        $path = $request->file('image')?->store("products/{$product->organization_id}", 'public');
        abort_unless(is_string($path), 500, 'Gambar gagal disimpan.');

        return $this->replaceImage($product, $path);
    }

    public function destroyImage(Product $product): ProductResource
    {
        Gate::authorize(Permission::CatalogManage->value);

        return $this->replaceImage($product, null);
    }

    private function replaceImage(Product $product, ?string $path): ProductResource
    {
        $previous = $product->image_path;
        $product->image_path = $path;
        $product->save();

        if ($previous !== null) {
            Storage::disk('public')->delete($previous);
        }

        return new ProductResource($product->load('category', 'variants', 'modifierGroups'));
    }

    private function save(Product $product, ProductRequest $request, SaveProduct $save): ProductResource
    {
        return new ProductResource($save(
            $product,
            $request->safe()->except('variants', 'modifier_group_ids'),
            array_values((array) $request->validated('variants')),
            array_values(array_map(intval(...), (array) $request->validated('modifier_group_ids'))),
        ));
    }
}
