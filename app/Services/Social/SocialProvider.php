<?php

namespace App\Services\Social;

use App\Models\Channel;
use App\Models\PostTarget;
use App\Services\Social\Data\ChannelMetrics;
use App\Services\Social\Data\ConnectedAccount;
use App\Services\Social\Data\PostMetrics;
use App\Services\Social\Data\ProviderLimits;
use App\Services\Social\Data\PublishResult;
use App\Services\Social\Data\TokenSet;
use App\Services\Social\Exceptions\AmbiguousPublishException;
use App\Services\Social\Exceptions\PublishFailedException;
use App\Services\Social\Exceptions\RateLimitedException;
use App\Services\Social\Exceptions\TokenExpiredException;

/**
 * One implementation per platform. Resolve through SocialProviderManager.
 *
 * publish(), refreshToken(), fetchAnalytics() and fetchChannelMetrics() must
 * only be called from queue jobs. authorizeUrl() / handleCallback() belong to the user's OAuth
 * redirect flow and are the only methods called from a controller.
 *
 * Error contract (the publishing engine relies on it):
 * - RateLimitedException: not published, retry after the given delay.
 * - TokenExpiredException: token invalid/revoked, channel needs a reconnect.
 * - PublishFailedException: the platform certainly did NOT accept the post; safe to retry.
 * - AmbiguousPublishException or any other Throwable thrown by publish(): the
 *   post may or may not exist on the platform; it is never retried blindly.
 */
interface SocialProvider
{
    /**
     * URL to send the user to for OAuth consent.
     */
    public function authorizeUrl(string $state): string;

    /**
     * Exchange the OAuth callback parameters for the connected account.
     *
     * @param  array<string, mixed>  $params
     */
    public function handleCallback(array $params): ConnectedAccount;

    /**
     * @throws TokenExpiredException
     * @throws RateLimitedException
     */
    public function refreshToken(Channel $channel): TokenSet;

    /**
     * Publish the target. `$target->job_uuid` should be sent as the idempotency
     * key / client reference where the platform API supports one.
     *
     * @throws RateLimitedException
     * @throws TokenExpiredException
     * @throws PublishFailedException
     * @throws AmbiguousPublishException
     */
    public function publish(PostTarget $target): PublishResult;

    /**
     * Current lifetime metrics of a published target.
     *
     * @throws RateLimitedException
     * @throws TokenExpiredException
     */
    public function fetchAnalytics(PostTarget $target): PostMetrics;

    /**
     * Current account metrics (followers, impressions) of the channel.
     *
     * @throws RateLimitedException
     * @throws TokenExpiredException
     */
    public function fetchChannelMetrics(Channel $channel): ChannelMetrics;

    public function limits(): ProviderLimits;
}
