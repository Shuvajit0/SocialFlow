<?php

use App\Enums\SocialProvider as Platform;
use App\Models\Channel;
use App\Services\Social\Exceptions\AmbiguousPublishException;
use App\Services\Social\Exceptions\PublishFailedException;
use App\Services\Social\Exceptions\RateLimitedException;
use App\Services\Social\Exceptions\TokenExpiredException;
use App\Services\Social\FakeProvider;
use App\Services\Social\SocialProvider;
use App\Services\Social\SocialProviderManager;

function provider(Platform $platform = Platform::Facebook): SocialProvider
{
    return app(SocialProviderManager::class)->for($platform);
}

it('resolves the fake provider for every platform when SOCIAL_DRIVER=fake', function () {
    expect(config('social.driver'))->toBe('fake');

    foreach (Platform::cases() as $platform) {
        $provider = provider($platform);

        expect($provider)->toBeInstanceOf(FakeProvider::class)
            ->and($provider->platform())->toBe($platform);
    }
});

it('refuses a live platform without a configured provider class', function () {
    config(['social.driver' => 'live']);

    provider(Platform::Facebook);
})->throws(InvalidArgumentException::class, 'No live provider configured for [facebook]');

it('uses the configured class for the live driver', function () {
    config(['social.driver' => 'live', 'social.providers.facebook' => FakeProvider::class]);
    app()->bind(FakeProvider::class, fn ($app, $params) => new FakeProvider($params['platform'], config('social.fake'), fakeState()));

    expect(provider(Platform::Facebook))->toBeInstanceOf(FakeProvider::class);
});

it('refuses an unknown driver', function () {
    config(['social.driver' => 'carrier-pigeon']);

    provider();
})->throws(InvalidArgumentException::class, 'Unsupported social driver');

it('publishes with a random id and a fake url', function () {
    $target = queuedTarget();
    $target->job_uuid = 'job-1';

    $first = provider()->publish($target);

    expect($first->externalPostId)->toStartWith('fake_facebook_')
        ->and($first->url)->toBe('https://fake.socialflow.test/facebook/posts/'.$first->externalPostId);

    $target->job_uuid = 'job-2';
    expect(provider()->publish($target)->externalPostId)->not->toBe($first->externalPostId);
});

it('returns the same post for the same idempotency key', function () {
    $target = queuedTarget();
    $target->job_uuid = 'same-job';

    $first = provider()->publish($target);
    $second = provider()->publish($target);

    expect($second)->toEqual($first)
        ->and(fakeState()->publishCount())->toBe(1);
});

it('fails according to the configured rates', function (string $failure, string $exception) {
    config(["social.fake.failure_rates.{$failure}" => 1.0]);
    $target = queuedTarget();

    expect(fn () => provider()->publish($target))->toThrow($exception);
})->with([
    'rate limit' => ['rate_limit', RateLimitedException::class],
    'token expired' => ['token_expired', TokenExpiredException::class],
    'error' => ['error', PublishFailedException::class],
    'timeout' => ['timeout', AmbiguousPublishException::class],
]);

it('returns realistic analytics', function () {
    $target = queuedTarget();
    $target->published_at = now()->subDay();

    $metrics = provider()->fetchAnalytics($target);

    expect($metrics->impressions)->toBeGreaterThanOrEqual($metrics->reach)
        ->and($metrics->reach)->toBeGreaterThanOrEqual($metrics->likes)
        ->and($metrics->likes)->toBeGreaterThanOrEqual($metrics->comments)
        ->and($metrics->impressions)->toBeGreaterThan(0)
        ->and($metrics->clicks)->toBeGreaterThanOrEqual(0)
        ->and($metrics->toArray())->toHaveKeys(['likes', 'comments', 'shares', 'impressions', 'reach', 'clicks', 'captured_at']);
});

it('knows each platform limits', function () {
    expect(provider(Platform::X)->limits()->maxCharacters)->toBe(280)
        ->and(provider(Platform::Instagram)->limits()->postsPer24h)->toBe(100)
        ->and(provider(Platform::Instagram)->limits()->requiresMedia)->toBeTrue()
        ->and(provider(Platform::Facebook)->limits()->requiresMedia)->toBeFalse();
});

it('runs a fake OAuth exchange', function () {
    $url = provider(Platform::LinkedIn)->authorizeUrl('state-123');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    $account = provider(Platform::LinkedIn)->handleCallback($query);

    expect($url)->toStartWith(route('channels.callback', 'linkedin'))
        ->and($query['state'])->toBe('state-123')
        ->and($account->externalId)->not->toBeEmpty()
        ->and($account->accessToken)->toStartWith('fake_access_')
        ->and($account->expiresAt->isFuture())->toBeTrue();
});

it('rejects an invalid OAuth code', function () {
    provider()->handleCallback(['code' => 'nope']);
})->throws(InvalidArgumentException::class);

it('records refreshes and can reject them', function () {
    $channel = Channel::factory()->create();

    expect(provider()->refreshToken($channel)->accessToken)->toStartWith('fake_access_')
        ->and(fakeState()->refreshCount($channel->id))->toBe(1);

    config(['social.fake.failure_rates.token_expired' => 1.0]);
    provider()->refreshToken($channel);
})->throws(TokenExpiredException::class);

it('reads the content override for a target', function () {
    $target = queuedTarget();
    $target->setRelation('post', $target->post()->acrossWorkspaces()->first());

    expect($target->content())->toBe($target->post->content);

    $target->override_content = 'Short version';
    expect($target->content())->toBe('Short version');
});
