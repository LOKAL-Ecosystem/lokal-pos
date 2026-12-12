<?php

namespace App\Domain\Reporting;

use App\Domain\Finance\Enums\ExpenseStatus;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Enums\TransferStatus;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Models\Refund;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Profit as docs/04-business-rules.md 4.2 defines it. Sales figures come from
 * SalesSummary so the two reports cannot disagree; what is added here is what
 * the sales cost, what was lost from the shelves and what was spent.
 */
class ProfitLoss
{
    public function __construct(private readonly SalesSummary $sales) {}

    /**
     * @param  list<int>  $branchIds  already limited to what the caller may see
     * @return array<string, mixed>
     */
    public function __invoke(array $branchIds, string $from, string $to, string $timezone): array
    {
        $names = DB::table('branches')->whereIn('id', $branchIds)->pluck('name', 'id');
        $branches = [];

        if (count($branchIds) > 1) {
            foreach ($branchIds as $id) {
                $figures = $this->figures([$id], $from, $to, $timezone);
                $branches[] = [
                    'name' => (string) ($names[$id] ?? ''),
                    'net_sales' => $this->money($figures['net_sales']),
                    'gross_profit' => $this->money($figures['gross_profit']),
                    'operating_profit' => $this->money($figures['operating_profit']),
                ];
            }

            usort($branches, fn (array $a, array $b): int => $a['name'] <=> $b['name']);
        }

        $all = $this->figures($branchIds, $from, $to, $timezone);

        return [
            'net_sales' => $this->money($all['net_sales']),
            'cogs' => $this->money($all['cogs']),
            'gross_profit' => $this->money($all['gross_profit']),
            'gross_margin' => $all['net_sales']->isZero() ? null
                : (string) $all['gross_profit']->multipliedBy(100)->dividedBy($all['net_sales'], 1, RoundingMode::HalfUp),
            'service_charge' => $this->money($all['service_charge']),
            'other_income' => $this->money($all['other_income']),
            'inventory_losses' => [
                'waste' => $this->money($all['losses']['waste']),
                'expired' => $this->money($all['losses']['expired']),
                'adjustments' => $this->money($all['losses']['adjustment']),
                'opname' => $this->money($all['losses']['opname']),
                'transfers' => $this->money($all['losses']['transfers']),
                'total' => $this->money($all['loss_total']),
            ],
            'expenses' => [
                'total' => $this->money($all['expense_total']),
                'categories' => $this->categories($all['expense_categories']),
            ],
            'operating_profit' => $this->money($all['operating_profit']),
            'branches' => $branches,
        ];
    }

    /**
     * @param  list<int>  $branchIds
     * @return array<string, mixed>
     */
    private function figures(array $branchIds, string $from, string $to, string $timezone): array
    {
        $zero = BigDecimal::of(0);
        ['net' => $net, 'service' => $service, 'cogs' => $cogs, 'gross' => $gross] = $this->gross($branchIds, $from, $to);

        $income = $this->scalar(DB::table('income_records')
            ->whereIn('branch_id', $branchIds)
            ->whereBetween('income_date', [$from, $to])
            ->selectRaw('SUM(amount) AS value'));

        $losses = $this->losses($branchIds, $from, $to, $timezone);
        $lossTotal = array_reduce($losses, fn (BigDecimal $sum, BigDecimal $part): BigDecimal => $sum->plus($part), $zero);

        $categories = [];

        $spent = DB::table('expenses')
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->whereIn('expenses.branch_id', $branchIds)
            ->whereBetween('expenses.expense_date', [$from, $to])
            ->where('expenses.status', ExpenseStatus::Approved->value)
            ->groupBy('expense_categories.name')
            ->selectRaw('expense_categories.name AS name, SUM(expenses.amount) AS amount')
            ->get();

        foreach ($spent as $row) {
            $categories[(string) $row->name] = BigDecimal::of((string) $row->amount);
        }

        $expenseTotal = array_reduce($categories, fn (BigDecimal $sum, BigDecimal $part): BigDecimal => $sum->plus($part), $zero);

        return [
            'net_sales' => $net,
            'cogs' => $cogs,
            'gross_profit' => $gross,
            'service_charge' => $service,
            'other_income' => $income,
            'losses' => $losses,
            'loss_total' => $lossTotal,
            'expense_categories' => $categories,
            'expense_total' => $expenseTotal,
            'operating_profit' => $gross->plus($service)->plus($income)->minus($lossTotal)->minus($expenseTotal),
        ];
    }

