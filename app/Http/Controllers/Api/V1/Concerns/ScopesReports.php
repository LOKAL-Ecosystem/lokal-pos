<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The range and the branches a report is asked for, held to what the caller may see. */
trait ScopesReports
{
    private const MAX_DAYS = 366;

    /**
     * @param  int  $defaultDays  how many days back the range starts when none is given; 0 is today only
     * @return array{0: User, 1: string, 2: string, 3: list<int>}
     */
    private function reportScope(Request $request, int $defaultDays): array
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
        $from = $request->filled('date_from') ? $request->string('date_from')->toString() : $today->subDays($defaultDays)->toDateString();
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
