<?php

namespace App\Domain\Reporting;

use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\Refund;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sales figures as defined in docs/04-business-rules.md 4.2. Voided sales are
 * left out entirely; refunds count on the day they were made.
 */
class SalesSummary
{
    /** Tax that sits inside the item prices of a tax-inclusive order. */
    public const ITEM_TAX = 'CASE WHEN tax_inclusive = 1 THEN COALESCE(ROUND(tax_amount * (gross_amount - item_discount - order_discount)
        / NULLIF(gross_amount - item_discount - order_discount + IF(tax_on_service = 1, service_charge, 0), 0)), 0) ELSE 0 END';

    /**
     * The figures every report starts from, without the lists (payment methods,
     * top products, branches) that only the sales screens show.
     *
     * @param  list<int>  $branchIds  already limited to what the caller may see
     * @return array<string, mixed>
     */
    public function headline(array $branchIds, string $from, string $to): array
    {
        $totals = $this->sales($branchIds, $from, $to)->selectRaw('COUNT(*) AS orders, SUM(gross_amount) AS gross, SUM(item_discount + order_discount) AS discounts,
            SUM(service_charge) AS service, SUM(tax_amount) AS tax, SUM(total) AS collected, SUM('.self::ITEM_TAX.') AS item_tax')->first();
        $returned = $this->refunds($branchIds, $from, $to)->selectRaw('COUNT(*) AS count, SUM(amount) AS amount, SUM(net_value) AS net, SUM(service_value) AS service, SUM(tax_value) AS tax')->first();

        $net = $this->decimal($totals->gross)->minus($this->decimal($totals->discounts))
            ->minus($this->decimal($totals->item_tax))->minus($this->decimal($returned->net));
        $count = (int) $totals->orders;

        return [
            'orders' => $count,
            'gross_sales' => $this->money($totals->gross),
            'discounts' => $this->money($totals->discounts),
            'refunds' => $this->money($returned->net),
            'refund_count' => (int) $returned->count,
            'net_sales' => (string) $net->toScale(2, RoundingMode::HalfUp),
            'average_order' => (string) ($count === 0 ? BigDecimal::of(0) : $net->dividedBy($count, 0, RoundingMode::HalfUp))->toScale(2),
            'service_charge' => (string) $this->decimal($totals->service)->minus($this->decimal($returned->service))->toScale(2, RoundingMode::HalfUp),
            'tax' => (string) $this->decimal($totals->tax)->minus($this->decimal($returned->tax))->toScale(2, RoundingMode::HalfUp),
            'collected' => (string) $this->decimal($totals->collected)->minus($this->decimal($returned->amount))->toScale(2, RoundingMode::HalfUp),
        ];
    }

    /**
     * @param  list<int>  $branchIds  already limited to what the caller may see
     * @return array<string, mixed>
     */
    public function __invoke(array $branchIds, string $from, string $to): array
    {
        $methods = [];

        $received = $this->sales($branchIds, $from, $to)->join('payments', 'payments.order_id', '=', 'orders.id')
            ->where('payments.status', Payment::CONFIRMED)
            ->groupBy('payments.method')->selectRaw('payments.method AS method, SUM(payments.amount) AS amount')->get();

        foreach ($received as $row) {
            $methods[$row->method] = $this->decimal($row->amount);
        }

        foreach ($this->refunds($branchIds, $from, $to)->groupBy('method')->selectRaw('method, SUM(amount) AS amount')->get() as $row) {
            $methods[$row->method] = ($methods[$row->method] ?? BigDecimal::of(0))->minus($this->decimal($row->amount));
        }

        return [
            ...$this->headline($branchIds, $from, $to),
            'voided' => DB::table('refunds')->whereIn('branch_id', $branchIds)->whereBetween('business_date', [$from, $to])
                ->where('status', Refund::APPROVED)->where('type', Refund::VOID)->count(),
            'cancelled' => DB::table('orders')->whereIn('branch_id', $branchIds)->whereBetween('business_date', [$from, $to])
                ->whereNull('paid_at')->whereNotNull('cancelled_at')->count(),
            'payment_methods' => collect($methods)->map(fn (BigDecimal $amount, string $method): array => [
                'method' => $method, 'amount' => (string) $amount->toScale(2),
            ])->values(),
            'top_products' => $this->sales($branchIds, $from, $to)->join('order_items', 'order_items.order_id', '=', 'orders.id')
                ->groupBy('order_items.product_name', 'order_items.variant_name')
                ->selectRaw('order_items.product_name AS product, order_items.variant_name AS variant,
                    SUM(order_items.quantity) AS quantity, SUM(order_items.line_total) AS amount')
                ->orderByDesc('quantity')->orderByDesc('amount')->limit(10)->get()
                ->map(fn (object $row): array => [
                    'product' => $row->product, 'variant' => $row->variant,
                    'quantity' => (int) $row->quantity, 'amount' => $this->money($row->amount),
                ]),
            'branches' => $this->sales($branchIds, $from, $to)->join('branches', 'branches.id', '=', 'orders.branch_id')
                ->groupBy('branches.id', 'branches.name')
                ->selectRaw('branches.name AS name, COUNT(*) AS orders, SUM(orders.total) AS collected')
                ->orderByDesc('collected')->get()
                ->map(fn (object $row): array => ['name' => $row->name, 'orders' => (int) $row->orders, 'collected' => $this->money($row->collected)]),
        ];
    }

    /**
     * Paid orders in the range, voided ones left out.
     *
     * @param  list<int>  $branchIds
     */
    private function sales(array $branchIds, string $from, string $to): Builder
    {
        return DB::table('orders')
            ->whereIn('orders.branch_id', $branchIds)
            ->whereBetween('orders.business_date', [$from, $to])
            ->whereNotNull('orders.paid_at')
            ->where('orders.payment_status', '!=', PaymentStatus::Voided->value);
    }

    /**
     * Approved refunds in the range (not voids).
     *
     * @param  list<int>  $branchIds
     */
    private function refunds(array $branchIds, string $from, string $to): Builder
    {
        return DB::table('refunds')
            ->whereIn('refunds.branch_id', $branchIds)
            ->whereBetween('refunds.business_date', [$from, $to])
            ->where('refunds.status', Refund::APPROVED)
            ->where('refunds.type', Refund::REFUND);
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
