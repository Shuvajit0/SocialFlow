<?php

use App\Enums\PostTargetStatus;
use App\Jobs\PublishToChannel;
use App\Models\PostTarget;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * Simulates a worker that stalls between claiming the row and starting the
 * API call (e.g. a long GC pause or slow token refresh).
 */
class StallingPublishToChannel extends PublishToChannel
{
    public static ?Closure $whileStalled = null;

    protected function ensureMediaReady(PostTarget $target): void
    {
        if ($callback = static::$whileStalled) {
            static::$whileStalled = null;
            $callback();
        }
    }
}

it('never publishes a target that already has an external post id', function () {
    $target = queuedTarget();
    PostTarget::acrossWorkspaces()->whereKey($target->id)->update(['external_post_id' => 'already-there']);

    runPublishJob($target);

    $fresh = freshTarget($target);
    expect($fresh->status)->toBe(PostTargetStatus::Published)
        ->and($fresh->external_post_id)->toBe('already-there')
        ->and(fakeState()->publishCalls)->toBe(0);
});

it('exits when another worker holds a fresh lock', function () {
    $target = queuedTarget();
    $otherWorker = (string) Str::uuid();
    PostTarget::acrossWorkspaces()->whereKey($target->id)->update([
        'status' => PostTargetStatus::Publishing,
        'locked_at' => now()->subMinute(),
        'job_uuid' => $otherWorker,
    ]);

    runPublishJob($target);

    $fresh = freshTarget($target);
    expect($fresh->job_uuid)->toBe($otherWorker)
        ->and($fresh->status)->toBe(PostTargetStatus::Publishing)
        ->and(fakeState()->publishCount())->toBe(0);
});

it('publishes once when the same job runs twice', function () {
    $target = queuedTarget();
    $job = new PublishToChannel($target->id);

    runPublishJob($job);
    runPublishJob($job);

    expect(fakeState()->publishCount())->toBe(1);
});

it('publishes once when two jobs exist for one target', function () {
    $target = queuedTarget();

    runPublishJob($target);
    runPublishJob($target);

    expect(fakeState()->publishCount())->toBe(1)
        ->and(freshTarget($target)->status)->toBe(PostTargetStatus::Published);
});

it('stops an old job that lost its lock to a newer job after a stale release', function () {
    $target = queuedTarget();
    $old = new StallingPublishToChannel($target->id);
    $newJobUuid = null;

    StallingPublishToChannel::$whileStalled = function () use (&$newJobUuid): void {
        // The old worker is stuck for longer than the lock timeout...
        $this->travel(11)->minutes();
        Queue::fake();

        // ...so the lock is released and a new job takes over and publishes.
        $this->artisan('posts:release-stale-locks')->assertSuccessful();

        $new = Queue::pushed(PublishToChannel::class)->first();
        $newJobUuid = $new->uuid;
        runPublishJob($new);
    };

    runPublishJob($old);

    $fresh = freshTarget($target);
    expect($newJobUuid)->not->toBe($old->uuid)
        ->and($fresh->status)->toBe(PostTargetStatus::Published)
        ->and($fresh->job_uuid)->toBe($newJobUuid)
        ->and(fakeState()->publishCount())->toBe(1)
        ->and(fakeState()->publishCalls)->toBe(1);
});

it('stops an old job whose row was claimed by a newer job that has not called the API yet', function () {
    $target = queuedTarget();
    $old = new StallingPublishToChannel($target->id);
    $newWorker = (string) Str::uuid();

    StallingPublishToChannel::$whileStalled = function () use ($target, $newWorker): void {
        $this->travel(11)->minutes();
        Queue::fake();
        $this->artisan('posts:release-stale-locks')->assertSuccessful();

        // A new worker claims the row but is still before its API call.
        PostTarget::acrossWorkspaces()->whereKey($target->id)->update([
            'status' => PostTargetStatus::Publishing,
            'locked_at' => now(),
            'job_uuid' => $newWorker,
        ]);
    };

    runPublishJob($old);

    $fresh = freshTarget($target);
    expect($fresh->job_uuid)->toBe($newWorker)
        ->and($fresh->publish_started_at)->toBeNull()
        ->and($fresh->status)->toBe(PostTargetStatus::Publishing)
        ->and(fakeState()->publishCalls)->toBe(0);
});

it('never takes over a stale lock whose API call had already started', function () {
    $target = queuedTarget();
    $crashedWorker = (string) Str::uuid();
    PostTarget::acrossWorkspaces()->whereKey($target->id)->update([
        'status' => PostTargetStatus::Publishing,
        'locked_at' => now()->subMinutes(30),
        'job_uuid' => $crashedWorker,
        'publish_started_at' => now()->subMinutes(30),
    ]);

    runPublishJob($target);

    expect(freshTarget($target)->job_uuid)->toBe($crashedWorker)
        ->and(fakeState()->publishCalls)->toBe(0);
});
