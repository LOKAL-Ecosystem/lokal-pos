<?php

namespace App\Http\Resources;

use App\Domain\Finance\Actions\ExpenseWorkflow;
use App\Domain\Finance\Enums\ExpenseStatus;
use App\Domain\Finance\Models\Attachment;
use App\Domain\Finance\Models\Expense;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\RoleName;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Expense
 */
class ExpenseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $pending = $this->status === ExpenseStatus::Pending;
        $mayApprove = $user !== null && $user->can(Permission::ExpensesApprove->value)
            && ($this->created_by !== $user->id || $user->isOwner())
            && ($user->isOwner() || $user->hasRole(RoleName::Admin->value) || ! BigDecimal::of($this->amount)->isGreaterThan(ExpenseWorkflow::MANAGER_LIMIT));

        return [
            'id' => $this->id,
            'expense_date' => $this->expense_date->toDateString(),
            'category_id' => $this->expense_category_id,
            'category' => $this->category->name,
            'amount' => $this->amount,
            'description' => $this->description,
            'payee' => $this->payee,
            'status' => $this->status->value,
            'created_by' => $this->creator->name,
            'created_at' => $this->created_at->toIso8601String(),
            'decided_by' => $this->decider?->name,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'decision_note' => $this->decision_note,
            'attachments' => $this->attachments->map(fn (Attachment $file): array => [
                'id' => $file->id,
                'name' => $file->original_name,
                'mime' => $file->mime,
                'size' => $file->size,
            ]),
            'can' => [
                'edit' => $pending && $user?->can(Permission::ExpensesManage->value),
                'approve' => $pending && $mayApprove,
                'reject' => $pending && $user !== null && $user->can(Permission::ExpensesApprove->value),
            ],
        ];
    }
}
