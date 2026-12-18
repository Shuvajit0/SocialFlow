<?php

namespace App\Services\Onboarding;

use App\Enums\NotificationType;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\TipsNotification;
use App\Support\NotificationPreferences;

/**
 * The one-time tips email on day 3 of the card-free trial. A user is claimed
 * with a guarded UPDATE of users.tips_sent_at, so it goes out at most once
 * however often (or in parallel) the command runs. A user who turned "Tips"
 * off is claimed too, and gets nothing.
 */
class TipsEmails
{
    public const AFTER_DAYS = 3;

    public function __construct(protected Onboarding $onboarding) {}

    /**
     * Returns how many emails were sent.
     */
    public function sendDue(): int
    {
        $sent = 0;

        User::query()
            ->whereNull('tips_sent_at')
            ->whereNull('suspended_at')
            // An address that was never confirmed gets nothing (yet): it is
            // picked up once verified, if the trial still runs.
            ->whereNotNull('email_verified_at')
            ->whereNotNull('trial_used_at')
            ->where('trial_used_at', '<=', now()->subDays(self::AFTER_DAYS))
            ->orderBy('id')
            ->each(function (User $user) use (&$sent): void {
                $workspace = Workspace::query()
                    ->where('owner_id', $user->id)
                    ->where('trial_ends_at', '>', now())
                    ->orderBy('id')
                    ->first();

                if ($workspace === null) {
                    return;
                }

                $claimed = User::query()->whereKey($user->id)->whereNull('tips_sent_at')->update(['tips_sent_at' => now()]);

                if ($claimed === 0 || ! NotificationPreferences::wantsEmail($user, NotificationType::Tips)) {
                    return;
                }

                $user->notify(new TipsNotification(
                    $workspace->name,
                    $this->onboarding->remaining($workspace),
                    $workspace->trial_ends_at?->toIso8601String(),
                ));

                $sent++;
            });

        return $sent;
    }
}
