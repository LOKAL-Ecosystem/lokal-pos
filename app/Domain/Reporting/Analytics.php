<?php

namespace App\Domain\Reporting;

use App\Domain\Sales\Enums\PaymentStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What sold well and what it earned. Products and categories are read from the
 * line snapshots (name, price, cost) taken when the sale was made, so later
 * price or recipe changes do not rewrite them. They are counted before refunds,
 * like the top-products list, because a refund is not tied to a line's value.
 * Branches are compared on the same figures as the sales and profit reports.
 */
class Analytics
{
    /** Most rows a product table carries. */
    private const LIMIT = 200;

    public function __construct(
        private readonly SalesSummary $sales,
        private readonly ProfitLoss $profit,
    ) {}

    /**
     * @param  list<int>  $branchIds  already limited to what the caller may see
     * @return list<array<string, mixed>>
     */
    public function products(array $branchIds, string $from, string $to): array
    {
        $rows = $this->grouped($branchIds, $from, $to, ['i.product_name', 'i.variant_name', 'i.category_name'])
            ->selectRaw('i.product_name AS product, i.variant_name AS variant, i.category_name AS category')
            ->limit(self::LIMIT)->get()
            ->map(fn (\stdClass $row): array => [
                'product' => $row->product,
                'variant' => $row->variant,
                'category' => $row->category,
                ...$this->figures($row),
            ])->all();

        return array_values($rows);
    }

    /**
     * @param  list<int>  $branchIds
     * @return array{total_revenue: string, categories: list<array<string, mixed>>}
     */
    public function categories(array $branchIds, string $from, string $to): array
    {
        $rows = $this->grouped($branchIds, $from, $to, ['i.category_name'])
            ->selectRaw('i.category_name AS category')->get();

        $total = $rows->reduce(fn (BigDecimal $sum, \stdClass $row): BigDecimal => $sum->plus($this->decimal($row->revenue)), BigDecimal::of(0));

        $categories = $rows->map(fn (\stdClass $row): array => [
            'category' => $row->category,
            ...$this->figures($row),
            'share' => $total->isZero() ? null
                : (string) $this->decimal($row->revenue)->multipliedBy(100)->dividedBy($total, 1, RoundingMode::HalfUp),
        ])->all();

        return ['total_revenue' => $this->money($total), 'categories' => array_values($categories)];
    }

    /**
     * @param  list<int>  $branchIds
     * @return list<array<string, mixed>>
     */
    public function branches(array $branchIds, string $from, string $to, string $timezone): array
    {
        $names = DB::table('branches')->whereIn('id', $branchIds)->orderBy('name')->pluck('name', 'id');

        $start = CarbonImmutable::parse($from, $timezone);
        $days = $start->diffInDays(CarbonImmutable::parse($to, $timezone)) + 1;
        $beforeTo = $start->subDay();
        $beforeFrom = $beforeTo->subDays($days - 1);

        $rows = [];

        foreach ($names as $id => $name) {
            $sales = $this->sales->headline([$id], $from, $to);
            ['cogs' => $cogs, 'gross' => $gross] = $this->profit->gross([$id], $from, $to, $sales);
            $before = $this->sales->headline([$id], $beforeFrom->toDateString(), $beforeTo->toDateString());

            $net = BigDecimal::of($sales['net_sales']);
            $earlier = BigDecimal::of($before['net_sales']);

            $rows[] = [
                'name' => (string) $name,
                'orders' => $sales['orders'],
                'net_sales' => $sales['net_sales'],
                'average_order' => $sales['average_order'],
                'cogs' => $this->money($cogs),
                'gross_profit' => $this->money($gross),
                'gross_margin' => $net->isZero() ? null : (string) $gross->multipliedBy(100)->dividedBy($net, 1, RoundingMode::HalfUp),
                'previous_net_sales' => $before['net_sales'],
                'growth' => $earlier->isZero() ? null
                    : (string) $net->minus($earlier)->multipliedBy(100)->dividedBy($earlier->abs(), 1, RoundingMode::HalfUp),
            ];
        }

        usort($rows, fn (array $a, array $b): int => (float) $b['net_sales'] <=> (float) $a['net_sales']);

        return $rows;
    }

    /**
     * Revenue is what the line sold for after discounts, less the tax that sits
     * inside the price of a tax-inclusive order, so it adds up to the net sales
     * of the sales report (before refunds). Cost is the unit cost fixed at sale.
     *
     * @param  list<int>  $branchIds
     * @param  list<string>  $groupBy
     */
    private function grouped(array $branchIds, string $from, string $to, array $groupBy): Builder
    {
        $orders = DB::table('orders')
            ->whereIn('branch_id', $branchIds)
            ->whereBetween('business_date', [$from, $to])
            ->whereNotNull('paid_at')
            ->where('payment_status', '!=', PaymentStatus::Voided->value)
            ->selectRaw('id, '.SalesSummary::ITEM_TAX.' AS item_tax');

        // One pass over the lines of those orders; each line also carries its
        // order's line total, so tax can be shared out in proportion to it.
        $lines = DB::table('order_items AS li')->joinSub($orders, 'o', 'o.id', '=', 'li.order_id')
            ->selectRaw('li.product_name, li.variant_name, li.category_name, li.quantity, li.unit_cost, li.line_total, o.item_tax,
                SUM(li.line_total) OVER (PARTITION BY li.order_id) AS lines_total');

        return DB::query()->fromSub($lines, 'i')
            ->groupBy($groupBy)
            ->selectRaw('SUM(i.quantity) AS quantity,
                SUM(i.line_total - COALESCE(i.item_tax * i.line_total / NULLIF(i.lines_total, 0), 0)) AS revenue,
                SUM(i.quantity * i.unit_cost) AS cost')
            ->orderByRaw('SUM(i.line_total - COALESCE(i.item_tax * i.line_total / NULLIF(i.lines_total, 0), 0)) - SUM(i.quantity * i.unit_cost) DESC');
    }

    /** @return array{quantity: int, revenue: string, cost: string, profit: string, margin: string|null} */
    private function figures(\stdClass $row): array
    {
        $revenue = $this->decimal($row->revenue);
        $profit = $revenue->minus($this->decimal($row->cost));

        return [
            'quantity' => (int) $row->quantity,
            'revenue' => $this->money($revenue),
            'cost' => $this->money($row->cost),
            'profit' => $this->money($profit),
            'margin' => $revenue->isZero() ? null : (string) $profit->multipliedBy(100)->dividedBy($revenue, 1, RoundingMode::HalfUp),
        ];
    }

    private function decimal(mixed $value): BigDecimal
    {
        return BigDecimal::of((string) ($value ?? '0'));
    }

    private function money(mixed $value): string
    {
        return (string) $this->decimal($value)->toScale(2, RoundingMode::HalfUp);
    }
}
