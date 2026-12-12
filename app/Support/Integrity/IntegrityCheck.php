<?php

namespace App\Support\Integrity;

use App\Domain\Sales\Enums\PaymentStatus;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Cross-checks the books against themselves. Every figure the app keeps in two
 * places (a running balance and the ledger behind it) must agree; after heavy or
 * concurrent use any difference means a write went wrong somewhere.
 */
class IntegrityCheck
{
    private const SAMPLE = 5;

    /**
     * @return array<string, array{ok: bool, checked: int, problems: int, examples: list<string>}>
     */
    public function __invoke(): array
    {
        return [
            'stock balance equals its ledger' => $this->stockLedger(),
            'no stock below zero' => $this->negativeStock(),
            'stock ledger chain ends at the balance' => $this->stockChain(),
            'loyalty points equal their ledger' => $this->loyaltyLedger(),
            'paid orders are paid in full, once' => $this->paymentsMatchOrders(),
        ];
    }

    /** @return array{ok: bool, checked: int, problems: int, examples: list<string>} */
    private function stockLedger(): array
    {
        $rows = DB::table('branch_inventories AS b')
            ->leftJoin('stock_movements AS m', fn ($join) => $join->on('m.branch_id', '=', 'b.branch_id')->on('m.ingredient_id', '=', 'b.ingredient_id'))
            ->groupBy('b.id', 'b.branch_id', 'b.ingredient_id', 'b.quantity')
            ->selectRaw('b.branch_id, b.ingredient_id, b.quantity, COALESCE(SUM(m.quantity), 0) AS ledger')
            ->get();

        return $this->verdict($rows->count(), $rows->filter(fn (object $row): bool => ! $this->same($row->quantity, $row->ledger))
            ->map(fn (object $row): string => "branch {$row->branch_id} ingredient {$row->ingredient_id}: balance {$row->quantity}, ledger {$row->ledger}")->values()->all());
    }

    /** @return array{ok: bool, checked: int, problems: int, examples: list<string>} */
    private function negativeStock(): array
    {
        $rows = DB::table('branch_inventories')->where('quantity', '<', 0)->get(['branch_id', 'ingredient_id', 'quantity']);

        return $this->verdict((int) DB::table('branch_inventories')->count(), $rows
            ->map(fn (object $row): string => "branch {$row->branch_id} ingredient {$row->ingredient_id}: {$row->quantity}")->values()->all());
    }

    /** @return array{ok: bool, checked: int, problems: int, examples: list<string>} */
    private function stockChain(): array
    {
        $latest = DB::table('stock_movements')->selectRaw('branch_id, ingredient_id, MAX(id) AS id')->groupBy('branch_id', 'ingredient_id');

        $rows = DB::table('branch_inventories AS b')
            ->joinSub($latest, 'l', fn ($join) => $join->on('l.branch_id', '=', 'b.branch_id')->on('l.ingredient_id', '=', 'b.ingredient_id'))
            ->join('stock_movements AS m', 'm.id', '=', 'l.id')
            ->get(['b.branch_id', 'b.ingredient_id', 'b.quantity', 'm.balance_after']);

        return $this->verdict($rows->count(), $rows->filter(fn (object $row): bool => ! $this->same($row->quantity, $row->balance_after))
            ->map(fn (object $row): string => "branch {$row->branch_id} ingredient {$row->ingredient_id}: balance {$row->quantity}, last entry says {$row->balance_after}")->values()->all());
    }

    /** @return array{ok: bool, checked: int, problems: int, examples: list<string>} */
    private function loyaltyLedger(): array
    {
        $rows = DB::table('loyalty_accounts AS a')
            ->leftJoin('loyalty_transactions AS t', 't.loyalty_account_id', '=', 'a.id')
            ->groupBy('a.id', 'a.points_balance')
            ->selectRaw('a.id, a.points_balance, COALESCE(SUM(t.points), 0) AS ledger')
            ->get();

        return $this->verdict($rows->count(), $rows->filter(fn (object $row): bool => (int) $row->points_balance !== (int) $row->ledger)
            ->map(fn (object $row): string => "account {$row->id}: balance {$row->points_balance}, ledger {$row->ledger}")->values()->all());
    }

    /** @return array{ok: bool, checked: int, problems: int, examples: list<string>} */
    private function paymentsMatchOrders(): array
    {
        $rows = DB::table('orders AS o')
            ->leftJoin('payments AS p', fn ($join) => $join->on('p.order_id', '=', 'o.id')->where('p.status', '=', 'confirmed'))
            ->whereNotNull('o.paid_at')
            ->where('o.payment_status', '!=', PaymentStatus::Voided->value)
            ->groupBy('o.id', 'o.total', 'o.receipt_number')
            ->selectRaw('o.id, o.receipt_number, o.total, COALESCE(SUM(p.amount), 0) AS paid')
            ->get();

        return $this->verdict($rows->count(), $rows->filter(fn (object $row): bool => ! $this->same($row->total, $row->paid))
            ->map(fn (object $row): string => "order {$row->receipt_number}: total {$row->total}, paid {$row->paid}")->values()->all());
    }

    private function same(mixed $a, mixed $b): bool
    {
        return BigDecimal::of((string) $a)->isEqualTo(BigDecimal::of((string) $b));
    }

    /**
     * @param  array<int, string>  $problems
     * @return array{ok: bool, checked: int, problems: int, examples: list<string>}
     */
    private function verdict(int $checked, array $problems): array
    {
        $problems = array_values($problems);

        return ['ok' => $problems === [], 'checked' => $checked, 'problems' => count($problems), 'examples' => array_slice($problems, 0, self::SAMPLE)];
    }
}
