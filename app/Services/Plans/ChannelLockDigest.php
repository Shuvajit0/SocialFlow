<?php

namespace App\Services\Plans;

use App\Jobs\SendChannelLockDigest;
use Illuminate\Support\Facades\Cache;

/**
 * Scheduled posts that failed because their channel is locked by the plan
 * are reported to the billing owner as one Billing notification a day, not
 * one per post. The first failure of a (UTC) day queues the digest, delayed
 * by plans.channel_lock_digest_delay_minutes so the failures of the next
 * scheduler runs land in it too.
 */
class ChannelLockDigest
{
    public static function dayKey(int $workspaceId): string
    {
        return "billing:channel-lock-digest:{$workspaceId}:".now()->utc()->toDateString();
    }

    public static function lastSentKey(int $workspaceId): string
    {
        return "billing:channel-lock-digest-sent:{$workspaceId}";
    }

    public function record(int $workspaceId): void
    {
        if (Cache::add(self::dayKey($workspaceId), true, now()->addDays(2))) {
            SendChannelLockDigest::dispatch($workspaceId)
                ->delay(now()->addMinutes(max(0, (int) config('plans.channel_lock_digest_delay_minutes', 60))));
        }
    }
}
