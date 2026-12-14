<?php

use App\Enums\ChannelStatus;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Enums\SocialProvider as Platform;
use App\Events\ChannelNeedsReconnect;
use App\Events\PostTargetNeedsAttention;
use App\Jobs\PublishToChannel;
use App\Models\Channel;
use App\Models\PostTarget;
use App\Models\Workspace;
use App\Services\Social\Data\PublishResult;
use App\Services\Social\Data\TokenSet;
use App\Services\Social\FakeProvider;
use App\Services\Social\FakeProviderState;
use App\Services\Social\SocialProviderManager;
use Illuminate\Support\Facades\Event;

/**
 * Make the manager return a FakeProvider subclass / config per platform.
 *
 * @param  callable(Platform): FakeProvider  $factory
 */
function resolveProvidersWith(callable $factory): void
{
    app(SocialProviderManager::class)->resolveUsing(fn (Platform $p) => $factory($p));
}

function fakeConfig(array $rates = []): array
{
    $config = config('social.fake');
    $config['failure_rates'] = [...$config['failure_rates'], ...$rates];

    return $config;
}

it('publishes a queued target', function () {
    $target = queuedTarget();

    $job = runPublishJob($target);

    $fresh = freshTarget($target);
    $job->assertNotReleased();

    expect($fresh->status)->toBe(PostTargetStatus::Published)
        ->and($fresh->external_post_id)->not->toBeNull()
        ->and($fresh->job_uuid)->toBe($job->uuid)
        ->and($fresh->publish_started_at)->not->toBeNull()
        ->and($fresh->locked_at)->toBeNull()
        ->and(freshPost($fresh->post()->acrossWorkspaces()->first())->status)->toBe(PostStatus::Published)
        ->and(fakeState()->publishCount())->toBe(1);
});

it('uses a timeout well below the stale lock timeout', function () {
    $job = new PublishToChannel(1);

    expect($job->timeout)->toBe(120)
        ->and($job->timeout)->toBeLessThan(config('social.publish.lock_timeout_minutes') * 60);
});

it('retries a failed publish with backoff and then fails', function () {
    config(['social.fake.failure_rates.error' => 1.0]);
    $target = queuedTarget();
    $job = new PublishToChannel($target->id);

    foreach ([1 => 60, 2 => 300, 3 => 1800] as $attempt => $delay) {
        runPublishJob($job)->assertReleased($delay);

        $fresh = freshTarget($target);
        expect($fresh->status)->toBe(PostTargetStatus::Queued)
            ->and($fresh->attempts)->toBe($attempt)
            ->and($fresh->publish_started_at)->toBeNull()
            ->and($fresh->locked_at)->toBeNull()
            ->and($fresh->error)->toContain('500');
    }

    runPublishJob($job)->assertNotReleased();

    $fresh = freshTarget($target);
    expect($fresh->status)->toBe(PostTargetStatus::Failed)
        ->and($fresh->attempts)->toBe(4)
        ->and(freshPost($fresh->post()->acrossWorkspaces()->first())->status)->toBe(PostStatus::Failed)
        ->and(fakeState()->publishCount())->toBe(0);
});

it('succeeds on a retry after a transient error', function () {
    config(['social.fake.failure_rates.error' => 1.0]);
    $target = queuedTarget();
    $job = runPublishJob($target);
    $job->assertReleased(60);

    config(['social.fake.failure_rates.error' => 0.0]);
    runPublishJob($job)->assertNotReleased();

    $fresh = freshTarget($target);
    expect($fresh->status)->toBe(PostTargetStatus::Published)
        ->and($fresh->attempts)->toBe(2)
        ->and($fresh->error)->toBeNull();
});

it('releases a rate limited publish without counting an attempt', function () {
    config(['social.fake.failure_rates.rate_limit' => 1.0, 'social.fake.rate_limit_retry_after' => 90]);
    $target = queuedTarget();

    runPublishJob($target)->assertReleased(90);

    $fresh = freshTarget($target);
    expect($fresh->status)->toBe(PostTargetStatus::Queued)
        ->and($fresh->attempts)->toBe(0)
        ->and($fresh->publish_started_at)->toBeNull();
});

