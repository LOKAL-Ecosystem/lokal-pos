<?php

namespace App\Providers;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Modifier;
use App\Domain\Catalog\Models\ModifierGroup;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\MembershipLevel;
use App\Domain\Finance\Models\Expense;
use App\Domain\Finance\Models\ExpenseCategory;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Models\Ingredient;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockEntry;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Purchasing\Models\GoodsReceipt;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\OrderChange;
use App\Domain\Sales\Models\Refund;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->scopeRouteBindings();
        $this->auditAuthentication();
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Branch isolation: a record outside the caller's scope does not exist
     * for them, whichever endpoint asks for it.
     */
    private function scopeRouteBindings(): void
    {
        // Short names for the documents the stock ledger points at.
        Relation::morphMap([
            'stock_entry' => StockEntry::class,
            'stock_adjustment' => StockAdjustment::class,
            'stock_opname' => StockOpname::class,
            'order' => Order::class,
            'order_change' => OrderChange::class,
            'refund' => Refund::class,
            'stock_transfer' => StockTransfer::class,
            'goods_receipt' => GoodsReceipt::class,
            'expense' => Expense::class,
            'customer' => Customer::class,
            'membership_level' => MembershipLevel::class,
        ]);

        $scoped = [
            'branch' => Branch::class,
            'employee' => Employee::class,
            'user' => User::class,
            'category' => Category::class,
            'product' => Product::class,
            'variant' => ProductVariant::class,
            'modifierGroup' => ModifierGroup::class,
            'modifier' => Modifier::class,
            'ingredient' => Ingredient::class,
            'supplier' => Supplier::class,
            'expenseCategory' => ExpenseCategory::class,
            'customer' => Customer::class,
            'level' => MembershipLevel::class,
        ];

        foreach ($scoped as $parameter => $model) {
            Route::bind($parameter, function (string $value) use ($model) {
                $actor = request()->user();
                abort_unless($actor instanceof User, 401);
                abort_unless(ctype_digit($value), 404);

                return $model::query()->visibleTo($actor)->findOrFail((int) $value);
            });
        }
    }

    private function auditAuthentication(): void
    {
        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                Audit::record('auth.login', $event->user, actor: $event->user);
            }
        });

        Event::listen(function (Logout $event): void {
            if ($event->user instanceof User) {
                Audit::record('auth.logout', $event->user, actor: $event->user);
            }
        });
    }
}
