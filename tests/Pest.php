<?php

use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Jobs\PublishToChannel;
use App\Models\Channel;
use App\Models\Post;
use App\Models\PostTarget;
use App\Services\Social\FakeProviderState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run against an in-memory SQLite database (see phpunit.xml)
| and are refreshed between tests.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Publishing helpers
|--------------------------------------------------------------------------
*/

/**
 * A post in the `publishing` state with one queued target per channel, as
 * DispatchDuePosts leaves it.
 *
 * @param  array<int, Channel>  $channels
 */
function publishingPost(array $channels, array $postAttributes = []): Post
{
    $post = Post::factory()->create([
        'workspace_id' => $channels[0]->workspace_id,
        'status' => PostStatus::Publishing,
        'scheduled_at' => now()->subMinute(),
        ...$postAttributes,
    ]);

    foreach ($channels as $channel) {
        PostTarget::factory()->for($post)->for($channel)->queued()->create();
    }

    return $post;
}

/**
 * A queued target on a fresh Facebook channel (or the given channel).
 */
function queuedTarget(?Channel $channel = null): PostTarget
{
    $channel ??= Channel::factory()->provider(SocialProvider::Facebook)->create();

    return publishingPost([$channel])->targets()->acrossWorkspaces()->firstOrFail();
}

/**
 * Run a PublishToChannel job in-process with fake queue interactions
 * (so release() can be asserted). Pass the same job again to simulate a retry.
 */
function runPublishJob(PostTarget|PublishToChannel $targetOrJob): PublishToChannel
{
    $job = $targetOrJob instanceof PublishToChannel
        ? $targetOrJob
        : new PublishToChannel($targetOrJob->id);

    $job->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

function fakeState(): FakeProviderState
{
    return app(FakeProviderState::class);
}

/**
 * Raw (unscoped, unhydrated-by-scope) fresh copy of a target.
 */
function freshTarget(PostTarget $target): PostTarget
{
    return PostTarget::acrossWorkspaces()->findOrFail($target->id);
}

function freshPost(Post $post): Post
{
    return Post::acrossWorkspaces()->findOrFail($post->id);
}
