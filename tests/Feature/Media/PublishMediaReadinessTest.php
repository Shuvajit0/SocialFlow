<?php

use App\Enums\MediaStatus;
use App\Enums\PostTargetStatus;
use App\Models\Media;
use App\Models\PostTarget;
use Illuminate\Support\Facades\DB;

function targetWithMedia(MediaStatus $status): array
{
    $target = queuedTarget();
    $media = Media::factory()->create(['workspace_id' => $target->workspace_id, 'status' => $status]);
    DB::table('media_post')->insert(['post_id' => $target->post_id, 'media_id' => $media->id, 'order' => 1]);

    return [$target, $media];
}

it('releases the job with a delay while media is still processing', function (MediaStatus $status) {
    config(['media.not_ready_release_delay' => 45]);
    [$target] = targetWithMedia($status);

    runPublishJob($target)->assertReleased(45);

    $target = freshTarget($target);
    expect($target->status)->toBe(PostTargetStatus::Queued)
        ->and($target->attempts)->toBe(0)
        ->and($target->publish_started_at)->toBeNull()
        ->and($target->external_post_id)->toBeNull();
})->with([MediaStatus::Pending, MediaStatus::Processing]);

it('publishes once media is ready', function (MediaStatus $status) {
    [$target] = targetWithMedia($status);

    runPublishJob($target)->assertNotReleased();

    expect(freshTarget($target)->status)->toBe(PostTargetStatus::Published);
})->with([MediaStatus::Ready, MediaStatus::Skipped]);

it('publishes after a release once processing has finished', function () {
    [$target, $media] = targetWithMedia(MediaStatus::Processing);

    $job = runPublishJob($target);
    $job->assertReleased();

    $media->forceFill(['status' => MediaStatus::Ready])->save();
    runPublishJob(PostTarget::acrossWorkspaces()->find($target->id));

    expect(freshTarget($target)->status)->toBe(PostTargetStatus::Published);
});

it('fails the target when media processing failed', function () {
    [$target] = targetWithMedia(MediaStatus::Failed);

    runPublishJob($target)->assertNotReleased();

    $target = freshTarget($target);
    expect($target->status)->toBe(PostTargetStatus::Failed)
        ->and($target->error)->toContain('Media processing failed');
});
