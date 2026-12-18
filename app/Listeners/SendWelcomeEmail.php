<?php

namespace App\Listeners;

use App\Models\User;
use App\Models\Workspace;
use App\Notifications\WelcomeNotification;
use Illuminate\Auth\Events\Registered;

/**
 * The welcome email, once per user: users.welcome_sent_at is claimed with a
 * guarded UPDATE, so a repeated Registered event sends nothing.
 */
class SendWelcomeEmail
{
    public function handle(Registered $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $user = $event->user;

        $claimed = User::query()->whereKey($user->id)->whereNull('welcome_sent_at')->update(['welcome_sent_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        $trial = Workspace::query()
            ->where('owner_id', $user->id)
            ->where('trial_ends_at', '>', now())
            ->orderBy('id')
            ->first();

        $user->notify(new WelcomeNotification(
            $trial?->plan,
            $trial === null ? 0 : (int) config('billing.trial.days', 0),
        ));
    }
}
