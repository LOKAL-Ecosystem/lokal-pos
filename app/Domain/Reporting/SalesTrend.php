<?php

namespace App\Domain\Reporting;

use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Models\Refund;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Net sales and orders per day, on the same footing as SalesSummary: the days
 * add up to its totals, a sale counts on its business date and a refund on the
 * day it was made. Days with no sales are present, so a chart has no gaps.
 */
class SalesTrend
{
    /**
     * @param  list<int>  $branchIds  already limited to what the caller may see
     * @return list<array{date: string, orders: int, net_sales: string}>
     */
    public function __invoke(array $branchIds, string $from, string $to): array
    {
        $sold = DB::table('orders')
            ->whereIn('branch_id', $branchIds)
            ->whereBetween('business_date', [$from, $to])
            ->whereNotNull('paid_at')
            ->where('payment_status', '!=', PaymentStatus::Voided->value)
            ->groupBy('business_date')
            ->selectRaw('business_date AS day, COUNT(*) AS orders, SUM(gross_amount - item_discount - order_discount - ('.SalesSummary::ITEM_TAX.')) AS net')
            ->get()->keyBy(fn (object $row): string => (string) $row->day);

        $returned = DB::table('refunds')
            ->whereIn('branch_id', $branchIds)
            ->whereBetween('business_date', [$from, $to])
            ->where('status', Refund::APPROVED)
            ->where('type', Refund::REFUND)
            ->groupBy('business_date')
            ->selectRaw('business_date AS day, SUM(net_value) AS net')
            ->pluck('net', 'day');

        $days = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $date = $day->toDateString();
            $net = BigDecimal::of((string) ($sold[$date]->net ?? '0'))->minus((string) ($returned[$date] ?? '0'));

            $days[] = [
                'date' => $date,
                'orders' => (int) ($sold[$date]->orders ?? 0),
                'net_sales' => (string) $net->toScale(2, RoundingMode::HalfUp),
            ];
        }

        return $days;
    }
}
