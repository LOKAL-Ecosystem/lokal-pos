<?php

use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\BranchCatalogController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\CashRegisterController;
use App\Http\Controllers\Api\V1\CashSessionController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DiningTableController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\ExpenseCategoryController;
use App\Http\Controllers\Api\V1\ExpenseController;
use App\Http\Controllers\Api\V1\IncomeController;
use App\Http\Controllers\Api\V1\IngredientController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\KitchenController;
use App\Http\Controllers\Api\V1\MembershipLevelController;
use App\Http\Controllers\Api\V1\ModifierGroupController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\PurchaseOrderController;
use App\Http\Controllers\Api\V1\RecipeController;
use App\Http\Controllers\Api\V1\RefundController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReportExportController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\ShiftController;
use App\Http\Controllers\Api\V1\StockAdjustmentController;
use App\Http\Controllers\Api\V1\StockOpnameController;
use App\Http\Controllers\Api\V1\StockTransferController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

// Login, logout and password reset are registered by Fortify under api/v1/auth.
// {branch}, {employee} and {user} only resolve records the caller may see:
// anything else is a 404 (see AppServiceProvider).

Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function () {
    Route::get('me', [ProfileController::class, 'show'])->name('me.show');
    Route::patch('me', [ProfileController::class, 'update'])->name('me.update');
    Route::put('me/password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('me.password.update');

    Route::apiResource('branches', BranchController::class)->except('destroy');

    Route::get('branches/{branch}/catalog', [BranchCatalogController::class, 'index'])->name('branches.catalog');
    Route::put('branches/{branch}/catalog/{variant}', [BranchCatalogController::class, 'update'])->name('branches.catalog.update');

    Route::get('units', [IngredientController::class, 'units'])->name('units.index');
    Route::apiResource('ingredients', IngredientController::class)->except('show');

    Route::prefix('branches/{branch}')->name('branches.')->group(function () {
        Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::put('inventory/{ingredient}', [InventoryController::class, 'setMinimum'])->name('inventory.update');
        Route::get('stock-movements', [InventoryController::class, 'movements'])->name('stock-movements.index');
        Route::post('stock-entries', [InventoryController::class, 'storeEntry'])->name('stock-entries.store');

        Route::apiResource('stock-adjustments', StockAdjustmentController::class)
            ->only('index', 'store', 'show')->parameters(['stock-adjustments' => 'stockAdjustment']);
        Route::post('stock-adjustments/{stockAdjustment}/approve', [StockAdjustmentController::class, 'approve'])->name('stock-adjustments.approve');
        Route::post('stock-adjustments/{stockAdjustment}/reject', [StockAdjustmentController::class, 'reject'])->name('stock-adjustments.reject');

        Route::get('stock-transfers/sources', [StockTransferController::class, 'sources'])->name('stock-transfers.sources');
        Route::apiResource('stock-transfers', StockTransferController::class)
            ->only('index', 'store', 'show')->parameters(['stock-transfers' => 'stockTransfer'])->whereNumber('stockTransfer');
        foreach (['approve', 'reject', 'ship', 'receive'] as $step) {
            Route::post("stock-transfers/{stockTransfer}/{$step}", [StockTransferController::class, $step])->whereNumber('stockTransfer')->name("stock-transfers.{$step}");
        }

        Route::apiResource('purchase-orders', PurchaseOrderController::class)
            ->only('index', 'store', 'show', 'update')->parameters(['purchase-orders' => 'purchaseOrder'])->whereNumber('purchaseOrder');
        foreach (['submit', 'cancel', 'receipts', 'payments'] as $step) {
            Route::post("purchase-orders/{purchaseOrder}/{$step}", [PurchaseOrderController::class, $step])->whereNumber('purchaseOrder')->name("purchase-orders.{$step}");
        }

        Route::get('shifts/staff', [ShiftController::class, 'staff'])->name('shifts.staff');
        Route::apiResource('shifts', ShiftController::class)->except('show')->whereNumber('shift');
        Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::get('attendance/mine', [AttendanceController::class, 'mine'])->name('attendance.mine');
        Route::post('attendance/clock-in', [AttendanceController::class, 'clockIn'])->name('attendance.clock-in');
        Route::post('attendance/clock-out', [AttendanceController::class, 'clockOut'])->name('attendance.clock-out');
        Route::put('attendance/{attendance}', [AttendanceController::class, 'correct'])->whereNumber('attendance')->name('attendance.correct');

        Route::apiResource('expenses', ExpenseController::class)->parameters(['expenses' => 'expense'])->whereNumber('expense');
        foreach (['approve', 'reject'] as $step) {
            Route::post("expenses/{expense}/{$step}", [ExpenseController::class, $step])->whereNumber('expense')->name("expenses.{$step}");
        }
        Route::post('expenses/{expense}/attachments', [ExpenseController::class, 'attach'])->whereNumber('expense')->name('expenses.attach');
        Route::delete('expenses/{expense}/attachments/{attachment}', [ExpenseController::class, 'detach'])->whereNumber(['expense', 'attachment'])->name('expenses.detach');
        Route::get('expenses/{expense}/attachments/{attachment}', [ExpenseController::class, 'file'])->whereNumber(['expense', 'attachment'])->name('expenses.file');

        Route::apiResource('incomes', IncomeController::class)->only('index', 'store', 'update', 'destroy')->parameters(['incomes' => 'income'])->whereNumber('income');

        Route::apiResource('stock-opnames', StockOpnameController::class)
            ->only('index', 'store', 'show')->parameters(['stock-opnames' => 'stockOpname']);
        Route::put('stock-opnames/{stockOpname}/items', [StockOpnameController::class, 'items'])->name('stock-opnames.items');
        foreach (['submit', 'approve', 'cancel'] as $step) {
            Route::post("stock-opnames/{stockOpname}/{$step}", [StockOpnameController::class, $step])->name("stock-opnames.{$step}");
        }
    });

    Route::prefix('branches/{branch}')->name('branches.')->group(function () {
        Route::apiResource('cash-registers', CashRegisterController::class)
            ->only('index', 'store', 'update')->parameters(['cash-registers' => 'cashRegister']);

        Route::get('cash-sessions', [CashSessionController::class, 'index'])->name('cash-sessions.index');
        Route::get('cash-sessions/current', [CashSessionController::class, 'current'])->name('cash-sessions.current');
        Route::post('cash-sessions/open', [CashSessionController::class, 'open'])->name('cash-sessions.open');
        Route::get('cash-sessions/{cashSession}', [CashSessionController::class, 'show'])->name('cash-sessions.show');
        Route::post('cash-sessions/{cashSession}/movements', [CashSessionController::class, 'storeMovement'])->name('cash-sessions.movements.store');
        Route::post('cash-sessions/{cashSession}/close', [CashSessionController::class, 'close'])->name('cash-sessions.close');

        Route::apiResource('tables', DiningTableController::class)->only('index', 'store', 'update');

        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::post('orders/quote', [OrderController::class, 'quote'])->name('orders.quote');
        Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::post('orders/{order}/payments', [OrderController::class, 'pay'])->name('orders.payments.store');
        Route::post('orders/{order}/items', [OrderController::class, 'addItems'])->name('orders.items.store');
        Route::post('orders/{order}/items/{item}/remove', [OrderController::class, 'removeItem'])->whereNumber('item')->name('orders.items.remove');
        Route::post('orders/{order}/receipt', [OrderController::class, 'receipt'])->name('orders.receipt');
        Route::get('kitchen/orders', [KitchenController::class, 'index'])->name('kitchen.index');
        Route::patch('kitchen/orders/{order}/status', [KitchenController::class, 'status'])->name('kitchen.status');
        Route::patch('kitchen/orders/{order}/priority', [KitchenController::class, 'priority'])->name('kitchen.priority');
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
        Route::post('orders/{order}/refunds', [RefundController::class, 'store'])->name('orders.refunds.store');
        Route::get('refunds', [RefundController::class, 'index'])->name('refunds.index');
        Route::post('refunds/{refund}/approve', [RefundController::class, 'approve'])->name('refunds.approve');
        Route::post('refunds/{refund}/reject', [RefundController::class, 'reject'])->name('refunds.reject');
    });

    Route::get('products/{product}/recipes', [RecipeController::class, 'product'])->name('products.recipes');
    Route::get('modifier-groups/{modifierGroup}/recipes', [RecipeController::class, 'group'])->name('modifier-groups.recipes');
    Route::put('variants/{variant}/recipe', [RecipeController::class, 'updateVariant'])->name('variants.recipe');
    Route::put('modifiers/{modifier}/recipe', [RecipeController::class, 'updateModifier'])->name('modifiers.recipe');

    Route::apiResource('categories', CategoryController::class)->except('show');
    Route::apiResource('suppliers', SupplierController::class)->except('show');
    Route::apiResource('expense-categories', ExpenseCategoryController::class)->except('show')->parameters(['expense-categories' => 'expenseCategory']);
    Route::post('products/{product}/image', [ProductController::class, 'storeImage'])->name('products.image.store');
    Route::delete('products/{product}/image', [ProductController::class, 'destroyImage'])->name('products.image.destroy');
    Route::apiResource('products', ProductController::class);
    Route::apiResource('modifier-groups', ModifierGroupController::class)->parameters(['modifier-groups' => 'modifierGroup']);

    Route::put('employees/{employee}/branches', [EmployeeController::class, 'branches'])->name('employees.branches');
    Route::apiResource('employees', EmployeeController::class);

    Route::post('users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');
    Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::apiResource('users', UserController::class)->except('destroy');

    Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
    Route::put('roles/{role}/permissions', [RoleController::class, 'update'])->name('roles.permissions');

    Route::get('settings', [SettingsController::class, 'show'])->name('settings.show');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

    Route::get('dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');
    Route::get('dashboard/sales-trend', [DashboardController::class, 'salesTrend'])->name('dashboard.sales-trend');
    Route::get('dashboard/peak-hours', [DashboardController::class, 'peakHours'])->name('dashboard.peak-hours');

    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
    Route::get('customers/{customer}/orders', [CustomerController::class, 'orders'])->name('customers.orders');
    Route::get('customers/{customer}/loyalty', [CustomerController::class, 'loyalty'])->name('customers.loyalty');
    Route::post('customers/{customer}/loyalty-adjustments', [CustomerController::class, 'adjust'])->name('customers.adjust');
    Route::get('membership-levels', [MembershipLevelController::class, 'index'])->name('membership-levels.index');
    Route::put('membership-levels/{level}', [MembershipLevelController::class, 'update'])->name('membership-levels.update');
    Route::get('analytics/products', [AnalyticsController::class, 'products'])->name('analytics.products');
    Route::get('analytics/categories', [AnalyticsController::class, 'categories'])->name('analytics.categories');
    Route::get('analytics/branches', [AnalyticsController::class, 'branches'])->name('analytics.branches');
    Route::get('reports/cash-flow', [ReportController::class, 'cashFlow'])->name('reports.cash-flow');
    Route::get('reports/{type}/export', [ReportExportController::class, 'show'])->name('reports.export');
    Route::get('reports/profit-loss', [ReportController::class, 'profitLoss'])->name('reports.profit-loss');

    Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');
});
