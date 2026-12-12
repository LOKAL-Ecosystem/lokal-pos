<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Reporting\CashFlow;
use App\Domain\Reporting\ProfitLoss;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    private const MAX_DAYS = 366;

    public function cashFlow(Request $request, CashFlow $cashFlow): JsonResponse
    {
        [$actor, $from, $to, $branches] = $this->scope($request);

        return response()->json(['data' => ['date_from' => $from, 'date_to' => $to, ...$cashFlow($branches, $from, $to, $actor->organization->timezone)]]);
    }

    public function profitLoss(Request $request, ProfitLoss $profitLoss): JsonResponse
    {
        [$actor, $from, $to, $branches] = $this->scope($request);

        return response()->json(['data' => ['date_from' => $from, 'date_to' => $to, ...$profitLoss($branches, $from, $to, $actor->organization->timezone)]]);
    }

    /**
     * The caller, the range asked for and the branches they may see in it.
     *
     * @return array{0: User, 1: string, 2: string, 3: list<int>}
     */
    private function scope(Request $request): array
    {
        Gate::authorize(Permission::ReportsView->value);
        $actor = $this->actor($request);

        $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer'],
        ]);

        $zone = $actor->organization->timezone;
        $today = now($zone)->toImmutable()->startOfDay();
        $from = $request->filled('date_from') ? $request->string('date_from')->toString() : $today->subDays(6)->toDateString();
        $to = $request->filled('date_to') ? $request->string('date_to')->toString() : max($from, $today->toDateString());

        abort_if(now($zone)->parse($from)->diffInDays($to) > self::MAX_DAYS, 422, 'Pilih rentang paling lama setahun.');

        // Asked-for branches are always cut down to the ones the caller may see.
        $asked = array_map(intval(...), (array) $request->input('branch_ids', []));
        $branches = array_values(Branch::query()->visibleTo($actor)
            ->when($asked !== [], fn ($query) => $query->whereKey($asked))
            ->pluck('id')->map(fn ($id): int => (int) $id)->all());

        return [$actor, $from, $to, $branches];
    }
}
