<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Reporting\SalesSummary;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function summary(Request $request, SalesSummary $summary): JsonResponse
    {
        Gate::authorize(Permission::ReportsView->value);
        $actor = $this->actor($request);

        $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer'],
        ]);

        $today = now($actor->organization->timezone)->toDateString();
        $from = $request->string('date_from')->value() ?: $today;
        $to = $request->string('date_to')->value() ?: max($from, $today);

        // Asked-for branches are always cut down to the ones the caller may see.
        $asked = array_map(intval(...), (array) $request->input('branch_ids', []));
        $branches = array_values(Branch::query()->visibleTo($actor)
            ->when($asked !== [], fn ($query) => $query->whereKey($asked))
            ->pluck('id')->map(fn ($id): int => (int) $id)->all());

        return response()->json(['data' => ['date_from' => $from, 'date_to' => $to, ...$summary($branches, $from, $to)]]);
    }
}
