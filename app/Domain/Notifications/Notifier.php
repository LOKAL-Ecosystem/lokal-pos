<?php

namespace App\Domain\Notifications;

use App\Domain\Finance\Actions\ExpenseWorkflow;
use App\Domain\Finance\Enums\ExpenseStatus;
use App\Domain\Finance\Models\Expense;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Enums\AdjustmentStatus;
use App\Domain\Inventory\Enums\TransferStatus;
use App\Domain\Inventory\Models\Ingredient;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Sales\Models\Refund;
use App\Domain\Workforce\Models\CashSession;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tells the right people when something waits for them or was decided for them.
 *
 * Every notice is sent after the surrounding transaction commits, so a rolled
 * back action announces nothing, and a failure to notify never undoes the
 * action: it is reported and the request still succeeds. The person who acted
 * is never told about their own action.
 */
class Notifier
{
    public function expensePending(Expense $expense): void
    {
        $this->later(function () use ($expense): void {
            $expense->loadMissing('creator');
            $big = BigDecimal::of($expense->amount)->isGreaterThan(ExpenseWorkflow::MANAGER_LIMIT);

            $this->toPermitted(
                $expense->branch_id,
                Permission::ExpensesApprove,
                new Alert(
                    'expense.pending',
                    'Pengeluaran menunggu persetujuan',
                    "{$expense->creator->name} mencatat {$this->money($expense->amount)} untuk {$expense->description} di {$this->branchName($expense->branch_id)}.",
                    "/expenses/{$expense->id}",
                    $expense->branch_id,
                ),
                except: $expense->created_by,
                // Above the manager limit only those who may approve it are asked.
                narrow: $big ? fn (Builder $users) => $users->role([RoleName::Owner->value, RoleName::Admin->value]) : null,
            );
        });
    }

    public function expenseDecided(Expense $expense): void
    {
        $this->later(function () use ($expense): void {
            $expense->load('decider');
            $approved = $expense->status === ExpenseStatus::Approved;
            $what = "{$this->money($expense->amount)} untuk {$expense->description}";

            $this->toUser($expense->created_by, new Alert(
                $approved ? 'expense.approved' : 'expense.rejected',
                $approved ? 'Pengeluaran disetujui' : 'Pengeluaran ditolak',
                $approved
                    ? "{$what} disetujui {$expense->decider?->name}."
                    : "{$what} ditolak {$expense->decider?->name}: {$expense->decision_note}",
                "/expenses/{$expense->id}",
                $expense->branch_id,
            ), except: $expense->decided_by);
        });
    }

    public function adjustmentPending(StockAdjustment $adjustment): void
    {
        $this->later(function () use ($adjustment): void {
            $adjustment->loadMissing('requester');

            $this->toPermitted($adjustment->branch_id, Permission::InventoryApprove, new Alert(
                'stock_adjustment.pending',
                'Penyesuaian stok menunggu persetujuan',
                "{$adjustment->requester->name} mengajukan penyesuaian di {$this->branchName($adjustment->branch_id)}: {$adjustment->reason}",
                "/stock/adjustments/{$adjustment->id}",
                $adjustment->branch_id,
            ), except: $adjustment->requested_by);
        });
    }

    public function adjustmentDecided(StockAdjustment $adjustment): void
    {
        $this->later(function () use ($adjustment): void {
            $adjustment->load('decider');
            $approved = $adjustment->status === AdjustmentStatus::Approved;

            $this->toUser($adjustment->requested_by, new Alert(
                $approved ? 'stock_adjustment.approved' : 'stock_adjustment.rejected',
                $approved ? 'Penyesuaian stok disetujui' : 'Penyesuaian stok ditolak',
                $approved
                    ? "Penyesuaian \"{$adjustment->reason}\" disetujui {$adjustment->decider?->name} dan sudah masuk ke stok."
                    : "Penyesuaian \"{$adjustment->reason}\" ditolak {$adjustment->decider?->name}: {$adjustment->decision_note}",
                "/stock/adjustments/{$adjustment->id}",
                $adjustment->branch_id,
            ), except: $adjustment->decided_by);
        });
    }

