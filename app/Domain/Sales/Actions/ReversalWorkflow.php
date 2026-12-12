<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Customers\Actions\LoyaltyLedger;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Actions\StockLedger;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Notifications\Notifier;
use App\Domain\Sales\Enums\OrderStatus;
use App\Domain\Sales\Enums\PaymentMethod;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\Payment;
use App\Domain\Sales\Models\Refund;
use App\Domain\Workforce\Models\CashSession;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Void and refund. A cashier asks; someone with sales.reverse approves, or does
 * it in one go. Locks are always taken drawer first, then order, as at checkout.
 */
class ReversalWorkflow
{
    private const SALE_DRAWER_CLOSED = 'Sesi kas penjualan ini sudah ditutup, jadi tidak bisa di-void. Gunakan refund.';

    public function __construct(private RefundAmounts $amounts, private StockLedger $ledger, private LoyaltyLedger $loyalty, private Notifier $notifier) {}

    /**
     * @param  array{type: string, reason: string, method?: string|null, reference?: string|null, items?: list<array{order_item_id: int|string, quantity?: int|string, restock?: bool}>}  $input
     * @return array{Refund, bool} the document, and whether this request created it
     */
    public function request(Order $order, Branch $branch, User $user, array $input, string $key): array
    {
        $hash = hash('sha256', (string) json_encode($input));

        if ($done = $this->recorded($order, $key, $hash)) {
            return [$done, false];
        }

        $direct = $user->can(Permission::SalesReverse->value);
        $drawer = $direct ? $this->drawerFor($order, $branch, $input['type'], $input['method'] ?? null, $user->id) : null;

        return DB::transaction(function () use ($order, $branch, $user, $input, $key, $hash, $direct, $drawer): array {
            $session = $drawer === null ? null : CashSession::query()->lockForUpdate()->findOrFail($drawer);
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($done = $this->recorded($locked, $key, $hash)) {
                return [$done, false];
            }

            $refund = $this->create($locked, $branch, $user, $input, $key, $hash);

            if ($direct) {
                $this->execute($refund, $locked, $branch, $user, $session);
            } else {
                Audit::record('order.'.$refund->type.'_requested', $locked, [], ['reason' => $refund->reason, 'amount' => $refund->amount], $branch->id, $user);
                $this->notifier->reversalPending($refund);
            }

            return [$refund, true];
        }, attempts: 3);
    }

    /** @param list<int> $restock ids of the lines whose goods go back to stock */
    public function approve(Refund $refund, Branch $branch, User $user, array $restock): Refund
    {
        $refund->refresh();

        if ($refund->status === Refund::APPROVED) {
            return $refund;
        }

        $drawer = $this->drawerFor($refund->order, $branch, $refund->type, $refund->method?->value, $refund->requested_by);

        return DB::transaction(function () use ($refund, $branch, $user, $restock, $drawer): Refund {
            $session = $drawer === null ? null : CashSession::query()->lockForUpdate()->findOrFail($drawer);
            $order = Order::query()->lockForUpdate()->findOrFail($refund->order_id);
            $locked = Refund::query()->lockForUpdate()->findOrFail($refund->id);

            if ($locked->status === Refund::APPROVED) {
                return $locked;
            }

            abort_unless($locked->status === Refund::PENDING, 409, 'Pengajuan ini sudah ditolak.');

            // The approver decides what goes back on the shelf.
            foreach ($locked->items as $item) {
                $item->update(['restock' => in_array($item->id, $restock, true)]);
            }

            $this->execute($locked, $order, $branch, $user, $session);
            $this->notifier->reversalDecided($locked);

            return $locked;
        }, attempts: 3);
    }

