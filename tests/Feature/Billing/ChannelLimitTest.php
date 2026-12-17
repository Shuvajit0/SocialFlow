<?php

use App\Enums\AgentRunStatus;
use App\Enums\MetricCheckpoint;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Enums\SocialProvider as Platform;
use App\Enums\WorkspaceRole;
use App\Jobs\PublishToChannel;
use App\Jobs\SendChannelLockDigest;
use App\Jobs\SyncChannelMetrics;
use App\Jobs\SyncPostMetrics;
use App\Models\AgentRun;
use App\Models\BrandExample;
use App\Models\Channel;
use App\Models\ChannelMetric;
use App\Models\Post;
use App\Models\PostMetric;
use App\Models\PostTarget;
use App\Models\Workspace;
use App\Notifications\BillingNotification;
use App\Notifications\PublishNeedsAttentionNotification;
use App\Services\Agent\AgentPostCreator;
use App\Services\Agent\Exceptions\ToolRefused;
use App\Services\Plans\PlanLimits;
use App\Services\Social\Data\ConnectedAccount;
use App\Services\Social\SocialProvider;
use App\Services\Social\SocialProviderManager;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    [$this->workspace, $this->owner] = teamWorkspace('pro');
    $this->owner->switchWorkspace($this->workspace);
    $this->limits = app(PlanLimits::class);
});

/**
 * $count channels in the workspace, oldest first (one minute apart).
 *
 * @return array<int, Channel>
 */
function channelsIn(Workspace $workspace, int $count): array
{
    $channels = [];

    for ($i = 0; $i < $count; $i++) {
        $channels[] = channelIn($workspace, Platform::Facebook, ['created_at' => now()->subMinutes(100 - $i)]);
    }

    return $channels;
}

function setPlan(Workspace $workspace, string $plan): void
{
    $workspace->forceFill(['plan' => $plan])->save();
    app(CurrentWorkspace::class)->clear();
}

function connectThroughFakeOauth($test, $user, string $provider = 'facebook')
{
    $redirect = $test->actingAs($user)->post(route('channels.connect', $provider));
    $redirect->assertRedirect();

    return $test->get($redirect->headers->get('Location'));
}

/*
| Connecting
*/

it('reads max_channels from config per plan', function () {
    expect($this->limits->maxChannels($this->workspace))->toBe(25);

    setPlan($this->workspace, 'free');
    expect($this->limits->maxChannels($this->workspace))->toBe(3);

    setPlan($this->workspace, 'agency');
    expect($this->limits->maxChannels($this->workspace))->toBeNull()
        ->and($this->limits->lockedChannelIds($this->workspace))->toBe([]);

    config(['plans.plans.free.max_channels' => 5]);
    setPlan($this->workspace, 'free');
    expect($this->limits->maxChannels($this->workspace))->toBe(5);
});

it('refuses a new channel at the limit with 422, through the fake OAuth callback', function () {
    setPlan($this->workspace, 'free');
    channelsIn($this->workspace, 3);

    connectThroughFakeOauth($this, $this->owner)
        ->assertStatus(422)
        ->assertSee('Your plan allows 3 channels. Upgrade to connect more.');

    expect(Channel::acrossWorkspaces()->where('workspace_id', $this->workspace->id)->count())->toBe(3);
});

it('connects below the limit and once the limit is raised in config', function () {
    setPlan($this->workspace, 'free');
    channelsIn($this->workspace, 2);

    connectThroughFakeOauth($this, $this->owner)->assertRedirect(route('channels.index'));
    connectThroughFakeOauth($this, $this->owner)->assertStatus(422);

    config(['plans.plans.free.max_channels' => 4]);
    connectThroughFakeOauth($this, $this->owner)->assertRedirect(route('channels.index'));

    expect($this->limits->channelsUsed($this->workspace))->toBe(4);
});

