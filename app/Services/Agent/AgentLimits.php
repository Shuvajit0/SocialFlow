<?php

namespace App\Services\Agent;

use App\Models\Workspace;
use App\Services\Social\Data\ProviderLimits;

/**
 * Hard limits of Agent mode (docs/PLAN.md, "Kill switch ar hard limit").
 * Neither the agent nor a prompt can change them; a workspace setting can
 * only make the daily cap smaller.
 */
final class AgentLimits
{
    /** Agent posts per workspace per (UTC) day. Code constant on purpose. */
    public const MAX_POSTS_PER_DAY = 10;

    public static function dailyCap(Workspace $workspace): int
    {
        $setting = $workspace->agent_daily_cap;

        return $setting === null
            ? self::MAX_POSTS_PER_DAY
            : max(0, min(self::MAX_POSTS_PER_DAY, $setting));
    }

    /**
     * Agent posts per channel per day: config cap or the platform's own
     * 24h limit, whichever is smaller.
     */
    public static function channelCap(ProviderLimits $limits): int
    {
        $cap = max(0, (int) config('agent.per_channel_daily_cap', 3));

        return $limits->postsPer24h === null ? $cap : min($cap, $limits->postsPer24h);
    }

    public static function maxSteps(): int
    {
        return max(1, (int) config('agent.max_steps', 30));
    }
}
