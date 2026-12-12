<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Finance\Actions\ExpenseWorkflow;
use App\Domain\Finance\Enums\ExpenseStatus;
use App\Domain\Finance\Models\Attachment;
use App\Domain\Finance\Models\Expense;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ExpenseAttachmentRequest;
use App\Http\Requests\Api\V1\ExpenseRequest;
use App\Http\Resources\ExpenseResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Spending of one branch: recorded, then approved or rejected by someone else. */
class ExpenseController extends Controller
{
    private const RELATIONS = ['category', 'creator', 'decider', 'attachments'];

    public function index(Request $request, Branch $branch): AnonymousResourceCollection
    {
        Gate::authorize(Permission::ExpensesManage->value);
        $status = $request->query('status');

        return ExpenseResource::collection(Expense::query()
            ->where('branch_id', $branch->id)
            ->when(is_string($status) && ExpenseStatus::tryFrom($status) !== null, fn ($query) => $query->where('status', $status))
            ->with(self::RELATIONS)
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate($this->perPage($request)));
    }

    public function store(ExpenseRequest $request, Branch $branch, ExpenseWorkflow $workflow): JsonResponse
    {
        [$expense, $created] = $workflow->record($branch, $this->actor($request), $request->expense(), $request->string('idempotency_key')->toString());

        return $this->present($expense)->response()->setStatusCode($created ? 201 : 200);
    }

    public function show(Branch $branch, Expense $expense): JsonResponse
    {
        Gate::authorize(Permission::ExpensesManage->value);
        $this->own($branch, $expense);

        return $this->present($expense)->response();
    }

    public function update(ExpenseRequest $request, Branch $branch, Expense $expense, ExpenseWorkflow $workflow): JsonResponse
    {
        $this->own($branch, $expense);

        return $this->present($workflow->update($expense, $this->actor($request), $request->expense()))->response();
    }

    public function destroy(Request $request, Branch $branch, Expense $expense, ExpenseWorkflow $workflow): Response
    {
        Gate::authorize(Permission::ExpensesManage->value);
        $this->own($branch, $expense);
        $workflow->delete($expense, $this->actor($request));

        return response()->noContent();
    }

    public function approve(Request $request, Branch $branch, Expense $expense, ExpenseWorkflow $workflow): JsonResponse
    {
        Gate::authorize(Permission::ExpensesApprove->value);
        $this->own($branch, $expense);

        return $this->present($workflow->approve($expense, $this->actor($request)))->response();
    }

    public function reject(Request $request, Branch $branch, Expense $expense, ExpenseWorkflow $workflow): JsonResponse
    {
        Gate::authorize(Permission::ExpensesApprove->value);
        $this->own($branch, $expense);
        $note = $request->validate(['note' => ['required', 'string', 'max:255']])['note'];

        return $this->present($workflow->reject($expense, $this->actor($request), $note))->response();
    }

    public function attach(ExpenseAttachmentRequest $request, Branch $branch, Expense $expense, ExpenseWorkflow $workflow): JsonResponse
    {
        $this->own($branch, $expense);
        $workflow->attach($expense, $this->actor($request), $request->file('file'));

        return $this->present($expense)->response()->setStatusCode(201);
    }

    public function detach(Request $request, Branch $branch, Expense $expense, Attachment $attachment, ExpenseWorkflow $workflow): JsonResponse
    {
        Gate::authorize(Permission::ExpensesManage->value);
        $this->own($branch, $expense);
        $this->holds($expense, $attachment);
        $workflow->detach($expense, $attachment, $this->actor($request));

        return $this->present($expense)->response();
    }

    /** Shown in the browser; the file never has a public address. */
    public function file(Branch $branch, Expense $expense, Attachment $attachment): StreamedResponse
    {
        Gate::authorize(Permission::ExpensesManage->value);
        $this->own($branch, $expense);
        $this->holds($expense, $attachment);

        return Storage::disk('local')->response($attachment->path, $attachment->original_name, ['X-Content-Type-Options' => 'nosniff']);
    }

    /** An expense of another branch looks like it does not exist. */
    private function own(Branch $branch, Expense $expense): void
    {
        abort_unless($expense->branch_id === $branch->id, 404);
    }

    private function holds(Expense $expense, Attachment $attachment): void
    {
        abort_unless($attachment->attachable_type === $expense->getMorphClass() && $attachment->attachable_id === $expense->id, 404);
    }

    private function present(Expense $expense): ExpenseResource
    {
        return new ExpenseResource($expense->refresh()->load(self::RELATIONS));
    }
}