it('always lets an existing channel reconnect at the limit', function () {
    setPlan($this->workspace, 'free');
    [$first] = channelsIn($this->workspace, 3);
    $first->forceFill(['status' => 'needs_reconnect'])->save();

    $provider = Mockery::mock(SocialProvider::class);
    $provider->shouldReceive('authorizeUrl')->andReturnUsing(fn (string $state) => route('channels.callback', [
        'provider' => 'facebook', 'code' => 'fake_x', 'state' => $state,
    ]));
    $provider->shouldReceive('handleCallback')->andReturn(new ConnectedAccount(
        externalId: $first->external_id, name: 'Reconnected', avatar: null,
        accessToken: 'new-token', refreshToken: null, expiresAt: now()->addDays(60),
    ));
    $manager = Mockery::mock(SocialProviderManager::class);
    $manager->shouldReceive('for')->andReturn($provider);
    app()->instance(SocialProviderManager::class, $manager);

    connectThroughFakeOauth($this, $this->owner)->assertRedirect(route('channels.index'));

    expect(Channel::acrossWorkspaces()->find($first->id)->isActive())->toBeTrue()
        ->and($this->limits->channelsUsed($this->workspace))->toBe(3);
});

it('counts channels per workspace only', function () {
    setPlan($this->workspace, 'free');
    channelsIn($this->workspace, 2);

    [$other] = teamWorkspace('free');
    channelsIn($other, 3);

    expect($this->limits->channelsUsed($this->workspace))->toBe(2)
        ->and($this->limits->lockedChannelIds($this->workspace))->toBe([])
        ->and($this->limits->lockedChannelIds($other))->toBe([]);

    connectThroughFakeOauth($this, $this->owner)->assertRedirect(route('channels.index'));
});

/*
| Downgrade and upgrade
*/

it('locks the newest channels beyond the limit on downgrade, deleting nothing', function () {
    $channels = channelsIn($this->workspace, 5);

    expect($this->limits->lockedChannelIds($this->workspace))->toBe([]);

    setPlan($this->workspace, 'free');

    expect($this->limits->lockedChannelIds($this->workspace))->toBe([$channels[3]->id, $channels[4]->id])
        ->and($channels[0]->fresh()->isLockedByPlan())->toBeFalse()
        ->and($channels[4]->fresh()->isLockedByPlan())->toBeTrue()
        ->and(Channel::acrossWorkspaces()->count())->toBe(5);
});

it('unlocks at once on upgrade', function () {
    $channels = channelsIn($this->workspace, 5);
    setPlan($this->workspace, 'free');
    expect($this->limits->lockedChannelIds($this->workspace))->toHaveCount(2);

    setPlan($this->workspace, 'starter');

    expect($this->limits->lockedChannelIds($this->workspace))->toBe([])
        ->and($channels[4]->fresh()->isLockedByPlan())->toBeFalse();
});

it('lets the billing owner choose which channels stay active', function () {
    $channels = channelsIn($this->workspace, 5);
    setPlan($this->workspace, 'free');

    $this->actingAs($this->owner)
        ->put(route('billing.channels'), ['channel_ids' => [$channels[4]->id, $channels[2]->id]])
        ->assertRedirect()
        ->assertSessionHas('status');

    // The two picks, then the oldest unpicked one.
    expect($this->limits->lockedChannelIds($this->workspace))->toBe([$channels[1]->id, $channels[3]->id]);

    // Picks stay through an upgrade and a later downgrade.
    setPlan($this->workspace, 'pro');
    expect($this->limits->lockedChannelIds($this->workspace))->toBe([]);
    setPlan($this->workspace, 'free');
    expect($this->limits->lockedChannelIds($this->workspace))->toBe([$channels[1]->id, $channels[3]->id]);
});

