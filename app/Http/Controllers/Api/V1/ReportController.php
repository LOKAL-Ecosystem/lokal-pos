<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Reporting\CashFlow;
use App\Domain\Reporting\ProfitLoss;
use App\Http\Controllers\Api\V1\Concerns\ScopesReports;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    use ScopesReports;

    public function cashFlow(Request $request, CashFlow $cashFlow): JsonResponse
    {
        [$actor, $from, $to, $branches] = $this->reportScope($request, 6);

        return response()->json(['data' => ['date_from' => $from, 'date_to' => $to, ...$cashFlow($branches, $from, $to, $actor->organization->timezone)]]);
    }

    public function profitLoss(Request $request, ProfitLoss $profitLoss): JsonResponse
    {
        [$actor, $from, $to, $branches] = $this->reportScope($request, 6);

        return response()->json(['data' => ['date_from' => $from, 'date_to' => $to, ...$profitLoss($branches, $from, $to, $actor->organization->timezone)]]);
    }
}
