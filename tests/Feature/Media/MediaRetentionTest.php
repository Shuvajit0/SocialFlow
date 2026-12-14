<?php

use App\Enums\PostStatus;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Services\Media\PostMediaAttacher;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(config('media.disk'));
    $this->freezeTime();

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    app(CurrentWorkspace::class)->set($this->workspace);

    $this->media = storedMedia($this->workspace, ['expires_at' => now()->addDays(7)]);
    $this->attacher = app(PostMediaAttacher::class);
});

function expiresIn(Media $media): ?string
{
    return freshMedia($media)->expires_at?->toDateTimeString();
}

function daysFromNow(int $days): string
{
    return now()->addDays($days)->toDateTimeString();
}

it('keeps an expiry for media only on a draft and extends it when the draft is edited', function () {
    $post = Post::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->attacher->attach($post, [$this->media->id]);

    expect(expiresIn($this->media))->toBe(daysFromNow(7))
        ->and(freshMedia($this->media)->last_attached_at)->not->toBeNull();

    $this->travel(3)->days();
    $post->update(['content' => 'Edited draft']);

    expect(expiresIn($this->media))->toBe(daysFromNow(7));
});

it('clears the expiry when attached to a scheduled post', function () {
    $post = Post::factory()->scheduled()->create(['workspace_id' => $this->workspace->id]);

    $this->attacher->attach($post, [$this->media->id]);

    expect(expiresIn($this->media))->toBeNull();
});

it('clears the expiry when a draft becomes scheduled', function () {
    $post = Post::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->attacher->attach($post, [$this->media->id]);

    $post->update(['status' => PostStatus::Scheduled, 'scheduled_at' => now()->addDay()]);

    expect(expiresIn($this->media))->toBeNull();
});

it('gives the expiry back when a scheduled post goes back to draft', function () {
    $post = Post::factory()->scheduled()->create(['workspace_id' => $this->workspace->id]);
    $this->attacher->attach($post, [$this->media->id]);
    expect(expiresIn($this->media))->toBeNull();

    $this->travel(1)->days();
    $post->update(['status' => PostStatus::Draft, 'scheduled_at' => null]);

    expect(expiresIn($this->media))->toBe(daysFromNow(7));
});

it('gives the expiry back when a scheduled post is deleted', function () {
    $post = Post::factory()->scheduled()->create(['workspace_id' => $this->workspace->id]);
    $this->attacher->attach($post, [$this->media->id]);

    $post->delete();

    expect(expiresIn($this->media))->toBe(daysFromNow(7))
        ->and(DB::table('media_post')->count())->toBe(0);
});

it('keeps media of a published post forever', function () {
    $post = Post::factory()->scheduled()->create(['workspace_id' => $this->workspace->id]);
    $this->attacher->attach($post, [$this->media->id]);

    $post->update(['status' => PostStatus::Published]);
    expect(expiresIn($this->media))->toBeNull();

    // Still null after the daily sweep.
    Artisan::call('media:cleanup-expired');
    expect(expiresIn($this->media))->toBeNull();
});

it('keeps media used by a published post even if a draft also uses it', function () {
    $published = Post::factory()->create(['workspace_id' => $this->workspace->id, 'status' => PostStatus::Published]);
    $draft = Post::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->attacher->attach($published, [$this->media->id]);
    $this->attacher->attach($draft, [$this->media->id]);

    $draft->update(['content' => 'edit']);

    expect(expiresIn($this->media))->toBeNull();
});

it('sets a new expiry when detached from every post', function () {
    $post = Post::factory()->scheduled()->create(['workspace_id' => $this->workspace->id]);
    $this->attacher->attach($post, [$this->media->id]);

    $this->travel(2)->days();
    $this->attacher->detach($post, $this->media);

    expect(expiresIn($this->media))->toBe(daysFromNow(7));
});

it('sweeps kept media that no post holds any more', function () {
    $post = Post::factory()->scheduled()->create(['workspace_id' => $this->workspace->id]);
    $this->attacher->attach($post, [$this->media->id]);

    // A change that fires no model events.
    Post::acrossWorkspaces()->whereKey($post->id)->update(['status' => PostStatus::Draft]);
    expect(expiresIn($this->media))->toBeNull();

    Artisan::call('media:cleanup-expired');

    expect(expiresIn($this->media))->toBe(daysFromNow(7));
});

it('does not sweep media still on a scheduled post', function () {
    $post = Post::factory()->scheduled()->create(['workspace_id' => $this->workspace->id]);
    $this->attacher->attach($post, [$this->media->id]);

    Artisan::call('media:cleanup-expired');

    expect(expiresIn($this->media))->toBeNull();
});
