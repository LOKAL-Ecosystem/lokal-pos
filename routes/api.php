<?php

use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\BranchCatalogController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\ModifierGroupController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SettingsController;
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

    Route::apiResource('categories', CategoryController::class)->except('show');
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

    Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
});
