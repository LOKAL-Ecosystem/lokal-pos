<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Purchasing\Enums\PurchaseStatus;
use App\Domain\Purchasing\Models\Supplier;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SupplierRequest;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SupplierController extends Controller
{
    /** Not paginated: a business buys from a few dozen suppliers at most. */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize(Permission::PurchasingManage->value);

        return response()->json(['data' => Supplier::query()
            ->visibleTo($this->actor($request))
            ->orderBy('name')
            ->get()
            ->map($this->present(...))]);
    }

    public function store(SupplierRequest $request): JsonResponse
    {
        $supplier = new Supplier;
        $supplier->organization_id = $this->actor($request)->organization_id;

        return $this->save($supplier, $request, 201);
    }

    public function update(SupplierRequest $request, Supplier $supplier): JsonResponse
    {
        return $this->save($supplier, $request, 200);
    }

    public function destroy(Supplier $supplier): Response
    {
        Gate::authorize(Permission::PurchasingManage->value);
        $open = [PurchaseStatus::Draft, PurchaseStatus::Ordered, PurchaseStatus::PartiallyReceived];
        abort_if($supplier->purchaseOrders()->whereIn('status', $open)->exists(), 409, 'Pemasok masih punya pesanan yang berjalan.');

        DB::transaction(function () use ($supplier): void {
            $supplier->delete();
            Audit::record('supplier.deleted', $supplier, ['name' => $supplier->name]);
        });

        return response()->noContent();
    }

    private function save(Supplier $supplier, SupplierRequest $request, int $status): JsonResponse
    {
        DB::transaction(function () use ($supplier, $request): void {
            $supplier->fill($request->validated());
            Audit::save($supplier, 'supplier');
        });

        return response()->json(['data' => $this->present($supplier)], $status);
    }

    /** @return array<string, mixed> */
    private function present(Supplier $supplier): array
    {
        return $supplier->only(['id', 'name', 'contact_name', 'phone', 'email', 'address', 'notes', 'is_active']);
    }
}
