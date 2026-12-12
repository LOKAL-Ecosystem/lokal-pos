<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Reporting\PeakHours;
use App\Domain\Reporting\SalesSummary;
use App\Domain\Reporting\SalesTrend;
use App\Http\Controllers\Api\V1\Concerns\ScopesReports;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use ScopesReports;

    public function summary(Request $request, SalesSummary $summary): JsonResponse
    {
        [, $from, $to, $branches] = $this->reportScope($request, 0);

        return response()->json(['data' => ['date_from' => $from, 'date_to' => $to, ...$summary($branches, $from, $to)]]);
    }

    public function salesTrend(Request $request, SalesTrend $trend): JsonResponse
    {
        [, $from, $to, $branches] = $this->reportScope($request, 6);

        return response()->json(['data' => ['date_from' => $from, 'date_to' => $to, 'days' => $trend($branches, $from, $to)]]);
    }

    public function peakHours(Request $request, PeakHours $hours): JsonResponse
    {
        [$actor, $from, $to, $branches] = $this->reportScope($request, 6);

        return response()->json(['data' => ['date_from' => $from, 'date_to' => $to, 'hours' => $hours($branches, $from, $to, $actor->organization->timezone)]]);
    }
}