    public function reject(Refund $refund, Branch $branch, User $user, string $note): Refund
    {
        return DB::transaction(function () use ($refund, $branch, $user, $note): Refund {
            $locked = Refund::query()->lockForUpdate()->findOrFail($refund->id);
            abort_unless($locked->status === Refund::PENDING, 409, 'Pengajuan ini sudah diputuskan.');

            $locked->update([
                'status' => Refund::REJECTED,
                'pending_order_id' => null,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);
            Audit::record('order.'.$locked->type.'_rejected', $locked->order, [], ['note' => $note], $branch->id, $user);
            $this->notifier->reversalDecided($locked);

            return $locked;
        });
    }

    private function recorded(Order $order, string $key, string $hash): ?Refund
    {
        $refund = Refund::query()->where('order_id', $order->id)->where('idempotency_key', $key)->first();
        abort_if($refund !== null && $refund->request_hash !== $hash, 409, 'Idempotency-Key sudah dipakai untuk data lain.');

        return $refund;
    }

    /**
     * The drawer that must be locked: the sale's own for a void, otherwise the one
     * of whoever stands with the customer. Non-cash refunds touch none.
     */
    private function drawerFor(Order $order, Branch $branch, string $type, ?string $method, int $cashierId): ?int
    {
        if ($type === Refund::VOID) {
            return $order->cash_register_session_id;
        }

        if ($method !== PaymentMethod::Cash->value) {
            return null;
        }

        $id = CashSession::query()->where('branch_id', $branch->id)->where('open_user_id', $cashierId)->value('id');
        abort_if($id === null, 409, 'Refund tunai keluar dari laci pengaju, dan lacinya tidak terbuka. Buka kas dulu.');

        return (int) $id;
    }

    /** @param array{type: string, reason: string, method?: string|null, reference?: string|null, items?: list<array{order_item_id: int|string, quantity?: int|string, restock?: bool}>} $input */
    private function create(Order $order, Branch $branch, User $user, array $input, string $key, string $hash): Refund
    {
        $void = $input['type'] === Refund::VOID;
        $this->ensureReversible($order, $input['type']);
        abort_if(Refund::query()->where('pending_order_id', $order->id)->exists(), 409, 'Masih ada pengajuan void atau refund yang menunggu untuk pesanan ini.');

        $order->load('items', 'payments');
        $asked = collect($input['items'] ?? [])->keyBy(fn (array $line): int => (int) $line['order_item_id']);

        if ($asked->keys()->diff($order->items->modelKeys())->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => 'Item tidak ada di pesanan ini.']);
        }

        // A void is the whole sale; a refund is what was picked.
        $quantities = $void
            ? $order->items->pluck('quantity', 'id')->all()
            : $asked->map(fn (array $line): int => (int) ($line['quantity'] ?? 0))->filter()->all();

        if ($quantities === []) {
            throw ValidationException::withMessages(['items' => 'Pilih item yang dikembalikan.']);
        }

        if ($void) {
            $amounts = [
                'amount' => BigDecimal::of($order->total),
                'rounding' => BigDecimal::of(0),
                'net' => BigDecimal::of($order->netSales()),
                'service' => BigDecimal::of($order->service_charge),
                'tax' => BigDecimal::of($order->tax_amount),
            ];
        } else {
            $amounts = ($this->amounts)($order, $quantities, PaymentMethod::from((string) ($input['method'] ?? '')), $branch->cash_rounding);
        }

        $money = fn (BigDecimal $value): string => (string) $value->toScale(2, RoundingMode::HalfUp);

        $refund = Refund::query()->create([
            'organization_id' => $order->organization_id,
            'branch_id' => $order->branch_id,
            'order_id' => $order->id,
            'pending_order_id' => $order->id,
            'type' => $input['type'],
            'status' => Refund::PENDING,
            'reason' => $input['reason'],
            'method' => $void ? null : ($input['method'] ?? null),
            'reference' => $input['reference'] ?? null,
            'amount' => $money($amounts['amount']),
            'rounding' => $money($amounts['rounding']),
            'net_value' => $money($amounts['net']),
            'service_value' => $money($amounts['service']),
            'tax_value' => $money($amounts['tax']),
            'requested_by' => $user->id,
            'idempotency_key' => $key,
            'request_hash' => $hash,
        ]);

        foreach ($quantities as $itemId => $quantity) {
            $refund->items()->create([
                'order_item_id' => $itemId,
                'quantity' => $quantity,
                'restock' => (bool) ($asked->get($itemId)['restock'] ?? false),
            ]);
        }

