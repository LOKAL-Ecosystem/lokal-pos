<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Sales\Models\DiningTable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DiningTableRequest;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DiningTableController extends Controller
{
    public function index(Branch $branch): JsonResponse
    {
        Gate::authorize(Permission::SalesOperate->value);

        return response()->json(['data' => DiningTable::query()
            ->where('branch_id', $branch->id)
            ->withCount('openBills')
            ->get()
            // "Meja 2" before "Meja 10".
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->map($this->present(...))]);
    }

    public function store(DiningTableRequest $request, Branch $branch): JsonResponse
    {
        $table = new DiningTable([...$request->validated(), 'organization_id' => $branch->organization_id, 'branch_id' => $branch->id]);
        DB::transaction(fn () => Audit::save($table, 'dining_table', $branch->id));

        return response()->json(['data' => $this->present($table)], 201);
    }

    public function update(DiningTableRequest $request, Branch $branch, DiningTable $table): JsonResponse
    {
        abort_unless($table->branch_id === $branch->id, 404);

        DB::transaction(function () use ($request, $branch, $table): void {
            $table->fill($request->validated());
            abort_if(! $table->is_active && $table->openBills()->exists(), 409, 'Meja ini masih punya tagihan yang belum dibayar.');
            Audit::save($table, 'dining_table', $branch->id);
        });

        return response()->json(['data' => $this->present($table->loadCount('openBills'))]);
    }

    /** @return array<string, mixed> */
    private function present(DiningTable $table): array
    {
        return [
            'id' => $table->id,
            'name' => $table->name,
            'is_active' => $table->is_active,
            'open_bills' => (int) $table->open_bills_count,
        ];
    }
}
