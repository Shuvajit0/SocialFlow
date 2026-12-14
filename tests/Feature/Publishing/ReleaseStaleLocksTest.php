<?php

use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Events\PostTargetNeedsAttention;
use App\Jobs\PublishToChannel;
use App\Models\PostTarget;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    Event::fake([PostTargetNeedsAttention::class]);
});

function lockTarget(PostTarget $target, int $minutesAgo, bool $apiStarted): void
{
    PostTarget::acrossWorkspaces()->whereKey($target->id)->update([
        'status' => PostTargetStatus::Publishing,
        'locked_at' => now()->subMinutes($minutesAgo),
        'job_uuid' => 'crashed-worker',
        'publish_started_at' => $apiStarted ? now()->subMinutes($minutesAgo) : null,
    ]);
}

it('re-queues a stale lock when the API was never called', function () {
    $target = queuedTarget();
    lockTarget($target, 11, apiStarted: false);

    $this->artisan('posts:release-stale-locks')->assertSuccessful();

    $fresh = freshTarget($target);
    expect($fresh->status)->toBe(PostTargetStatus::Queued)
        ->and($fresh->locked_at)->toBeNull()
        ->and($fresh->job_uuid)->toBeNull();

    Queue::assertPushedOn('publish-facebook', PublishToChannel::class, fn ($job) => $job->targetId === $target->id);
});

it('marks a stale lock unknown when the API call had started', function () {
    $target = queuedTarget();
    lockTarget($target, 11, apiStarted: true);

    $this->artisan('posts:release-stale-locks')->assertSuccessful();

    $fresh = freshTarget($target);
    expect($fresh->status)->toBe(PostTargetStatus::Unknown)
        ->and($fresh->locked_at)->toBeNull()
        ->and($fresh->error)->toContain('check')
        ->and(freshPost($fresh->post()->acrossWorkspaces()->first())->status)->toBe(PostStatus::Publishing);

    Queue::assertNothingPushed();
    Event::assertDispatched(PostTargetNeedsAttention::class);
});

it('leaves fresh locks alone', function () {
    $target = queuedTarget();
    lockTarget($target, 5, apiStarted: false);

    $this->artisan('posts:release-stale-locks')->assertSuccessful();

    expect(freshTarget($target)->status)->toBe(PostTargetStatus::Publishing)
        ->and(freshTarget($target)->job_uuid)->toBe('crashed-worker');
    Queue::assertNothingPushed();
});

it('does not re-queue a stale target twice', function () {
    $target = queuedTarget();
    lockTarget($target, 11, apiStarted: false);

    $this->artisan('posts:release-stale-locks')->assertSuccessful();
    $this->artisan('posts:release-stale-locks')->assertSuccessful();

    Queue::assertPushed(PublishToChannel::class, 1);
});