it('marks the channel needs_reconnect when the token is rejected', function () {
    Event::fake([ChannelNeedsReconnect::class]);
    config(['social.fake.failure_rates.token_expired' => 1.0]);
    $target = queuedTarget();

    runPublishJob($target)->assertNotReleased();

    $fresh = freshTarget($target);
    expect($fresh->status)->toBe(PostTargetStatus::Failed)
        ->and($fresh->error)->toContain('reconnect')
        ->and(Channel::acrossWorkspaces()->find($target->channel_id)->status)->toBe(ChannelStatus::NeedsReconnect)
        ->and(freshPost($fresh->post()->acrossWorkspaces()->first())->status)->toBe(PostStatus::Failed);

    Event::assertDispatched(ChannelNeedsReconnect::class, fn ($e) => $e->channel->id === $target->channel_id);
});

it('marks the channel needs_reconnect when the token refresh is rejected', function () {
    Event::fake([ChannelNeedsReconnect::class]);
    config(['social.fake.failure_rates.token_expired' => 1.0]);
    $target = queuedTarget(Channel::factory()->provider(Platform::Facebook)->expired()->create());

    runPublishJob($target);

    expect(freshTarget($target)->status)->toBe(PostTargetStatus::Failed)
        ->and(Channel::acrossWorkspaces()->find($target->channel_id)->status)->toBe(ChannelStatus::NeedsReconnect)
        ->and(fakeState()->publishCount())->toBe(0);
    Event::assertDispatched(ChannelNeedsReconnect::class);
});

it('does not publish to a channel that needs a reconnect', function () {
    $target = queuedTarget(Channel::factory()->provider(Platform::Facebook)->needsReconnect()->create());

    runPublishJob($target);

    expect(freshTarget($target)->status)->toBe(PostTargetStatus::Failed)
        ->and(fakeState()->publishCount())->toBe(0);
});

it('refreshes an expired token before publishing', function () {
    $channel = Channel::factory()->provider(Platform::Facebook)->expired()->create(['access_token' => 'old-token']);
    $target = queuedTarget($channel);

    runPublishJob($target);

    $channel = Channel::acrossWorkspaces()->find($channel->id);
    expect($channel->access_token)->not->toBe('old-token')
        ->and($channel->token_expires_at->isFuture())->toBeTrue()
        ->and(fakeState()->refreshCount($channel->id))->toBe(1)
        ->and(freshTarget($target)->status)->toBe(PostTargetStatus::Published);
});

it('refreshes a channel token only once for concurrent targets', function () {
    $channel = Channel::factory()->provider(Platform::Facebook)->expired()->create();
    $first = queuedTarget($channel);
    $second = queuedTarget($channel);

    runPublishJob($first);
    runPublishJob($second);

    expect(fakeState()->refreshCount($channel->id))->toBe(1)
        ->and(freshTarget($first)->status)->toBe(PostTargetStatus::Published)
        ->and(freshTarget($second)->status)->toBe(PostTargetStatus::Published);
});

it('re-checks the token under the refresh lock so a stale channel copy does not refresh again', function () {
    $channel = Channel::factory()->provider(Platform::Facebook)->expired()->create();
    // Two jobs loaded the channel before either refreshed it.
    $copyA = Channel::acrossWorkspaces()->find($channel->id);
    $copyB = Channel::acrossWorkspaces()->find($channel->id);

    $job = new class(0) extends PublishToChannel
    {
        public function refreshFor(Channel $channel): void
        {
            $this->ensureFreshToken($channel, app(SocialProviderManager::class)->for($channel->provider));
        }
    };

    $job->refreshFor($copyA);
    $job->refreshFor($copyB);

    expect(fakeState()->refreshCount($channel->id))->toBe(1)
        ->and($copyB->access_token)->toBe($copyA->access_token);
});

it('retries with backoff when something unexpected fails before the API call', function () {
    resolveProvidersWith(fn (Platform $p) => new class($p, fakeConfig(), app(FakeProviderState::class)) extends FakeProvider
    {
        public function refreshToken(Channel $channel): TokenSet
        {
            throw new RuntimeException('Token endpoint exploded.');
        }
    });

    $target = queuedTarget(Channel::factory()->provider(Platform::Facebook)->expired()->create());

    runPublishJob($target)->assertReleased(60);

    $fresh = freshTarget($target);
    expect($fresh->status)->toBe(PostTargetStatus::Queued)
        ->and($fresh->attempts)->toBe(1)
        ->and($fresh->publish_started_at)->toBeNull()
        ->and(fakeState()->publishCount())->toBe(0);
});

