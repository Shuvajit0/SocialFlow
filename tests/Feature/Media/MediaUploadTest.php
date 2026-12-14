<?php

use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Enums\WorkspaceRole;
use App\Jobs\ProcessMedia;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake(config('media.disk'));
    Queue::fake();
    $this->freezeTime();

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
});

it('uploads an image to the configured disk and queues processing', function () {
    $this->actingAs($this->owner)
        ->post(route('media.store'), ['file' => UploadedFile::fake()->image('photo.png', 800, 600)])
        ->assertRedirect()
        ->assertSessionHas('status');

    $media = Media::acrossWorkspaces()->sole();

    expect($media->workspace_id)->toBe($this->workspace->id)
        ->and($media->disk)->toBe(config('media.disk'))
        ->and($media->type)->toBe(MediaType::Image)
        ->and($media->mime)->toBe('image/png')
        ->and($media->status)->toBe(MediaStatus::Pending)
        ->and($media->uploaded_by)->toBe($this->owner->id)
        ->and($media->path)->toStartWith("workspaces/{$this->workspace->id}/media/");

    Storage::disk(config('media.disk'))->assertExists($media->path);
    Queue::assertPushedOn('media', ProcessMedia::class, fn (ProcessMedia $job) => $job->mediaId === $media->id);
});

it('uploads a video', function () {
    $this->actingAs($this->owner)
        ->post(route('media.store'), ['file' => UploadedFile::fake()->create('clip.mp4', 2048, 'video/mp4')])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Media::acrossWorkspaces()->sole()->type)->toBe(MediaType::Video);
});

it('expires free plan uploads after 7 days', function () {
    $this->actingAs($this->owner)
        ->post(route('media.store'), ['file' => UploadedFile::fake()->image('a.jpg')]);

    expect(Media::acrossWorkspaces()->sole()->expires_at->toDateTimeString())->toBe(now()->addDays(7)->toDateTimeString());
});

it('expires paid plan uploads after 30 days', function (string $plan) {
    $this->workspace->update(['plan' => $plan]);

    $this->actingAs($this->owner)
        ->post(route('media.store'), ['file' => UploadedFile::fake()->image('a.jpg')]);

    expect(Media::acrossWorkspaces()->sole()->expires_at->toDateTimeString())->toBe(now()->addDays(30)->toDateTimeString());
})->with(['starter', 'pro', 'agency']);

it('reads the retention days from config', function () {
    config(['media.retention_days.free' => 3]);

    $this->actingAs($this->owner)
        ->post(route('media.store'), ['file' => UploadedFile::fake()->image('a.jpg')]);

    expect(Media::acrossWorkspaces()->sole()->expires_at->toDateTimeString())->toBe(now()->addDays(3)->toDateTimeString());
});

it('rejects files that are not images or videos', function () {
    $this->actingAs($this->owner)
        ->post(route('media.store'), ['file' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors('file');

    expect(Media::acrossWorkspaces()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('rejects images over the size limit', function () {
    config(['media.types.image.max_kb' => 100]);

    $this->actingAs($this->owner)
        ->post(route('media.store'), ['file' => UploadedFile::fake()->image('big.jpg')->size(200)])
        ->assertSessionHasErrors('file');

    expect(Media::acrossWorkspaces()->count())->toBe(0);
});

it('applies the video size limit to videos', function () {
    config(['media.types.video.max_kb' => 1000]);

    $this->actingAs($this->owner)
        ->post(route('media.store'), ['file' => UploadedFile::fake()->create('clip.mp4', 2000, 'video/mp4')])
        ->assertSessionHasErrors('file');
});

it('forbids clients from uploading', function () {
    $client = User::factory()->create();
    $this->workspace->addMember($client, WorkspaceRole::Client);
    $client->switchWorkspace($this->workspace);

    $this->actingAs($client)
        ->post(route('media.store'), ['file' => UploadedFile::fake()->image('a.jpg')])
        ->assertForbidden();
});

it('lists only the current workspace media', function () {
    storedMedia($this->workspace, ['original_name' => 'mine.jpg']);
    $other = User::factory()->withWorkspace()->create()->currentWorkspace;
    storedMedia($other, ['original_name' => 'theirs.jpg']);

    $this->actingAs($this->owner)
        ->get(route('media.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('media/index')
            ->has('media.data', 1)
            ->where('media.data.0.name', 'mine.jpg')
            ->where('canManage', true));
});

it('deletes unused media with its files', function () {
    $media = storedMedia($this->workspace, ['variants' => ['thumb' => ['path' => 'v/thumb.webp']]]);
    Storage::disk(config('media.disk'))->put('v/thumb.webp', 'x');

    $this->actingAs($this->owner)
        ->delete(route('media.destroy', $media))
        ->assertRedirect();

    expect(freshMedia($media)->trashed())->toBeTrue();
    Storage::disk(config('media.disk'))->assertMissing([$media->path, 'v/thumb.webp']);
});

it('cannot delete another workspace media', function () {
    $other = User::factory()->withWorkspace()->create()->currentWorkspace;
    $media = storedMedia($other);

    $this->actingAs($this->owner)
        ->delete(route('media.destroy', $media))
        ->assertNotFound();

    expect(freshMedia($media)->trashed())->toBeFalse();
});
