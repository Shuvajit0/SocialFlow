<?php

use App\Support\Doctor\Doctor;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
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

// Reports (docs/PLAN.md, "Reports"): every 15 minutes covers half / quarter
// hour timezones (e.g. Asia/Kathmandu +5:45) for the 9 AM send time.
Schedule::command('reports:dispatch-due')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('reports:prune')->dailyAt('03:40')->withoutOverlapping()->onOneServer();

// AI credits (docs/PLAN.md, "Monthly AI credits"): new month's balances (also
// created on first use) and refunds for reservations of crashed requests.
Schedule::command('ai:credits:rollover')->monthlyOn(1, '00:05')->withoutOverlapping()->onOneServer();
Schedule::command('ai:release-stale-reservations')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// Agent mode (docs/PLAN.md, "Agent mode"): crashed runs, step retention and
// the weekly brand examples (after Monday's metrics).
Schedule::command('agent:release-stale-runs')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('agent:prune')->dailyAt('04:50')->withoutOverlapping()->onOneServer();
Schedule::command('brand-examples:refresh')->weeklyOn(1, '04:20')->withoutOverlapping()->onOneServer();

// Billing (docs/PLAN.md, "Billing"): failed payments past their grace period
// and ended card-free trials move to the free plan.
Schedule::command('billing:expire-grace')->hourlyAt(7)->withoutOverlapping()->onOneServer();
Schedule::command('billing:expire-trials')->hourlyAt(37)->withoutOverlapping()->onOneServer();
Schedule::command('admin:expire-plan-overrides')->hourlyAt(47)->withoutOverlapping()->onOneServer();

// Onboarding: the one-time tips email on day 3 of the trial.
Schedule::command('onboarding:send-tips')->hourlyAt(23)->withoutOverlapping()->onOneServer();

// Privacy (docs/PLAN.md, "Deploy, privacy and data deletion"): expired
// "download your data" zips.
Schedule::command('exports:prune')->dailyAt('03:55')->withoutOverlapping()->onOneServer();

// Channel avatars: our own copies, refreshed weekly (platform URLs expire).
Schedule::command('channels:refresh-avatars')->weeklyOn(3, '03:10')->withoutOverlapping()->onOneServer();

// Ops (docs/DEPLOY.md): `app:doctor` reads this to prove cron is running.
Schedule::call(fn () => Cache::put(Doctor::SCHEDULER_HEARTBEAT, now()->timestamp, now()->addHour()))
    ->everyMinute()
    ->name('doctor:scheduler-heartbeat');
