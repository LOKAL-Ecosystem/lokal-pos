<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Customers\Actions\LoyaltyLedger;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\LoyaltyTransaction;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Sales\Models\Order;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AdjustPointsRequest;
use App\Http\Requests\Api\V1\CustomerRequest;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CustomerController extends Controller
{
    public function __construct(private readonly LoyaltyLedger $loyalty) {}

    /** The floor searches by name or number; managers may also see those who were switched off. */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize(Permission::CustomersOperate->value);
        $actor = $this->actor($request);
        $request->validate(['search' => ['nullable', 'string', 'max:60'], 'inactive' => ['nullable', 'boolean']]);

        $search = trim($request->string('search')->value());
        $withInactive = $request->boolean('inactive') && $actor->can(Permission::CustomersManage->value);

        $customers = Customer::query()
            ->visibleTo($actor)
            ->when(! $withInactive, fn ($query) => $query->where('is_active', true))
            ->when($search !== '', function ($query) use ($search): void {
                // A number is searched by its digits; a name alone must not match every phone.
                $digits = preg_replace('/\D+/', '', $search);

                $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                    ->when($digits !== '', fn ($q) => $q->orWhere('phone', 'like', "%{$digits}%")));
            })
            ->with('loyalty.level')
            ->orderBy('name')
            ->paginate($this->perPage($request));

        return response()->json([
            'data' => collect($customers->items())->map(fn (Customer $customer): array => $this->present($customer)),
            'meta' => ['current_page' => $customers->currentPage(), 'last_page' => $customers->lastPage(), 'per_page' => $customers->perPage(), 'total' => $customers->total()],
        ]);
    }

    public function store(CustomerRequest $request): JsonResponse
    {
        $customer = new Customer($request->validated());
        $customer->organization_id = $this->actor($request)->organization_id;
        Audit::save($customer, 'customer');

        return response()->json(['data' => $this->present($customer->load('loyalty.level'))], 201);
    }

    public function show(Request $request, Customer $customer): JsonResponse
    {
        Gate::authorize(Permission::CustomersOperate->value);

        return response()->json(['data' => $this->present($customer->load('loyalty.level'), true)]);
    }

    public function update(CustomerRequest $request, Customer $customer): JsonResponse
    {
        $customer->fill($request->validated());
        Audit::save($customer, 'customer');

        return response()->json(['data' => $this->present($customer->load('loyalty.level'), true)]);
    }

    public function destroy(Customer $customer): Response
    {
        Gate::authorize(Permission::CustomersManage->value);
        Audit::record('customer.deleted', $customer, ['name' => $customer->name]);
        $customer->delete();

        return response()->noContent();
    }

    /** Their paid sales, in the branches the caller may see. */
    public function orders(Request $request, Customer $customer): JsonResponse
    {
        Gate::authorize(Permission::CustomersManage->value);
        $branches = Branch::query()->visibleTo($this->actor($request))->pluck('id');

        $orders = Order::query()
            ->where('customer_id', $customer->id)
            ->whereIn('branch_id', $branches)
            ->whereNotNull('paid_at')
            ->with('branch')
            ->latest('paid_at')->latest('id')
            ->paginate($this->perPage($request));

        return response()->json([
            'data' => collect($orders->items())->map(fn (Order $order): array => [
                'id' => $order->id,
                'branch_id' => $order->branch_id,
                'branch' => $order->branch->name,
                'receipt_number' => $order->receipt_number,
                'payment_status' => $order->payment_status,
                'total' => $order->total,
                'points_earned' => $order->loyalty_points_earned,
                'points_redeemed' => $order->loyalty_points_redeemed,
                'paid_at' => $order->paid_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'per_page' => $orders->perPage(), 'total' => $orders->total()],
        ]);
    }

    public function loyalty(Request $request, Customer $customer): JsonResponse
    {
        Gate::authorize(Permission::CustomersManage->value);
        $account = $customer->loyalty;

        $rows = LoyaltyTransaction::query()
            ->where('loyalty_account_id', $account->id ?? 0)
            ->with('order', 'user')
            ->latest('id')
            ->paginate($this->perPage($request));

        return response()->json([
            'data' => collect($rows->items())->map(fn (LoyaltyTransaction $row): array => [
                'id' => $row->id,
                'type' => $row->type,
                'label' => $row->type->label(),
                'points' => $row->points,
                'balance_after' => $row->balance_after,
                'receipt_number' => $row->order?->receipt_number,
                'reason' => $row->reason,
                'by' => $row->user->name,
                'created_at' => $row->created_at->toIso8601String(),
            ]),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'per_page' => $rows->perPage(), 'total' => $rows->total()],
        ]);
    }

    public function adjust(AdjustPointsRequest $request, Customer $customer): JsonResponse
    {
        $data = $request->validated();
        $this->loyalty->adjust($customer, (int) $data['points'], $data['reason'], $this->actor($request), $data['idempotency_key']);

        return response()->json(['data' => $this->present($customer->refresh()->load('loyalty.level'), true)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Customer $customer, bool $detail = false): array
    {
        $account = $customer->loyalty;
        $out = [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'email' => $customer->email,
            'notes' => $customer->notes,
            'is_active' => $customer->is_active,
            'points' => $account->points_balance ?? 0,
            'level' => $this->loyalty->levelOf($account, $customer->organization_id)->name,
        ];

        if (! $detail) {
            return $out;
        }

        $spend = (float) ($account->lifetime_spend ?? 0);
        $next = $this->loyalty->levels($customer->organization_id)->first(fn ($level): bool => (float) $level->min_spend > $spend);

        return [
            ...$out,
            'lifetime_spend' => $account->lifetime_spend ?? '0.00',
            'multiplier' => $this->loyalty->multiplier($account, $customer->organization_id),
            'next_level' => $next === null ? null : [
                'name' => $next->name,
                'min_spend' => $next->min_spend,
                'remaining' => (string) number_format((float) $next->min_spend - $spend, 2, '.', ''),
            ],
        ];
    }
}
