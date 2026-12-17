<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * Register the Horizon gate.
     *
     * This gate determines who can access Horizon in non-local environments.
     */
    protected function gate(): void
    {
        // HORIZON_ADMIN_EMAILS (config/horizon.php admin_emails), compared
        // case-insensitively; a user who hasn't verified their email is refused.
        Gate::define('viewHorizon', function ($user = null): bool {
            if ($user === null || ! is_string($user->email) || $user->email_verified_at === null) {
                return false;
            }

            return in_array(mb_strtolower($user->email), (array) config('horizon.admin_emails', []), true);
        });
    }
}
