<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Close expired jobs every day at midnight.
Schedule::command('jobs:close-expired')
    ->dailyAt('00:00')
    ->withoutOverlapping()
    ->onOneServer();

// Send weekly company reports every Monday at 08:00.
Schedule::command('companies:weekly-report')
    ->weeklyOn(1, '08:00')
    ->withoutOverlapping()
    ->onOneServer();
