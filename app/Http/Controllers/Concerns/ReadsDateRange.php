<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Identity\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

trait ReadsDateRange
{
    /**
     * Whole days, as the branch's wall clock sees them, turned into UTC instants.
     * Defaults to the coming week; at most 62 days at a time.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    protected function dayRange(Request $request, Branch $branch, bool $past = false): array
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $today = CarbonImmutable::now($branch->zone())->startOfDay();
        $from = $request->filled('from') ? CarbonImmutable::parse($request->string('from')->toString(), $branch->zone()) : ($past ? $today->subDays(6) : $today);
        $to = $request->filled('to') ? CarbonImmutable::parse($request->string('to')->toString(), $branch->zone()) : ($past ? $today : $from->addDays(6));

        abort_if($from->diffInDays($to) > 62, 422, 'Pilih rentang paling lama 62 hari.');

        return [$from->startOfDay()->utc(), $to->addDay()->startOfDay()->utc()];
    }
}
