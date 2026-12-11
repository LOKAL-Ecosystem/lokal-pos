<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Workforce\Models\CashRegister;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CashRegisterRequest;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CashRegisterController extends Controller
{
    public function index(Branch $branch): JsonResponse
    {
        Gate::authorize(Permission::CashOperate->value);

        return response()->json(['data' => CashRegister::query()
            ->where('branch_id', $branch->id)
            ->with('openSession.cashier')
            ->orderBy('name')
            ->get()
            ->map($this->present(...))]);
    }

    public function store(CashRegisterRequest $request, Branch $branch): JsonResponse
    {
        $register = new CashRegister([...$request->validated(), 'organization_id' => $branch->organization_id, 'branch_id' => $branch->id]);
        DB::transaction(fn () => Audit::save($register, 'cash_register', $branch->id));

        return response()->json(['data' => $this->present($register)], 201);
    }

    public function update(CashRegisterRequest $request, Branch $branch, CashRegister $cashRegister): JsonResponse
    {
        abort_unless($cashRegister->branch_id === $branch->id, 404);

        DB::transaction(function () use ($request, $branch, $cashRegister): void {
            $locked = CashRegister::query()->lockForUpdate()->findOrFail($cashRegister->id);
            $locked->fill($request->validated());
            abort_if(! $locked->is_active && $locked->openSession()->exists(), 409, 'Tutup dulu sesi kas yang masih terbuka.');
            Audit::save($locked, 'cash_register', $branch->id);
        });

        return response()->json(['data' => $this->present($cashRegister->refresh())]);
    }

    /** @return array<string, mixed> */
    private function present(CashRegister $register): array
    {
        return [
            'id' => $register->id,
            'name' => $register->name,
            'is_active' => $register->is_active,
            'in_use_by' => $register->openSession?->cashier->name,
        ];
    }
}