    public function opnameSubmitted(StockOpname $opname, User $by): void
    {
        $this->later(function () use ($opname, $by): void {
            $this->toPermitted($opname->branch_id, Permission::InventoryApprove, new Alert(
                'stock_opname.submitted',
                'Opname menunggu persetujuan',
                "{$by->name} mengajukan hasil opname di {$this->branchName($opname->branch_id)}.",
                "/stock/opnames/{$opname->id}",
                $opname->branch_id,
            ), except: $by->id);
        });
    }

    public function opnameApproved(StockOpname $opname, User $by): void
    {
        $this->later(function () use ($opname, $by): void {
            $this->toUser($opname->submitted_by, new Alert(
                'stock_opname.approved',
                'Opname disetujui',
                "Hasil opname di {$this->branchName($opname->branch_id)} disetujui {$by->name} dan sudah masuk ke stok.",
                "/stock/opnames/{$opname->id}",
                $opname->branch_id,
            ), except: $by->id);
        });
    }

    /** Asked of the branch that has the stock. */
    public function transferPending(StockTransfer $transfer): void
    {
        $this->later(function () use ($transfer): void {
            $transfer->loadMissing('requester', 'from', 'to');

            $this->toPermitted($transfer->from_branch_id, Permission::InventoryApprove, new Alert(
                'stock_transfer.pending',
                'Permintaan transfer stok',
                "{$transfer->requester->name} dari {$transfer->to->name} meminta stok dari {$transfer->from->name}.",
                "/stock/transfers/{$transfer->id}",
                $transfer->from_branch_id,
            ), except: $transfer->requested_by);
        });
    }

    /** Told to the one who asked, in the branch that asked. */
    public function transferDecided(StockTransfer $transfer, User $by): void
    {
        $this->later(function () use ($transfer, $by): void {
            $transfer->loadMissing('from');
            $approved = $transfer->status === TransferStatus::Approved;

            $this->toUser($transfer->requested_by, new Alert(
                $approved ? 'stock_transfer.approved' : 'stock_transfer.rejected',
                $approved ? 'Transfer stok disetujui' : 'Transfer stok ditolak',
                $approved
                    ? "{$transfer->from->name} menyetujui permintaan Anda. Stok akan dikirim."
                    : "{$transfer->from->name} menolak permintaan Anda: {$transfer->decision_note}",
                "/stock/transfers/{$transfer->id}",
                $transfer->to_branch_id,
            ), except: $by->id);
        });
    }

    /** The receiving branch has to confirm what arrived. */
    public function transferShipped(StockTransfer $transfer, User $by): void
    {
        $this->later(function () use ($transfer, $by): void {
            $transfer->loadMissing('from');

            $this->toPermitted($transfer->to_branch_id, Permission::InventoryManage, new Alert(
                'stock_transfer.shipped',
                'Transfer stok dikirim',
                "Stok dari {$transfer->from->name} sedang dikirim. Catat penerimaannya setelah barang sampai.",
                "/stock/transfers/{$transfer->id}",
                $transfer->to_branch_id,
            ), except: $by->id);
        });
    }

    public function reversalPending(Refund $refund): void
    {
        $this->later(function () use ($refund): void {
            $refund->loadMissing('order', 'requester');
            $void = $refund->type === Refund::VOID;
            $order = $refund->order->receipt_number ?? $refund->order->order_number;

            $this->toPermitted($refund->branch_id, Permission::SalesReverse, new Alert(
                $void ? 'void.pending' : 'refund.pending',
                $void ? 'Void menunggu persetujuan' : 'Refund menunggu persetujuan',
                "{$refund->requester->name} mengajukan ".($void ? 'void' : 'refund')." {$order} sebesar {$this->money($refund->amount)}: {$refund->reason}",
                '/pos/receipts',
                $refund->branch_id,
            ), except: $refund->requested_by);
        });
    }

