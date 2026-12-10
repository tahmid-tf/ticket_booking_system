<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('billing:renew-subscriptions')->hourly()->withoutOverlapping();
Schedule::command('events:mark-ended')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('holds:release')->everyMinute()->withoutOverlapping();
Schedule::command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('settlements:create')->hourly()->withoutOverlapping();
Schedule::command('waiting-rooms:prune')->daily()->withoutOverlapping();

// Horizon's queue metrics (production queues run on Redis).
Schedule::command('horizon:snapshot')->everyFiveMinutes()->when(fn () => config('queue.default') === 'redis');