        return $refund;
    }

    private function ensureReversible(Order $order, string $type): void
    {
        abort_if($order->paid_at === null, 409, 'Pesanan belum dibayar. Batalkan saja.');
        abort_if($order->payment_status === PaymentStatus::Voided, 409, 'Pesanan ini sudah di-void.');
        abort_if($order->payment_status === PaymentStatus::Refunded, 409, 'Pesanan ini sudah direfund seluruhnya.');

        if ($type === Refund::VOID) {
            abort_if($order->payment_status !== PaymentStatus::Paid, 409, 'Sudah ada refund, jadi tidak bisa di-void.');
            abort_unless(CashSession::query()->whereKey($order->cash_register_session_id)->whereNull('closed_at')->exists(), 409, self::SALE_DRAWER_CLOSED);
        }
    }

    private function execute(Refund $refund, Order $order, Branch $branch, User $user, ?CashSession $session): void
    {
        $this->ensureReversible($order, $refund->type);

        if ($refund->type === Refund::VOID) {
            abort_unless($session !== null && $session->isOpen(), 409, self::SALE_DRAWER_CLOSED);
            $cash = $order->payments()->where('method', PaymentMethod::Cash)->where('status', Payment::CONFIRMED)->get()
                ->reduce(fn (BigDecimal $sum, Payment $p) => $sum->plus($p->amount), BigDecimal::of(0));
            $this->ensureCashInDrawer($session, $cash);
        } elseif ($refund->method === PaymentMethod::Cash) {
            abort_unless($session !== null && $session->isOpen(), 409, 'Laci sudah ditutup. Ajukan ulang refund.');
            $this->ensureCashInDrawer($session, BigDecimal::of($refund->amount));
            $refund->cash_register_session_id = $session->id;
        }

        $refund->restocked_cost = (string) $this->restock($refund, $order, $branch, $user)->toScale(2, RoundingMode::HalfUp);
        $refund->fill([
            'status' => Refund::APPROVED,
            'pending_order_id' => null,
            'decided_by' => $user->id,
            'decided_at' => now(),
            'business_date' => now()->setTimezone($branch->timezone ?? $branch->organization->timezone)->toDateString(),
        ])->save();

        if ($refund->type === Refund::VOID) {
            // Voided payments no longer count towards the drawer or the sales.
            $order->payments()->update(['status' => Payment::VOIDED]);
            $order->update(['payment_status' => PaymentStatus::Voided, 'status' => OrderStatus::Cancelled, 'cancelled_at' => now()]);
        } else {
            $returned = array_sum($this->amounts->refunded($order));
            $sold = (int) $order->items()->sum('quantity');
            $order->update(['payment_status' => $returned >= $sold ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded]);
        }

        $this->loyalty->reverse($order, $refund, $user);

        Audit::record($refund->type === Refund::VOID ? 'order.voided' : 'order.refunded', $order, [], [
            'reason' => $refund->reason,
            'amount' => $refund->amount,
            'requested_by' => $refund->requested_by,
        ], $branch->id, $user);
    }

    private function ensureCashInDrawer(CashSession $session, BigDecimal $amount): void
    {
        $held = $session->totals()['expected'];

        if ($amount->isGreaterThan($held)) {
            throw ValidationException::withMessages(['method' => 'Uang di laci tidak cukup (Rp'.number_format($held->toFloat(), 0, ',', '.').').']);
        }
    }

    /**
     * Puts the ingredients of the restocked units back, at the cost they left at.
     *
     * @return BigDecimal the value that came back
     */
    private function restock(Refund $refund, Order $order, Branch $branch, User $user): BigDecimal
    {
        // Units returned before this document: their share is already accounted for.
        $before = $this->amounts->refunded($order);
        $order->load('items.consumptions');
        $back = [];
        $costs = [];

        foreach ($refund->items()->get() as $line) {
            if (! $line->restock) {
                continue;
            }

            $item = $order->items->firstWhere('id', $line->order_item_id);
            $returned = $before[$line->order_item_id] ?? 0;

            foreach ($item->consumptions ?? [] as $used) {
                $upTo = fn (int $units): BigDecimal => BigDecimal::of($used->quantity)->multipliedBy($units)->dividedBy($item->quantity, 3, RoundingMode::HalfUp);
                $share = $upTo($returned + $line->quantity)->minus($upTo($returned));

                $back[$used->ingredient_id] = ($back[$used->ingredient_id] ?? BigDecimal::of(0))->plus($share);
                $costs[$used->ingredient_id] = BigDecimal::of($used->unit_cost);
            }
        }

        $lines = [];
        $value = BigDecimal::of(0);

        foreach ($back as $ingredient => $quantity) {
            if ($quantity->isZero()) {
                continue;
            }

            $cost = $costs[$ingredient];
            // An ingredient that was never priced must not pull the average to zero.
            $lines[] = ['ingredient_id' => $ingredient, 'quantity' => $quantity, 'unit_cost' => $cost->isZero() ? null : $cost];
            $value = $value->plus($quantity->multipliedBy($cost));
        }

        if ($lines !== []) {
            $this->ledger->post($branch, MovementType::SaleReversal, $refund, $user, $lines, $refund->reason);
        }

        return $value;
    }
}
