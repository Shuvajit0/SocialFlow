<?php

use App\Enums\PostStatus;
use App\Events\MediaExpiringSoon;
use App\Models\Post;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(config('media.disk'));
    $this->freezeTime();

    $this->workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $this->disk = Storage::disk(config('media.disk'));
});

function mediaWithVariant($workspace, array $attributes = [])
{
    $media = storedMedia($workspace, $attributes);
    $variant = dirname($media->path).'/variants/x/thumb.webp';
    Storage::disk(config('media.disk'))->put($variant, 'webp');
    $media->forceFill(['variants' => ['thumb' => ['path' => $variant]]])->save();

    return $media;
}

it('warns two days before deletion, once', function () {
    Event::fake([MediaExpiringSoon::class]);

    $soon = storedMedia($this->workspace, ['expires_at' => now()->addDays(2)]);
    $later = storedMedia($this->workspace, ['expires_at' => now()->addDays(5)]);

    $this->artisan('media:cleanup-expired')->assertSuccessful();
    $this->artisan('media:cleanup-expired')->assertSuccessful();

    Event::assertDispatchedTimes(MediaExpiringSoon::class, 1);
    Event::assertDispatched(MediaExpiringSoon::class, fn (MediaExpiringSoon $e) => $e->workspace->is($this->workspace)
        && $e->media->pluck('id')->all() === [$soon->id]);

    expect(freshMedia($soon)->expiry_notified_at)->not->toBeNull()
        ->and(freshMedia($later)->expiry_notified_at)->toBeNull();
});

it('does not delete media that was never warned, and gives it the full warning period', function () {
    Event::fake([MediaExpiringSoon::class]);
    $media = storedMedia($this->workspace, ['expires_at' => now()->subHour()]);

    $this->artisan('media:cleanup-expired');

    $media = freshMedia($media);
    expect($media->trashed())->toBeFalse()
        ->and($media->expires_at->toDateTimeString())->toBe(now()->addDays(2)->toDateTimeString());
    $this->disk->assertExists($media->path);
    Event::assertDispatched(MediaExpiringSoon::class);
});

it('deletes the original and variants of expired media and soft deletes the row', function () {
    Event::fake([MediaExpiringSoon::class]);
    $media = mediaWithVariant($this->workspace, ['expires_at' => now()->addDays(2)]);

    $this->artisan('media:cleanup-expired'); // warn
    $this->travel(2 * 24 * 60 + 1)->minutes();
    $this->artisan('media:cleanup-expired'); // delete

    $media = freshMedia($media);
    expect($media->trashed())->toBeTrue();
    $this->disk->assertMissing($media->path);
    $this->disk->assertMissing($media->variants['thumb']['path']);
});

it('never deletes media of a scheduled post, even with a past expiry', function () {
    $media = mediaWithVariant($this->workspace, [
        'expires_at' => now()->subDay(),
        'expiry_notified_at' => now()->subDays(3),
    ]);
    $post = Post::factory()->scheduled()->create(['workspace_id' => $this->workspace->id]);
    // Raw insert: no model events, as if the reference appeared after the expiry was set.
    DB::table('media_post')->insert(['post_id' => $post->id, 'media_id' => $media->id, 'order' => 1]);

    $this->artisan('media:cleanup-expired')->assertSuccessful();

    $media = freshMedia($media);
    expect($media->trashed())->toBeFalse()
        ->and($media->expires_at)->toBeNull();
    $this->disk->assertExists($media->path);
    $this->disk->assertExists($media->variants['thumb']['path']);
});

it('never deletes media of a published post', function () {
    $media = storedMedia($this->workspace, [
        'expires_at' => now()->subDay(),
        'expiry_notified_at' => now()->subDays(3),
    ]);
    $post = Post::factory()->create(['workspace_id' => $this->workspace->id, 'status' => PostStatus::Published]);
    DB::table('media_post')->insert(['post_id' => $post->id, 'media_id' => $media->id, 'order' => 1]);

    $this->artisan('media:cleanup-expired');

    expect(freshMedia($media)->trashed())->toBeFalse();
    $this->disk->assertExists($media->path);
});

it('is scheduled daily', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($e) => str_contains((string) $e->command, 'media:cleanup-expired'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 0 * * *');
});

it('deletes expired media used only by drafts and keeps the draft reference for the removed note', function () {
    $media = storedMedia($this->workspace, [
        'expires_at' => now()->subDay(),
        'expiry_notified_at' => now()->subDays(3),
    ]);
    $draft = Post::factory()->create(['workspace_id' => $this->workspace->id]);
    DB::table('media_post')->insert(['post_id' => $draft->id, 'media_id' => $media->id, 'order' => 1]);

    $this->artisan('media:cleanup-expired');

    expect(freshMedia($media)->trashed())->toBeTrue()
        ->and(DB::table('media_post')->where('post_id', $draft->id)->pluck('media_id')->all())->toBe([$media->id]);
    $this->disk->assertMissing($media->path);
});
