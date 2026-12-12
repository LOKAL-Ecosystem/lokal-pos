<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Notifications are reminders, not records (the activity log keeps those).
Schedule::call(function (): void {
    DatabaseNotification::query()->whereNotNull('read_at')->where('created_at', '<', now()->subDays(90))->delete();
    DatabaseNotification::query()->where('created_at', '<', now()->subDays(180))->delete();
})->daily()->name('notifications:prune');

// Every balance must still agree with its ledger, checked at night in the default business timezone.
// A difference is written to the log as critical.
Schedule::command('integrity:check')->timezone('Asia/Jakarta')->dailyAt('03:30')->name('integrity:check')
    ->onFailure(fn () => Log::critical('The nightly integrity check failed. Run: php artisan integrity:check'));
