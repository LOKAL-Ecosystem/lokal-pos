<?php

use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\Route;

// Login, logout and password reset are registered by Fortify under api/v1/auth.

Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [ProfileController::class, 'show'])->name('me.show');
    Route::patch('me', [ProfileController::class, 'update'])->name('me.update');
    Route::put('me/password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('me.password.update');
});
