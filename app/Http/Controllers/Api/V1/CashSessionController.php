<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Workforce\Actions\CloseCashSession;
use App\Domain\Workforce\Actions\OpenCashSession;
use App\Domain\Workforce\Actions\RecordCashMovement;
use App\Domain\Workforce\Models\CashRegister;
use App\Domain\Workforce\Models\CashSession;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CashMovementRequest;
use App\Http\Resources\CashSessionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CashSessionController extends Controller
{
    public function index(Request $request, Branch $branch): AnonymousResourceCollection
    {
        Gate::authorize(Permission::CashOperate->value);
        $user = $this->actor($request);

        return CashSessionResource::collection(CashSession::query()
            ->where('branch_id', $branch->id)
            ->unless($user->can(Permission::CashManage->value), fn ($query) => $query->where('user_id', $user->id))
            ->with('register', 'cashier', 'closer')
            ->latest('id')
            ->paginate($this->perPage($request)));
    }

    /** The caller's open session in this branch, or null. */
    public function current(Request $request, Branch $branch): JsonResponse
    {
        Gate::authorize(Permission::CashOperate->value);

        $session = CashSession::query()->where('branch_id', $branch->id)->where('open_user_id', $this->actor($request)->id)->first();

        return response()->json(['data' => $session === null ? null : $this->present($session)]);
    }

    public function open(Request $request, Branch $branch, OpenCashSession $open): JsonResponse
    {
        Gate::authorize(Permission::CashOperate->value);
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer', Rule::exists('cash_registers', 'id')->where('branch_id', $branch->id)],
            'opening_float' => ['required', 'numeric', 'decimal:0,2', 'between:0,999999999'],
        ]);

        $session = $open($branch, CashRegister::query()->findOrFail($request->integer('cash_register_id')), $this->actor($request), (string) $data['opening_float']);

        return response()->json(['data' => $this->present($session)], 201);
    }

    public function show(Request $request, Branch $branch, CashSession $cashSession): JsonResponse
    {
        $this->ensureAccess($request, $branch, $cashSession);

        return response()->json(['data' => $this->present($cashSession)]);
    }

    public function storeMovement(CashMovementRequest $request, Branch $branch, CashSession $cashSession, RecordCashMovement $record): JsonResponse
    {
        $this->ensureAccess($request, $branch, $cashSession);

        $record(
            $cashSession,
            $this->actor($request),
            $request->string('type')->value(),
            (string) $request->string('amount'),
            $request->string('reason')->value(),
            $request->string('idempotency_key')->value(),
        );

        return response()->json(['data' => $this->present($cashSession->refresh())], 201);
    }

    public function close(Request $request, Branch $branch, CashSession $cashSession, CloseCashSession $close): JsonResponse
    {
        $this->ensureAccess($request, $branch, $cashSession);
        $data = $request->validate([
            'counted_cash' => ['required', 'numeric', 'decimal:0,2', 'between:0,999999999999'],
            'closing_note' => ['nullable', 'string', 'max:255'],
        ]);

        $close($cashSession, $this->actor($request), (string) $data['counted_cash'], $data['closing_note'] ?? null);

        return response()->json(['data' => $this->present($cashSession->refresh())]);
    }

    /** Someone else's session does not exist for a cashier. */
    private function ensureAccess(Request $request, Branch $branch, CashSession $session): void
    {
        Gate::authorize(Permission::CashOperate->value);
        abort_unless($session->branch_id === $branch->id && $session->isAccessibleBy($this->actor($request)), 404);
    }

    private function present(CashSession $session): CashSessionResource
    {
        return new CashSessionResource($session->load('register', 'cashier', 'closer', 'movements.user'));
    }
}
