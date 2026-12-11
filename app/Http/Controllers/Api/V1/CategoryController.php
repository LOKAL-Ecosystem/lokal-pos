<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CategoryRequest;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    /** Not paginated: a menu has a handful of categories. */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize(Permission::CatalogManage->value);

        return response()->json([
            'data' => Category::query()
                ->visibleTo($this->actor($request))
                ->withCount('products')
                ->orderBy('sort_order')->orderBy('name')
                ->get()
                ->map($this->present(...)),
        ]);
    }

    public function store(CategoryRequest $request): JsonResponse
    {
        $category = new Category;
        $category->organization_id = $this->actor($request)->organization_id;

        return $this->save($category, $request, 201);
    }

    public function update(CategoryRequest $request, Category $category): JsonResponse
    {
        return $this->save($category, $request, 200);
    }

    public function destroy(Category $category): Response
    {
        Gate::authorize(Permission::CatalogManage->value);
        abort_if($category->products()->exists(), 409, 'Kategori masih dipakai produk. Pindahkan produknya dulu.');

        DB::transaction(function () use ($category): void {
            $category->delete();
            Audit::record('category.deleted', $category, ['name' => $category->name]);
        });

        return response()->noContent();
    }

    private function save(Category $category, CategoryRequest $request, int $status): JsonResponse
    {
        DB::transaction(function () use ($category, $request): void {
            $category->fill($request->validated());
            Audit::save($category, 'category');
        });

        return response()->json(['data' => $this->present($category->loadCount('products'))], $status);
    }

    /** @return array<string, mixed> */
    private function present(Category $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'sort_order' => $category->sort_order,
            'products_count' => $category->products_count,
        ];
    }
}
