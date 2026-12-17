<?php

namespace App\Services\Social;

use App\Enums\SocialProvider as Platform;
use App\Models\Channel;
use App\Models\PostTarget;
use App\Services\Analytics\ContentType;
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
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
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

    /** Day zero of the fake follower curve. */
    private const FOLLOWERS_EPOCH = '2026-01-01';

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
            // Empty by default (initials); tests point it at an Http::fake URL.
            avatar: config('social.fake.avatar_url'),
            accessToken: 'fake_access_'.Str::random(40),
            refreshToken: 'fake_refresh_'.Str::random(40),
            expiresAt: $this->tokenExpiry(),
            providerUserId: is_string($params['provider_user_id'] ?? null) ? $params['provider_user_id'] : 'fake-user',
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
        $this->rollReadFailure();

        return $this->postMetricsAt($target, CarbonImmutable::now());
    }

    public function fetchChannelMetrics(Channel $channel): ChannelMetrics
    {
        $this->rollReadFailure();

        return $this->channelMetricsOn($channel, CarbonImmutable::now());
    }

    /**
     * Deterministic metrics of a target at a moment: the same target and time
     * always give the same numbers, and they never go down as time passes.
     * Each channel has its own typical reach and engagement; a post varies by
     * about ±10% around it, then by when it went out and what it is made of
     * (performanceFactors()), so insights show a real pattern, not noise.
     * Also used by `metrics:backfill-fake`.
     */
    public function postMetricsAt(PostTarget $target, CarbonInterface $at): PostMetrics
    {
        $publishedAt = $target->published_at ?? $at;
        $hours = max(0.0, $publishedAt->diffInMinutes($at, false) / 60);

        // Grows quickly in the first day, flat after a week.
        $growth = min(1.0, log(1 + $hours) / log(1 + 24 * 7));
        $share = 0.15 + 0.85 * $growth;

        $channelReach = 800 + self::noise("channel-reach:{$target->channel_id}") * 3_200;
        $channelRate = 0.02 + self::noise("channel-rate:{$target->channel_id}") * 0.04;

        [$reachFactor, $rateFactor] = $this->performanceFactors($target, $publishedAt);

        $reach = (int) round($channelReach * (0.9 + 0.2 * self::noise("post-reach:{$target->id}")) * $share * $reachFactor);
        $rate = $channelRate * (0.8 + 0.4 * self::noise("post-rate:{$target->id}")) * $rateFactor;
        $impressions = (int) round($reach * (1.2 + 0.4 * self::noise("post-impressions:{$target->id}")));
        $engagements = $reach * $rate;

        return new PostMetrics(
            likes: (int) round($engagements * 0.8),
            comments: (int) round($engagements * 0.12),
            shares: (int) round($engagements * 0.08),
            impressions: $impressions,
            reach: $reach,
            clicks: (int) round($reach * (0.01 + 0.02 * self::noise("post-clicks:{$target->id}"))),
            capturedAt: CarbonImmutable::instance($at),
        );
    }

    /**
     * [reach factor, engagement rate factor] of a post, from its publish
     * time in the fake audience's timezone (social.fake.audience_timezone)
     * and its content type:
     *
     * - 19:00–21:59 engage best (×1.7), lunch 12:00–13:59 ×1.25, night
     *   00:00–06:59 worst (×0.6); Friday and Saturday a little more (×1.1).
     * - Video reaches and engages most, then multiple images, then one image;
     *   text only is the baseline.
     *
     * @return array{0: float, 1: float}
     */
    public function performanceFactors(PostTarget $target, CarbonInterface $publishedAt): array
    {
        $local = CarbonImmutable::instance($publishedAt)->setTimezone((string) ($this->config['audience_timezone'] ?? 'UTC'));

        $rate = match (true) {
            $local->hour >= 19 && $local->hour <= 21 => 1.7,
            $local->hour >= 12 && $local->hour <= 13 => 1.25,
            $local->hour <= 6 => 0.6,
            default => 1.0,
        };

        if (in_array($local->dayOfWeek, [CarbonInterface::FRIDAY, CarbonInterface::SATURDAY], true)) {
            $rate *= 1.1;
        }

        $type = ContentType::classify($target->post?->media ?? []);

        [$typeReach, $typeRate] = match ($type) {
            ContentType::Video => [1.6, 1.35],
            ContentType::MultipleImages => [1.25, 1.15],
            ContentType::Image => [1.1, 1.05],
            ContentType::Text => [1.0, 1.0],
        };

        return [$typeReach, $rate * $typeRate];
    }

    /**
     * Deterministic account metrics of a channel on a (UTC) day. Followers
     * never shrink, but the daily gain varies: it swings around the channel's
     * average on a channel-specific cycle (9 to 34 days), so two periods of
     * the same length gain different amounts. Impressions vary day to day.
     */
    public function channelMetricsOn(Channel $channel, CarbonInterface $day): ChannelMetrics
    {
        $date = CarbonImmutable::instance($day)->utc();
        $days = max(0, (int) CarbonImmutable::parse(self::FOLLOWERS_EPOCH, 'UTC')->diffInDays($date->startOfDay(), false));

        $base = 500 + self::noise("followers:{$channel->id}") * 19_500;
        // On average 0.1% to 0.5% of the base per day.
        $daily = $base * (0.001 + 0.004 * self::noise("followers-growth:{$channel->id}"));

        // Daily gain = daily × (1 + A·sin(2πd/P + φ)), A < 1 so it stays positive.
        // Its running total has a closed form, so no loop over the days.
        $amplitude = 0.5 + 0.4 * self::noise("followers-amplitude:{$channel->id}");
        $period = 9 + 25 * self::noise("followers-period:{$channel->id}");
        $phase = 2 * M_PI * self::noise("followers-phase:{$channel->id}");
        $wobble = $amplitude * $period / (2 * M_PI) * (cos($phase) - cos(2 * M_PI * $days / $period + $phase));

        $followers = (int) floor($base + $daily * ($days + $wobble));
        $impressions = (int) round($followers * (0.4 + 0.8 * self::noise("impressions:{$channel->id}:{$date->toDateString()}")));

        return new ChannelMetrics($followers, $impressions, $date);
    }

    /**
     * Stable pseudo-random float in [0, 1) for a key (no global RNG state).
     */
    public static function noise(string $key): float
    {
        return hexdec(substr(hash('sha256', $key), 0, 8)) / 0x1_0000_0000;
    }

    /**
     * Metric reads can be rate limited or hit a revoked token too.
     *
     * @throws RateLimitedException
     * @throws TokenExpiredException
     */
    protected function rollReadFailure(): void
    {
        $roll = $this->roll();

        if ($roll < $this->rate('rate_limit')) {
            throw new RateLimitedException((int) ($this->config['rate_limit_retry_after'] ?? 120), 'Fake: rate limit reached.');
        }

        if ($roll < $this->rate('rate_limit') + $this->rate('token_expired')) {
            throw new TokenExpiredException('Fake: access token expired or revoked.');
        }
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