it('marks the target unknown when the API call fails unexpectedly', function () {
    Event::fake([PostTargetNeedsAttention::class]);
    resolveProvidersWith(fn (Platform $p) => new class($p, fakeConfig(), app(FakeProviderState::class)) extends FakeProvider
    {
        public function publish(PostTarget $target): PublishResult
        {
            throw new RuntimeException('Connection reset.');
        }
    });

    $target = queuedTarget();
    $job = runPublishJob($target);
    $job->assertNotReleased();

    $fresh = freshTarget($target);
    expect($fresh->status)->toBe(PostTargetStatus::Unknown)
        ->and($fresh->publish_started_at)->not->toBeNull()
        ->and($fresh->locked_at)->toBeNull()
        ->and($fresh->error)->toContain('Connection reset')
        ->and(freshPost($fresh->post()->acrossWorkspaces()->first())->status)->toBe(PostStatus::Publishing);

    Event::assertDispatched(PostTargetNeedsAttention::class);
});

it('marks a timed out publish unknown and never publishes it again', function () {
    config(['social.fake.failure_rates.timeout' => 1.0]);
    $target = queuedTarget();

    $job = runPublishJob($target);
    expect(freshTarget($target)->status)->toBe(PostTargetStatus::Unknown);

    config(['social.fake.failure_rates.timeout' => 0.0]);
    runPublishJob($job);
    runPublishJob($target);

    expect(freshTarget($target)->status)->toBe(PostTargetStatus::Unknown)
        ->and(fakeState()->publishCount())->toBe(1);
});

it('marks a post partially published when some targets fail', function () {
    resolveProvidersWith(fn (Platform $p) => new FakeProvider(
        $p,
        fakeConfig($p === Platform::Instagram ? ['token_expired' => 1.0] : []),
        app(FakeProviderState::class),
    ));

    $workspace = Workspace::factory()->create();
    $post = publishingPost([
        Channel::factory()->for($workspace)->provider(Platform::Facebook)->create(),
        Channel::factory()->for($workspace)->provider(Platform::Instagram)->create(),
    ]);

    PostTarget::acrossWorkspaces()->where('post_id', $post->id)->each(fn ($t) => runPublishJob($t));

    expect(freshPost($post)->status)->toBe(PostStatus::PartiallyPublished);
});

it('marks a post failed when every target fails', function () {
    config(['social.fake.failure_rates.token_expired' => 1.0]);
    $workspace = Workspace::factory()->create();
    $post = publishingPost([
        Channel::factory()->for($workspace)->provider(Platform::Facebook)->create(),
        Channel::factory()->for($workspace)->provider(Platform::LinkedIn)->create(),
    ]);

    PostTarget::acrossWorkspaces()->where('post_id', $post->id)->each(fn ($t) => runPublishJob($t));

    expect(freshPost($post)->status)->toBe(PostStatus::Failed);
});

it('handles a failed job: unknown after the API call started, failed before', function () {
    $started = queuedTarget();
    $notStarted = queuedTarget();
    $jobA = new PublishToChannel($started->id);
    $jobB = new PublishToChannel($notStarted->id);

    PostTarget::acrossWorkspaces()->whereKey($started->id)->update([
        'status' => PostTargetStatus::Publishing, 'locked_at' => now(), 'job_uuid' => $jobA->uuid, 'publish_started_at' => now(),
    ]);
    PostTarget::acrossWorkspaces()->whereKey($notStarted->id)->update([
        'status' => PostTargetStatus::Publishing, 'locked_at' => now(), 'job_uuid' => $jobB->uuid,
    ]);

    $jobA->failed(new RuntimeException('Job timed out.'));
    $jobB->failed(new RuntimeException('Job timed out.'));

    expect(freshTarget($started)->status)->toBe(PostTargetStatus::Unknown)
        ->and(freshTarget($notStarted)->status)->toBe(PostTargetStatus::Failed);
});