it('refuses more picks than the plan allows, and other workspaces\' channels', function () {
    $channels = channelsIn($this->workspace, 5);
    setPlan($this->workspace, 'free');

    $this->actingAs($this->owner)
        ->put(route('billing.channels'), ['channel_ids' => array_map(fn ($c) => $c->id, $channels)])
        ->assertSessionHasErrors('channel_ids');

    app(CurrentWorkspace::class)->clear();
    [$other] = teamWorkspace('free');
    $foreign = channelIn($other);
    expect($foreign->workspace_id)->toBe($other->id);

    $this->put(route('billing.channels'), ['channel_ids' => [$channels[0]->id, $foreign->id]])
        ->assertSessionHasErrors('channel_ids');

    $this->putJson(route('billing.channels'), ['channel_ids' => [$foreign->id]])->assertStatus(422);

    expect(Channel::acrossWorkspaces()->where('keep_active', true)->count())->toBe(0);
});

it('lets only the billing owner choose', function () {
    $channels = channelsIn($this->workspace, 4);
    setPlan($this->workspace, 'free');
    $admin = memberOf($this->workspace, WorkspaceRole::Admin);

    $this->actingAs($admin)->put(route('billing.channels'), ['channel_ids' => [$channels[3]->id]])->assertForbidden();
});

/*
| No new work on locked channels
*/

it('refuses scheduling, queueing and publishing now on a locked channel with 422', function () {
    $channels = channelsIn($this->workspace, 4);
    setPlan($this->workspace, 'free');
    $locked = $channels[3];
    slotFor($locked, now()->addDay()->dayOfWeek, '10:00');

    foreach (['schedule', 'queue', 'publish_now'] as $action) {
        $this->actingAs($this->owner)
            ->postJson(route('posts.store'), postPayload([$locked], ['action' => $action]))
            ->assertStatus(422)
            ->assertJsonPath('errors.channel_ids.0', "{$locked->name} is locked by your plan. Upgrade, or choose it as an active channel on the billing page.");
    }

    expect(Post::acrossWorkspaces()->count())->toBe(0);

    // Drafts are fine, and unlocked channels schedule as usual.
    $this->postJson(route('posts.store'), postPayload([$locked], ['action' => 'draft']))->assertRedirect();
    $this->postJson(route('posts.store'), postPayload([$channels[0]]))->assertRedirect();
});

it('refuses approving or rescheduling a post on a locked channel', function () {
    $channels = channelsIn($this->workspace, 4);
    requireApproval($this->workspace);
    $editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $pending = pendingPost([$channels[3]], $editor);
    $scheduled = postOn([$channels[3]], PostStatus::Scheduled, now()->addDay());
    setPlan($this->workspace, 'free');

    $this->actingAs($this->owner)
        ->postJson(route('posts.approve', $pending), ['post_version' => freshPost($pending)->version()])
        ->assertStatus(422)
        ->assertJsonPath('errors.post.0', fn (string $m) => str_contains($m, 'is locked by your plan'));

    $this->patchJson(route('posts.reschedule', $scheduled), [
        'scheduled_at' => now()->addDays(2)->format('Y-m-d').'T10:00',
        'timezone' => 'UTC',
    ])->assertStatus(422)
        ->assertJsonPath('errors.channel_ids.0', fn (string $m) => str_contains($m, 'is locked by your plan'));

    expect(freshPost($pending)->status)->toBe(PostStatus::PendingApproval);
});

it('refuses agent drafts on a locked channel and hides it from the agent', function () {
    $channels = channelsIn($this->workspace, 4);
    setPlan($this->workspace, 'free');

    $run = AgentRun::factory()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'requested_posts' => 3,
        'status' => AgentRunStatus::Running, 'reserved_credits' => 100,
    ]);
    app(CurrentWorkspace::class)->set($this->workspace->id);

    expect(fn () => app(AgentPostCreator::class)->create($run, 'Winter menu is here!', [$channels[3]->id]))
        ->toThrow(ToolRefused::class, "Channel {$channels[3]->id} is locked");

    $post = app(AgentPostCreator::class)->create($run, 'Winter menu is here!', [$channels[0]->id]);
    expect($post->status)->toBe(PostStatus::PendingApproval);
});

/*
| Already scheduled posts
*/

