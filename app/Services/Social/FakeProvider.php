<?php

namespace App\Services\Social;

use App\Enums\SocialProvider as Platform;
use App\Models\Channel;
use App\Models\PostTarget;
use App\Services\Social\Data\ConnectedAccount;
use App\Services\Social\Data\PostMetrics;
use App\Services\Social\Data\ProviderLimits;
use App\Services\Social\Data\PublishResult;
use App\Services\Social\Data\TokenSet;
use App\Services\Social\Exceptions\AmbiguousPublishException;
use App\Services\Social\Exceptions\PublishFailedException;
use App\Services\Social\Exceptions\RateLimitedException;
use App\Services\Social\Exceptions\TokenExpiredException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A provider that never touches the network. Used for every platform while
 * SOCIAL_DRIVER=fake, so the whole app can be built and tested before the
 * real platform integrations exist.
 *
 * Deliberately does not use Faker (a dev dependency).
 */
class FakeProvider implements SocialProvider
{
    private const ADJECTIVES = ['Sunny', 'Urban', 'Golden', 'Bright', 'Green', 'Coastal', 'Happy', 'Swift'];

    private const NOUNS = ['Bakery', 'Studio', 'Outfitters', 'Coffee', 'Books', 'Fitness', 'Travels', 'Kitchen'];

    /**
     * @param  array<string, mixed>  $config  config('social.fake')
     */
    public function __construct(
        protected Platform $platform,
        protected array $config,
        protected FakeProviderState $state,
    ) {}

    public function platform(): Platform
    {
        return $this->platform;
    }

    public function authorizeUrl(string $state): string
    {
        return route('channels.callback', [
            'provider' => $this->platform->value,
            'code' => 'fake_'.Str::random(24),
            'state' => $state,
        ]);
    }

    public function handleCallback(array $params): ConnectedAccount
    {
        $code = $params['code'] ?? null;

        if (! is_string($code) || ! str_starts_with($code, 'fake_')) {
            throw new InvalidArgumentException('Invalid OAuth code.');
        }

        $name = self::ADJECTIVES[array_rand(self::ADJECTIVES)].' '.self::NOUNS[array_rand(self::NOUNS)];
        $externalId = (string) random_int(10_000_000_000, 99_999_999_999);

        return new ConnectedAccount(
            externalId: $externalId,
            name: $name.' ('.$this->platform->name.')',
            avatar: null,
            accessToken: 'fake_access_'.Str::random(40),
            refreshToken: 'fake_refresh_'.Str::random(40),
            expiresAt: $this->tokenExpiry(),
        );
    }

    public function refreshToken(Channel $channel): TokenSet
    {
        $this->state->recordRefresh($channel->id);

        if ($this->roll() < $this->rate('token_expired')) {
            throw new TokenExpiredException('Fake: refresh token was revoked.');
        }

        return new TokenSet(
            accessToken: 'fake_access_'.Str::random(40),
            refreshToken: 'fake_refresh_'.Str::random(40),
            expiresAt: $this->tokenExpiry(),
        );
    }

    public function publish(PostTarget $target): PublishResult
    {
        $this->state->publishCalls++;

        // Like a real idempotency key: the same job reference returns the same post.
        if ($previous = $this->state->previousResult($this->platform->value, $target->job_uuid)) {
            return $previous;
        }

        $roll = $this->roll();
        $threshold = 0.0;

        if ($roll < ($threshold += $this->rate('rate_limit'))) {
            throw new RateLimitedException((int) ($this->config['rate_limit_retry_after'] ?? 120), 'Fake: rate limit reached.');
        }

        if ($roll < ($threshold += $this->rate('token_expired'))) {
            throw new TokenExpiredException('Fake: access token expired or revoked.');
        }

        if ($roll < ($threshold += $this->rate('error'))) {
            throw new PublishFailedException('Fake: platform returned an error (500).');
        }

        if ($roll < ($threshold += $this->rate('timeout'))) {
            // The fake platform did take the post, but the response was "lost".
            $this->state->recordPublish($this->platform->value, $target->id, $target->job_uuid, $this->newResult());

            throw new AmbiguousPublishException('Fake: request timed out after it was sent.');
        }

        $result = $this->newResult();
        $this->state->recordPublish($this->platform->value, $target->id, $target->job_uuid, $result);

        return $result;
    }

