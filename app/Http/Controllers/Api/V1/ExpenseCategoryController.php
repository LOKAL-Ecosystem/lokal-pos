<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Finance\Models\ExpenseCategory;
use App\Domain\Identity\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ExpenseCategoryRequest;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Kinds of spending. Anyone who records expenses can read them; owners and admins keep them. */
class ExpenseCategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize(Permission::ExpensesManage->value);

        return response()->json(['data' => ExpenseCategory::query()
            ->visibleTo($this->actor($request))
            ->orderBy('name')
            ->get()
            ->map($this->present(...))]);
    }

    public function store(ExpenseCategoryRequest $request): JsonResponse
    {
        $category = new ExpenseCategory;
        $category->organization_id = $this->actor($request)->organization_id;

        return $this->save($category, $request, 201);
    }

    public function update(ExpenseCategoryRequest $request, ExpenseCategory $expenseCategory): JsonResponse
    {
        return $this->save($expenseCategory, $request, 200);
    }

    public function destroy(ExpenseCategory $expenseCategory): Response
    {
        Gate::authorize(Permission::CatalogManage->value);

        // Past expenses keep their category; it just stops being offered.
        DB::transaction(function () use ($expenseCategory): void {
            Audit::record('expense_category.deleted', $expenseCategory, ['name' => $expenseCategory->name]);
            $expenseCategory->delete();
        });

        return response()->noContent();
    }

    private function save(ExpenseCategory $category, ExpenseCategoryRequest $request, int $status): JsonResponse
    {
        DB::transaction(function () use ($category, $request): void {
            $category->fill($request->validated());
            Audit::save($category, 'expense_category');
        });

        return response()->json(['data' => $this->present($category)], $status);
    }

    /** @return array<string, mixed> */
    private function present(ExpenseCategory $category): array
    {
        return $category->only(['id', 'name', 'is_active']);
    }
}