    /**
     * Net sales less what the goods cost: all that is needed to compare branches.
     *
     * @param  list<int>  $branchIds
     * @param  array<string, mixed>|null  $headline  the sales headline, if the caller already has it
     * @return array{net: BigDecimal, service: BigDecimal, cogs: BigDecimal, gross: BigDecimal}
     */
    public function gross(array $branchIds, string $from, string $to, ?array $headline = null): array
    {
        $headline ??= $this->sales->headline($branchIds, $from, $to);
        $net = BigDecimal::of($headline['net_sales']);
        $service = BigDecimal::of($headline['service_charge']);

        $cost = $this->scalar(DB::table('orders')
            ->whereIn('branch_id', $branchIds)
            ->whereBetween('business_date', [$from, $to])
            ->whereNotNull('paid_at')
            ->where('payment_status', '!=', PaymentStatus::Voided->value)
            ->selectRaw('SUM(cogs_total) AS value'));
        $restocked = $this->scalar(DB::table('refunds')
            ->whereIn('branch_id', $branchIds)
            ->whereBetween('business_date', [$from, $to])
            ->where('status', Refund::APPROVED)
            ->where('type', Refund::REFUND)
            ->selectRaw('SUM(restocked_cost) AS value'));
        $cogs = $cost->minus($restocked);

        return ['net' => $net, 'service' => $service, 'cogs' => $cogs, 'gross' => $net->minus($cogs)];
    }

    /**
     * What left the shelves without a sale, valued at what it cost. Only
     * shortfalls count: a surplus in a count is not a gain to book here.
     *
     * @param  list<int>  $branchIds
     * @return array{waste: BigDecimal, expired: BigDecimal, adjustment: BigDecimal, opname: BigDecimal, transfers: BigDecimal}
     */
    private function losses(array $branchIds, string $from, string $to, string $timezone): array
    {
        // Movements are stamped at an instant, so the day is the one the business lives in.
        $start = CarbonImmutable::parse($from, $timezone)->startOfDay()->utc();
        $end = CarbonImmutable::parse($to, $timezone)->addDay()->startOfDay()->utc();

        $moved = DB::table('stock_movements')
            ->whereIn('branch_id', $branchIds)
            ->where('occurred_at', '>=', $start)
            ->where('occurred_at', '<', $end)
            ->where('quantity', '<', 0)
            ->whereIn('type', [MovementType::Waste->value, MovementType::Expired->value, MovementType::Adjustment->value, MovementType::Opname->value])
            ->groupBy('type')
            ->selectRaw('type, SUM(-quantity * unit_cost) AS value')
            ->pluck('value', 'type');

        $value = fn (MovementType $type): BigDecimal => BigDecimal::of((string) ($moved[$type->value] ?? '0'));

        // Short on arrival: gone from the sender's stock, never in the receiver's.
        $transit = DB::table('stock_transfer_items')
            ->join('stock_transfers', 'stock_transfers.id', '=', 'stock_transfer_items.stock_transfer_id')
            ->whereIn('stock_transfers.from_branch_id', $branchIds)
            ->where('stock_transfers.status', TransferStatus::Received->value)
            ->where('stock_transfers.received_at', '>=', $start)
            ->where('stock_transfers.received_at', '<', $end)
            ->selectRaw('SUM((quantity_shipped - quantity_received) * COALESCE(unit_cost, 0)) AS value');

        return [
            'waste' => $value(MovementType::Waste),
            'expired' => $value(MovementType::Expired),
            'adjustment' => $value(MovementType::Adjustment),
            'opname' => $value(MovementType::Opname),
            'transfers' => $this->scalar($transit),
        ];
    }

    /**
     * @param  array<string, BigDecimal>  $spent
     * @return list<array{name: string, amount: string}>
     */
    private function categories(array $spent): array
    {
        ksort($spent);
        $rows = [];

        foreach ($spent as $name => $amount) {
            $rows[] = ['name' => (string) $name, 'amount' => $this->money($amount)];
        }

        return $rows;
    }

    private function scalar(Builder $query): BigDecimal
    {
        return BigDecimal::of((string) ($query->value('value') ?? '0'));
    }

    private function money(BigDecimal $value): string
    {
        return (string) $value->toScale(2, RoundingMode::HalfUp);
    }
}
