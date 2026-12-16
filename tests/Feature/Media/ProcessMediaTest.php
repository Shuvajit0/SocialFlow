<?php

use App\Enums\MediaStatus;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Interfaces\ImageManagerInterface;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

beforeEach(function () {
    Storage::fake(config('media.disk'));
    $this->workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
});

function hasFfmpeg(): bool
{
    $finder = new ExecutableFinder;

    return $finder->find('ffmpeg') !== null && $finder->find('ffprobe') !== null;
}

/**
 * A 2 second 320x240 test video made with ffmpeg.
 */
function makeTestVideo(): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'sf-test-').'.mp4';
    $process = new Process([
        'ffmpeg', '-v', 'error', '-y', '-f', 'lavfi', '-i', 'testsrc=duration=2:size=320x240:rate=10',
        '-pix_fmt', 'yuv420p', $path,
    ]);
    $process->mustRun();

    return new UploadedFile($path, 'clip.mp4', 'video/mp4', null, true);
}

it('creates WebP preview variants for an image', function () {
    $media = storedMedia($this->workspace, ['status' => MediaStatus::Pending], UploadedFile::fake()->image('photo.jpg', 3000, 2000));

    runProcessMedia($media);

    $media = freshMedia($media);
    $disk = Storage::disk(config('media.disk'));

    expect($media->status)->toBe(MediaStatus::Ready)
        ->and($media->width)->toBe(3000)
        ->and($media->height)->toBe(2000)
        // jsonb on Postgres does not keep key order, so compare as a set.
        ->and(array_keys($media->variants))->toEqualCanonicalizing(['thumb', 'large'])
        ->and($media->variants['thumb']['width'])->toBe(400)
        ->and($media->variants['large']['width'])->toBe(2048)
        ->and($media->variants['thumb']['mime'])->toBe('image/webp')
        ->and($media->variants['thumb']['path'])->toEndWith('/thumb.webp');

    foreach ($media->variants as $variant) {
        $disk->assertExists($variant['path']);
        expect(getimagesizefromstring($disk->get($variant['path']))['mime'])->toBe('image/webp');
    }

    // The original is untouched: publishing uses it, not a variant.
    $disk->assertExists($media->path);
});

it('never upscales small images', function () {
    $media = storedMedia($this->workspace, ['status' => MediaStatus::Pending], UploadedFile::fake()->image('small.png', 300, 200));

    runProcessMedia($media);

    expect(freshMedia($media)->variants['large']['width'])->toBe(300);
});

it('fails images over the pixel limit without decoding them', function () {
    config(['media.max_pixels' => 100 * 100]);

    $manager = Mockery::mock(ImageManagerInterface::class);
    $manager->shouldNotReceive('read');
    app()->instance(ImageManagerInterface::class, $manager);

    $media = storedMedia($this->workspace, ['status' => MediaStatus::Pending], UploadedFile::fake()->image('huge.png', 200, 200));

    runProcessMedia($media);

    $media = freshMedia($media);

    expect($media->status)->toBe(MediaStatus::Failed)
        ->and($media->error)->toContain('too large')
        ->and($media->variants)->toBeNull();
});

it('fails files that are not readable images', function () {
    $media = storedMedia(
        $this->workspace,
        ['status' => MediaStatus::Pending],
        UploadedFile::fake()->createWithContent('fake.jpg', 'not an image'),
    );

    runProcessMedia($media);

    expect(freshMedia($media)->status)->toBe(MediaStatus::Failed);
});

it('skips video processing and logs when ffmpeg is missing', function () {
    config([
        'media.ffmpeg.ffmpeg_binary' => '/nonexistent/ffmpeg',
        'media.ffmpeg.ffprobe_binary' => '/nonexistent/ffprobe',
    ]);
    Log::spy();

    $media = storedMedia(
        $this->workspace,
        ['status' => MediaStatus::Pending, 'type' => 'video', 'mime' => 'video/mp4'],
        UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4'),
    );

    runProcessMedia($media);

    $media = freshMedia($media);

    expect($media->status)->toBe(MediaStatus::Skipped)
        ->and($media->isReadyForPublishing())->toBeTrue()
        ->and($media->variants)->toBeNull();

    Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_contains($message, 'ffmpeg not found'))->once();
});

it('reads video metadata and makes a WebP thumbnail with ffmpeg', function () {
    $media = storedMedia(
        $this->workspace,
        ['status' => MediaStatus::Pending, 'type' => 'video', 'mime' => 'video/mp4'],
        makeTestVideo(),
    );

    runProcessMedia($media);

    $media = freshMedia($media);

    expect($media->status)->toBe(MediaStatus::Ready)
        ->and($media->width)->toBe(320)
        ->and($media->height)->toBe(240)
        ->and($media->duration)->toEqualWithDelta(2.0, 0.2)
        ->and($media->variants['thumbnail']['mime'])->toBe('image/webp');

    Storage::disk(config('media.disk'))->assertExists($media->variants['thumbnail']['path']);
})->skip(fn () => ! hasFfmpeg(), 'ffmpeg is not installed');

it('fails the video when ffmpeg times out', function () {
    $dir = sys_get_temp_dir().'/sf-slow-'.uniqid();
    mkdir($dir);
    foreach (['ffmpeg', 'ffprobe'] as $bin) {
        file_put_contents("{$dir}/{$bin}", "#!/bin/sh\nsleep 5\n");
        chmod("{$dir}/{$bin}", 0755);
    }

    config([
        'media.ffmpeg.ffmpeg_binary' => "{$dir}/ffmpeg",
        'media.ffmpeg.ffprobe_binary' => "{$dir}/ffprobe",
        'media.ffmpeg.timeout' => 1,
    ]);

    $media = storedMedia(
        $this->workspace,
        ['status' => MediaStatus::Pending, 'type' => 'video', 'mime' => 'video/mp4'],
        UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4'),
    );

    runProcessMedia($media);

    $media = freshMedia($media);

    expect($media->status)->toBe(MediaStatus::Failed)
        ->and($media->error)->toContain('timed out');
});