it('fails locked targets in the dispatcher without queueing them', function () {
    Queue::fake();
    $channels = channelsIn($this->workspace, 4);
    $post = postOn([$channels[0], $channels[3]], PostStatus::Scheduled, now()->subMinute());
    $lockedOnly = postOn([$channels[3]], PostStatus::Scheduled, now()->subMinute());
    setPlan($this->workspace, 'free');

    $this->artisan('posts:dispatch-due')->assertSuccessful();

    $targets = PostTarget::acrossWorkspaces()->where('post_id', $post->id)->get()->keyBy('channel_id');

    expect($targets[$channels[3]->id]->status)->toBe(PostTargetStatus::Failed)
        ->and($targets[$channels[3]->id]->error)->toBe('Channel locked by plan')
        ->and($targets[$channels[0]->id]->status)->toBe(PostTargetStatus::Queued)
        ->and(freshPost($post)->status)->toBe(PostStatus::Publishing)
        ->and(freshPost($lockedOnly)->status)->toBe(PostStatus::Failed)
        ->and(Channel::acrossWorkspaces()->count())->toBe(4);

    Queue::assertPushed(PublishToChannel::class, 1);
    Queue::assertPushed(PublishToChannel::class, fn ($job) => $job->targetId === $targets[$channels[0]->id]->id);
});

it('fails a publish job queued before the downgrade without calling the platform', function () {
    Queue::fake([SendChannelLockDigest::class]);
    $channels = channelsIn($this->workspace, 4);
    $target = publishingPost([$channels[3]])->targets()->acrossWorkspaces()->firstOrFail();
    setPlan($this->workspace, 'free');

    runPublishJob($target);

    expect(freshTarget($target)->status)->toBe(PostTargetStatus::Failed)
        ->and(freshTarget($target)->error)->toBe('Channel locked by plan')
        ->and(freshTarget($target)->external_post_id)->toBeNull()
        ->and(fakeState()->publishCount())->toBe(0);
});

it('publishes again right after an upgrade', function () {
    Queue::fake();
    $channels = channelsIn($this->workspace, 4);
    setPlan($this->workspace, 'free');
    setPlan($this->workspace, 'starter');
    $post = postOn([$channels[3]], PostStatus::Scheduled, now()->subMinute());

    $this->artisan('posts:dispatch-due')->assertSuccessful();

    expect(PostTarget::acrossWorkspaces()->where('post_id', $post->id)->value('status'))->toBe(PostTargetStatus::Queued);
    Queue::assertPushed(PublishToChannel::class, 1);
});

it('sends the billing owner one digest a day, not one notification per post', function () {
    Notification::fake();
    Queue::fake([SendChannelLockDigest::class]);
    $editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $channels = channelsIn($this->workspace, 4);
    foreach (range(1, 3) as $i) {
        postOn([$channels[3]], PostStatus::Scheduled, now()->subMinutes($i), ['author_id' => $editor->id]);
    }
    setPlan($this->workspace, 'free');

    $this->artisan('posts:dispatch-due')->assertSuccessful();
    $this->artisan('posts:dispatch-due')->assertSuccessful();

    Queue::assertPushed(SendChannelLockDigest::class, 1);
    Notification::assertNothingSentTo($editor, PublishNeedsAttentionNotification::class);

    (new SendChannelLockDigest($this->workspace->id))->handle();

    Notification::assertSentTo($this->owner, BillingNotification::class, fn (BillingNotification $n) => $n->kind === BillingNotification::CHANNELS_LOCKED
        && $n->count === 3
        && $n->title() === '3 scheduled posts failed: channel locked by plan');
    Notification::assertNotSentTo($editor, BillingNotification::class);
});

/*
| Metrics and brand examples
*/

