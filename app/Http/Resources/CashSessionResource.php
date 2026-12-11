<?php

namespace App\Http\Resources;

use App\Domain\Workforce\Models\CashMovement;
use App\Domain\Workforce\Models\CashSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CashSession
 */
class CashSessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'register' => $this->register->name,
            'cashier' => $this->cashier->name,
            'is_own' => $this->user_id === $request->user()?->getAuthIdentifier(),
            'is_open' => $this->closed_at === null,
            'opening_float' => $this->opening_float,
            'opened_at' => $this->opened_at->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'closed_by' => $this->closer?->name,
            'expected_cash' => $this->expected_cash,
            'counted_cash' => $this->counted_cash,
            'difference' => $this->difference,
            'closing_note' => $this->closing_note,
        ];

        // Only on the detail view: the running totals and what made them.
        return $this->relationLoaded('movements') ? [...$data, ...$this->detail()] : $data;
    }

    /** @return array<string, mixed> */
    private function detail(): array
    {
        /** @var CashSession $session */
        $session = $this->resource;
        $totals = $session->totals();

        return [
            'cash_sales' => (string) $totals['cash_sales'],
            'cash_refunds' => (string) $totals['cash_refunds'],
            'pay_in' => (string) $totals['pay_in'],
            'pay_out' => (string) $totals['pay_out'],
            'expected_cash' => $session->isOpen() ? (string) $totals['expected'] : $session->expected_cash,
            'movements' => $session->movements->sortByDesc('id')->values()->map(fn (CashMovement $movement): array => [
                'id' => $movement->id,
                'type' => $movement->type,
                'amount' => $movement->amount,
                'reason' => $movement->reason,
                'user' => $movement->user->name,
                'occurred_at' => $movement->occurred_at->toIso8601String(),
            ]),
        ];
    }
}
