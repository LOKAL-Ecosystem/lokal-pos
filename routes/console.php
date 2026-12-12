<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Notifications are reminders, not records (the activity log keeps those).
Schedule::call(function (): void {
    DatabaseNotification::query()->whereNotNull('read_at')->where('created_at', '<', now()->subDays(90))->delete();
    DatabaseNotification::query()->where('created_at', '<', now()->subDays(180))->delete();
})->daily()->name('notifications:prune');