    public function fetchAnalytics(PostTarget $target): PostMetrics
    {
        $publishedAt = $target->published_at ?? now();
        $hours = max(1, (int) $publishedAt->diffInHours(now(), true));

        // Grows quickly in the first day, then flattens out.
        $growth = min(1.0, log(1 + $hours) / log(1 + 24 * 7));
        $impressions = (int) round(random_int(500, 5_000) * (0.2 + 0.8 * $growth));
        $reach = (int) round($impressions * random_int(55, 90) / 100);
        $likes = (int) round($reach * random_int(2, 8) / 100);
        $comments = (int) round($likes * random_int(3, 15) / 100);
        $shares = (int) round($likes * random_int(2, 10) / 100);
        $clicks = (int) round($reach * random_int(1, 4) / 100);

        return new PostMetrics($likes, $comments, $shares, $impressions, $reach, $clicks, CarbonImmutable::now());
    }

    /**
     * Roughly the real platforms' published limits (Dec 2026), so validation
     * behaves the same with the fake driver as it will with live providers.
     */
    public function limits(): ProviderLimits
    {
        $mb = 1024 * 1024;

        return match ($this->platform) {
            Platform::X => new ProviderLimits(
                maxCharacters: 280, maxMedia: 4, maxVideoDurationSeconds: 140, maxVideoSizeBytes: 512 * $mb,
                allowsMixedMedia: false, lengthCounter: ProviderLimits::LENGTH_X_WEIGHTED,
            ),
            Platform::Instagram => new ProviderLimits(
                maxCharacters: 2_200, postsPer24h: 100, requiresMedia: true, maxMedia: 10,
                maxVideoDurationSeconds: 90, maxVideoSizeBytes: 300 * $mb, maxVideos: 10,
            ),
            Platform::LinkedIn => new ProviderLimits(
                maxCharacters: 3_000, maxMedia: 9, maxVideoDurationSeconds: 600, maxVideoSizeBytes: 5_120 * $mb,
                allowsMixedMedia: false,
            ),
            Platform::Facebook => new ProviderLimits(
                maxCharacters: 63_206, maxMedia: 10, maxVideoDurationSeconds: 14_400, maxVideoSizeBytes: 10_240 * $mb,
                allowsMixedMedia: false,
            ),
            Platform::TikTok => new ProviderLimits(
                maxCharacters: 2_200, postsPer24h: 15, requiresMedia: true, maxMedia: 35,
                maxVideoDurationSeconds: 600, maxVideoSizeBytes: 4_096 * $mb, allowsMixedMedia: false,
            ),
            Platform::YouTube => new ProviderLimits(
                maxCharacters: 5_000, requiresMedia: true, maxMedia: 1, maxVideoDurationSeconds: 43_200,
                maxVideoSizeBytes: 256 * 1024 * $mb, allowsMixedMedia: false,
            ),
            Platform::Pinterest => new ProviderLimits(
                maxCharacters: 500, requiresMedia: true, maxMedia: 5, maxVideoDurationSeconds: 900,
                maxVideoSizeBytes: 2_048 * $mb, allowsMixedMedia: false,
            ),
        };
    }

    protected function newResult(): PublishResult
    {
        $id = 'fake_'.$this->platform->value.'_'.Str::lower(Str::random(16));
        $base = rtrim((string) ($this->config['base_url'] ?? 'https://fake.socialflow.test'), '/');

        return new PublishResult($id, $base.'/'.$this->platform->value.'/posts/'.$id);
    }

    protected function tokenExpiry(): CarbonImmutable
    {
        return CarbonImmutable::now()->addDays((int) ($this->config['token_ttl_days'] ?? 60));
    }

    protected function rate(string $failure): float
    {
        return (float) ($this->config['failure_rates'][$failure] ?? 0);
    }

    /**
     * Uniform float in [0, 1).
     */
    protected function roll(): float
    {
        return random_int(0, PHP_INT_MAX - 1) / PHP_INT_MAX;
    }
}
