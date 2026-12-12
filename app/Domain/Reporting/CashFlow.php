<?php

namespace App\Domain\Reporting;

use App\Domain\Finance\Enums\ExpenseStatus;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\Refund;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Money that moved, as docs/04-business-rules.md 4.2a defines it. Sales are
 * counted on the order's business date, as the sales figures are, so the two
 * reports agree; other money counts on the date it was recorded against.
 */
class CashFlow
{
    /**
     * @param  list<int>  $branchIds  already limited to what the caller may see
     * @return array<string, mixed>
     */
    public function __invoke(array $branchIds, string $from, string $to, string $timezone): array
    {
        $zero = BigDecimal::of(0);
        $names = DB::table('branches')->whereIn('id', $branchIds)->pluck('name', 'id');

        /** @var array<string, BigDecimal> $methods */
        $methods = [];
        /** @var array<string, array<string, BigDecimal>> $days */
        $days = [];
        /** @var array<int, array<string, BigDecimal>> $branches */
        $branches = [];
        $totals = ['other_income' => $zero, 'refunds' => $zero, 'supplier_payments' => $zero, 'expenses' => $zero];

        $add = function (string $kind, int $branch, string $date, mixed $amount) use (&$days, &$branches, &$totals, $zero): void {
            $value = BigDecimal::of((string) $amount);
            $side = in_array($kind, ['sales', 'other_income'], true) ? 'in' : 'out';

            $days[$date][$side] = ($days[$date][$side] ?? $zero)->plus($value);
            $branches[$branch][$side] = ($branches[$branch][$side] ?? $zero)->plus($value);

            if (isset($totals[$kind])) {
                $totals[$kind] = $totals[$kind]->plus($value);
            }
        };

        $sales = DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->whereIn('orders.branch_id', $branchIds)
            ->whereBetween('orders.business_date', [$from, $to])
            ->whereNotNull('orders.paid_at')
            ->where('orders.payment_status', '!=', PaymentStatus::Voided->value)
            ->where('payments.status', Payment::CONFIRMED)
            ->groupBy('orders.branch_id', 'orders.business_date', 'payments.method')
            ->selectRaw('orders.branch_id AS branch, orders.business_date AS day, payments.method AS method, SUM(payments.amount) AS amount')
            ->get();

        $salesTotal = $zero;

        foreach ($sales as $row) {
            $amount = BigDecimal::of((string) $row->amount);
            $salesTotal = $salesTotal->plus($amount);
            $methods[$row->method] = ($methods[$row->method] ?? $zero)->plus($amount);
            $add('sales', (int) $row->branch, (string) $row->day, $amount);
        }

        $rows = [
            'refunds' => DB::table('refunds')
                ->whereIn('branch_id', $branchIds)
                ->whereBetween('business_date', [$from, $to])
                ->where('status', Refund::APPROVED)
                ->where('type', Refund::REFUND)
                ->groupBy('branch_id', 'business_date')
                ->selectRaw('branch_id AS branch, business_date AS day, SUM(amount) AS amount')->get(),
            'other_income' => DB::table('income_records')
                ->whereIn('branch_id', $branchIds)
                ->whereBetween('income_date', [$from, $to])
                ->groupBy('branch_id', 'income_date')
                ->selectRaw('branch_id AS branch, income_date AS day, SUM(amount) AS amount')->get(),
            'expenses' => DB::table('expenses')
                ->whereIn('branch_id', $branchIds)
                ->whereBetween('expense_date', [$from, $to])
                ->where('status', ExpenseStatus::Approved->value)
                ->groupBy('branch_id', 'expense_date')
                ->selectRaw('branch_id AS branch, expense_date AS day, SUM(amount) AS amount')->get(),
        ];

        foreach ($rows as $kind => $group) {
            foreach ($group as $row) {
                $add($kind, (int) $row->branch, (string) $row->day, $row->amount);
            }
        }

        // Paid at an instant, so the business day is the one the business lives in.
        $start = CarbonImmutable::parse($from, $timezone)->startOfDay()->utc();
        $end = CarbonImmutable::parse($to, $timezone)->addDay()->startOfDay()->utc();

        $payments = DB::table('supplier_payments')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'supplier_payments.purchase_order_id')
            ->whereIn('purchase_orders.branch_id', $branchIds)
            ->where('supplier_payments.paid_at', '>=', $start)
            ->where('supplier_payments.paid_at', '<', $end)
            ->get(['purchase_orders.branch_id AS branch', 'supplier_payments.paid_at AS paid_at', 'supplier_payments.amount AS amount']);

        foreach ($payments as $row) {
            $day = CarbonImmutable::parse((string) $row->paid_at, 'UTC')->setTimezone($timezone)->toDateString();
            $add('supplier_payments', (int) $row->branch, $day, $row->amount);
        }

        $inflow = $salesTotal->plus($totals['other_income']);
        $outflow = $totals['refunds']->plus($totals['supplier_payments'])->plus($totals['expenses']);
        $money = fn (BigDecimal $value): string => (string) $value->toScale(2, RoundingMode::HalfUp);

        ksort($days);

        return [
            'inflows' => [
                'sales' => $money($salesTotal),
                'payment_methods' => collect($methods)->map(fn (BigDecimal $amount, string $method): array => ['method' => $method, 'amount' => $money($amount)])->values(),
                'other_income' => $money($totals['other_income']),
                'total' => $money($inflow),
            ],
            'outflows' => [
                'refunds' => $money($totals['refunds']),
                'supplier_payments' => $money($totals['supplier_payments']),
                'expenses' => $money($totals['expenses']),
                'total' => $money($outflow),
            ],
            'net' => $money($inflow->minus($outflow)),
            'daily' => collect($days)->map(fn (array $day, string $date): array => [
                'date' => $date,
                'inflow' => $money($day['in'] ?? $zero),
                'outflow' => $money($day['out'] ?? $zero),
                'net' => $money(($day['in'] ?? $zero)->minus($day['out'] ?? $zero)),
            ])->values(),
            'branches' => collect($branches)->map(fn (array $side, int $id): array => [
                'name' => (string) ($names[$id] ?? ''),
                'inflow' => $money($side['in'] ?? $zero),
                'outflow' => $money($side['out'] ?? $zero),
                'net' => $money(($side['in'] ?? $zero)->minus($side['out'] ?? $zero)),
            ])->sortBy('name')->values(),
        ];
    }
}
