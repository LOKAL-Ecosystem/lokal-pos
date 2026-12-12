<?php

namespace App\Domain\Reporting;

use App\Domain\Sales\Enums\PaymentStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * When the tills are busy: paid orders by the hour they were paid, in the
 * business's own clock. All 24 hours are present. The offset is the zone's at
 * the end of the range, which is exact wherever the clocks do not change.
 */
class PeakHours
{
    /**
     * @param  list<int>  $branchIds  already limited to what the caller may see
     * @return list<array{hour: int, orders: int, collected: string}>
     */
    public function __invoke(array $branchIds, string $from, string $to, string $timezone): array
    {
        $minutes = (int) CarbonImmutable::parse($to, $timezone)->utcOffset();

        $rows = DB::table('orders')
            ->whereIn('branch_id', $branchIds)
            ->whereBetween('business_date', [$from, $to])
            ->whereNotNull('paid_at')
            ->where('payment_status', '!=', PaymentStatus::Voided->value)
            ->groupBy('hour')
            ->selectRaw('HOUR(DATE_ADD(paid_at, INTERVAL ? MINUTE)) AS hour, COUNT(*) AS orders, SUM(total) AS collected', [$minutes])
            ->get()->keyBy(fn (object $row): int => (int) $row->hour);

        $hours = [];

        for ($hour = 0; $hour < 24; $hour++) {
            $hours[] = [
                'hour' => $hour,
                'orders' => (int) ($rows[$hour]->orders ?? 0),
                'collected' => (string) BigDecimal::of((string) ($rows[$hour]->collected ?? '0'))->toScale(2, RoundingMode::HalfUp),
            ];
        }

        return $hours;
    }
}
