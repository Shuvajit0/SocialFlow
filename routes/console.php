<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Publishing engine (docs/PLAN.md).
Schedule::command('posts:dispatch-due')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('posts:release-stale-locks')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('media:cleanup-expired')->daily()->withoutOverlapping()->onOneServer();

// Analytics (docs/PLAN.md, "Analytics dashboard"); frequency per plan in config/plans.php.
Schedule::command('metrics:dispatch-due')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('metrics:sync-channels')->dailyAt('02:15')->withoutOverlapping()->onOneServer();