    public function reversalDecided(Refund $refund): void
    {
        $this->later(function () use ($refund): void {
            $refund->load('order', 'decider');
            $void = $refund->type === Refund::VOID;
            $approved = $refund->status === Refund::APPROVED;
            $word = $void ? 'Void' : 'Refund';
            $order = $refund->order->receipt_number ?? $refund->order->order_number;

            $this->toUser($refund->requested_by, new Alert(
                ($void ? 'void.' : 'refund.').($approved ? 'approved' : 'rejected'),
                $word.($approved ? ' disetujui' : ' ditolak'),
                $approved
                    ? "{$word} {$order} disetujui {$refund->decider?->name}."
                    : "{$word} {$order} ditolak {$refund->decider?->name}: {$refund->decision_note}",
                '/pos/receipts',
                $refund->branch_id,
            ), except: $refund->decided_by);
        });
    }

    /**
     * Ingredients that have just fallen to or below their minimum (or below zero).
     * Told once when the line is crossed, not on every sale after it.
     *
     * @param  list<int>  $ingredientIds
     */
    public function lowStock(Branch $branch, array $ingredientIds): void
    {
        if ($ingredientIds === []) {
            return;
        }

        $this->later(function () use ($branch, $ingredientIds): void {
            $names = Ingredient::withTrashed()->whereKey($ingredientIds)->orderBy('name')->pluck('name')->all();

            $this->toPermitted($branch->id, Permission::InventoryManage, new Alert(
                'stock.low',
                'Stok menipis',
                implode(', ', $names)." di {$branch->name} sudah mencapai batas minimum.",
                '/stock',
                $branch->id,
            ));
        });
    }

    /** A drawer that did not match what it should have held. */
    public function cashDifference(CashSession $session): void
    {
        if ($session->difference === null || BigDecimal::of($session->difference)->isZero()) {
            return;
        }

        $this->later(function () use ($session): void {
            $session->loadMissing('register', 'cashier');
            $difference = BigDecimal::of((string) $session->difference);
            $sign = $difference->isNegative() ? 'kurang' : 'lebih';

            $this->toPermitted($session->branch_id, Permission::CashManage, new Alert(
                'cash.difference',
                'Selisih kas',
                "Kas {$session->register->name} ({$session->cashier->name}) di {$this->branchName($session->branch_id)} ditutup {$sign} {$this->money($difference->abs())}.",
                "/cash/sessions/{$session->id}",
                $session->branch_id,
            ), except: $session->closed_by);
        });
    }

    /**
     * Active users of the business who hold the permission and work at the branch
     * (owners see every branch).
     *
     * @param  (Closure(Builder<User>): mixed)|null  $narrow
     */
    private function toPermitted(int $branchId, Permission $permission, Alert $alert, ?int $except = null, ?Closure $narrow = null): void
    {
        $branch = Branch::query()->find($branchId);

        if ($branch === null) {
            return;
        }

        $users = User::query()
            ->where('organization_id', $branch->organization_id)
            ->where('is_active', true)
            ->permission($permission->value)
            ->where(fn (Builder $users) => $users
                ->role(RoleName::Owner->value)
                ->orWhereHas('employee.branches', fn (Builder $branches) => $branches->where('branches.id', $branchId)))
            ->when($except !== null, fn (Builder $users) => $users->whereKeyNot($except))
            ->when($narrow !== null, $narrow)
            ->get();

        Notification::send($users, $alert);
    }

    private function toUser(?int $userId, Alert $alert, ?int $except = null): void
    {
        if ($userId === null || $userId === $except) {
            return;
        }

        $user = User::query()->where('is_active', true)->find($userId);
        $user?->notify($alert);
    }

    private function later(Closure $send): void
    {
        DB::afterCommit(function () use ($send): void {
            try {
                $send();
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    private function branchName(int $branchId): string
    {
        return (string) Branch::query()->whereKey($branchId)->value('name');
    }

    private function money(BigDecimal|string $amount): string
    {
        $amount = BigDecimal::of($amount);

        return ($amount->isNegative() ? '-' : '').'Rp'.number_format($amount->abs()->toFloat(), 0, ',', '.');
    }
}