it('skips metrics syncs of locked channels and resumes after an upgrade', function () {
    Queue::fake();
    $channels = channelsIn($this->workspace, 4);
    publishedTarget($channels[0], now()->subHours(25));
    publishedTarget($channels[3], now()->subHours(25));
    ChannelMetric::factory()->create(['workspace_id' => $this->workspace->id, 'channel_id' => $channels[3]->id, 'date' => now()->subDays(3)->toDateString()]);
    setPlan($this->workspace, 'free');

    $this->artisan('metrics:dispatch-due')->assertSuccessful();
    $this->artisan('metrics:sync-channels')->assertSuccessful();

    $lockedTarget = PostTarget::acrossWorkspaces()->where('channel_id', $channels[3]->id)->value('id');

    Queue::assertPushed(SyncPostMetrics::class, fn ($job) => $job->targetId !== $lockedTarget);
    Queue::assertNotPushed(SyncPostMetrics::class, fn ($job) => $job->targetId === $lockedTarget);
    Queue::assertNotPushed(SyncChannelMetrics::class, fn ($job) => $job->channelId === $channels[3]->id);
    Queue::assertPushed(SyncChannelMetrics::class, fn ($job) => $job->channelId === $channels[0]->id);

    // Stored data stays.
    expect(ChannelMetric::acrossWorkspaces()->where('channel_id', $channels[3]->id)->count())->toBe(1);

    setPlan($this->workspace, 'starter');

    $this->artisan('metrics:dispatch-due')->assertSuccessful();
    $this->artisan('metrics:sync-channels')->assertSuccessful();

    Queue::assertPushed(SyncPostMetrics::class, fn ($job) => $job->targetId === $lockedTarget);
    Queue::assertPushed(SyncChannelMetrics::class, fn ($job) => $job->channelId === $channels[3]->id);
});

it('makes no platform call from a metrics job queued before the downgrade', function () {
    $channels = channelsIn($this->workspace, 4);
    $target = publishedTarget($channels[3], now()->subHours(25));
    setPlan($this->workspace, 'free');

    app()->call([new SyncChannelMetrics($channels[3]->id), 'handle']);
    app()->call([new SyncPostMetrics($target->id, MetricCheckpoint::OneDay), 'handle']);

    expect(ChannelMetric::acrossWorkspaces()->where('channel_id', $channels[3]->id)->count())->toBe(0)
        ->and(PostMetric::acrossWorkspaces()->where('post_target_id', $target->id)->count())->toBe(0);
});

it('leaves a locked channel\'s brand examples alone', function () {
    $channels = channelsIn($this->workspace, 4);
    $example = new BrandExample(['channel_id' => $channels[3]->id, 'content_snapshot' => 'Old favourite', 'source' => 'auto', 'excluded' => false]);
    $example->workspace_id = $this->workspace->id;
    $example->save();
    setPlan($this->workspace, 'free');

    $this->artisan('brand-examples:refresh')->assertSuccessful();

    expect(BrandExample::acrossWorkspaces()->whereKey($example->id)->exists())->toBeTrue();
});

/*
| Pages
*/

it('shows channel usage and the locked channels on the billing page', function () {
    $channels = channelsIn($this->workspace, 5);
    setPlan($this->workspace, 'free');

    $this->actingAs($this->owner)->get('/billing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('usage.channels', ['used' => 5, 'limit' => 3])
            ->has('channels', 5)
            ->where('channels.3.id', $channels[3]->id)
            ->where('channels.3.locked', true)
            ->where('channels.0.locked', false)
            ->where('plans.0.channels', 3)
            ->where('plans.3.channels', null)
        );
});

it('marks locked channels on the channels page and in the composer', function () {
    $channels = channelsIn($this->workspace, 4);
    setPlan($this->workspace, 'free');

    $this->actingAs($this->owner)->get(route('channels.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('usage', ['used' => 4, 'limit' => 3])
            ->where('limitMessage', 'Your plan allows 3 channels. Upgrade to connect more.')
            ->where('upgradeUrl', '/billing')
        );

    $this->get(route('posts.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('channels', fn ($list) => collect($list)->firstWhere('id', $channels[3]->id)['locked'] === true
                && collect($list)->firstWhere('id', $channels[0]->id)['locked'] === false)
        );
});
