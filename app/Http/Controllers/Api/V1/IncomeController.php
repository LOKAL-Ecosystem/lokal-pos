<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Finance\Actions\IncomeWorkflow;
use App\Domain\Finance\Models\IncomeRecord;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IncomeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Other income of one branch. */
class IncomeController extends Controller
{
    public function index(Request $request, Branch $branch): JsonResponse
    {
        Gate::authorize(Permission::IncomeManage->value);

        $page = IncomeRecord::query()
            ->where('branch_id', $branch->id)
            ->with('creator')
            ->orderByDesc('income_date')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return response()->json([
            'data' => $page->getCollection()->map($this->present(...))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function store(IncomeRequest $request, Branch $branch, IncomeWorkflow $workflow): JsonResponse
    {
        [$income, $created] = $workflow->record($branch, $this->actor($request), $request->income(), $request->string('idempotency_key')->toString());

        return response()->json(['data' => $this->present($income->load('creator'))], $created ? 201 : 200);
    }

    public function update(IncomeRequest $request, Branch $branch, IncomeRecord $income, IncomeWorkflow $workflow): JsonResponse
    {
        $this->own($branch, $income);

        return response()->json(['data' => $this->present($workflow->update($income, $this->actor($request), $request->income())->load('creator'))]);
    }

    public function destroy(Request $request, Branch $branch, IncomeRecord $income, IncomeWorkflow $workflow): Response
    {
        Gate::authorize(Permission::IncomeManage->value);
        $this->own($branch, $income);
        $workflow->delete($income, $this->actor($request));

        return response()->noContent();
    }

    /** A record of another branch looks like it does not exist. */
    private function own(Branch $branch, IncomeRecord $income): void
    {
        abort_unless($income->branch_id === $branch->id, 404);
    }

    /** @return array<string, mixed> */
    private function present(IncomeRecord $income): array
    {
        return [
            'id' => $income->id,
            'income_date' => $income->income_date->toDateString(),
            'amount' => $income->amount,
            'description' => $income->description,
            'payer' => $income->payer,
            'created_by' => $income->creator->name,
            'created_at' => $income->created_at->toIso8601String(),
        ];
    }
}
