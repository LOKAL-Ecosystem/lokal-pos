<?php

use Illuminate\Console\Scheduling\Schedule;

it('schedules the nightly jobs that production relies on', function () {
    $names = collect(app(Schedule::class)->events())->map(fn ($event) => $event->description ?? $event->command)->all();

    expect($names)->toContain('notifications:prune')->and($names)->toContain('integrity:check');
});
