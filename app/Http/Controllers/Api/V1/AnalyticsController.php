<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Reporting\Analytics;
use App\Http\Controllers\Api\V1\Concerns\ScopesReports;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnalyticsController extends Controller
{
    use ScopesReports;

    public function products(Request $request, Analytics $analytics): JsonResponse
    {
        [, $from, $to, $branches] = $this->reportScope($request, 29);

        return response()->json(['data' => ['date_from' => $from, 'date_to' => $to, 'products' => $analytics->products($branches, $from, $to)]]);
    }

    public function categories(Request $request, Analytics $analytics): JsonResponse
    {
        [, $from, $to, $branches] = $this->reportScope($request, 29);

        return response()->json(['data' => ['date_from' => $from, 'date_to' => $to, ...$analytics->categories($branches, $from, $to)]]);
    }

    public function branches(Request $request, Analytics $analytics): JsonResponse
    {
        [$actor, $from, $to, $branches] = $this->reportScope($request, 29);

        return response()->json(['data' => ['date_from' => $from, 'date_to' => $to, 'branches' => $analytics->branches($branches, $from, $to, $actor->organization->timezone)]]);
    }
}
