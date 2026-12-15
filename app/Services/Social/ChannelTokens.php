<?php

namespace App\Services\Social;

use App\Models\Channel;
use App\Services\Social\Exceptions\RateLimitedException;
use App\Services\Social\Exceptions\TokenExpiredException;
use Illuminate\Support\Facades\Cache;

/**
 * Refreshes a channel's access token before a platform call, if it (almost)
 * expired. Shared by every queue job that talks to a platform. One refresh
 * per channel at a time: other jobs wait for the lock, then reuse the token.
 */
class ChannelTokens
{
    /**
     * @throws TokenExpiredException
     * @throws RateLimitedException
     */
    public function ensureFresh(Channel $channel, SocialProvider $provider): void
    {
        $margin = (int) config('social.publish.token_refresh_margin', 300);

        if (! $channel->isTokenExpired($margin)) {
            return;
        }

        Cache::lock("channel:{$channel->id}:refresh", (int) config('social.publish.refresh_lock_seconds', 30))
            ->block(10, function () use ($channel, $provider, $margin): void {
                $channel->refresh();

                if (! $channel->isTokenExpired($margin)) {
                    return; // Another job refreshed it while we waited.
                }

                $tokens = $provider->refreshToken($channel);

                $channel->forceFill([
                    'access_token' => $tokens->accessToken,
                    'refresh_token' => $tokens->refreshToken ?? $channel->refresh_token,
                    'token_expires_at' => $tokens->expiresAt,
                ])->save();
            });
    }
}
