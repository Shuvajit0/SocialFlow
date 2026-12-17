<?php

namespace App\Jobs;

use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Jobs\Concerns\RunsLong;
use App\Models\Media;
use App\Services\Media\Exceptions\MediaProcessingException;
use App\Services\Media\VideoProbe;
use App\Support\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Interfaces\ImageManagerInterface;
use Throwable;

/**
 * Builds preview variants and reads metadata for one uploaded media file.
 *
 * Variants (WebP `thumb` / `large` for images, a WebP `thumbnail` for videos)
 * are for previews in the UI only. Publishing always uploads the ORIGINAL
 * file; PublishToChannel just waits until processing has finished.
 *
 * - Images: the header is checked with getimagesize() first; anything over
 *   config('media.max_pixels') fails without ever being decoded.
 * - Videos: needs ffmpeg + ffprobe. Without them the job logs and marks the
 *   media `skipped` (the original is still publishable).
 */
class ProcessMedia implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RunsLong;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $mediaId)
    {
        $this->onQueue((string) config('media.queue', 'media'));
        $this->onLongConnection();
    }

    public function handle(CurrentWorkspace $current, ImageManagerInterface $images, VideoProbe $probe): void
    {
        $media = Media::acrossWorkspaces()->find($this->mediaId);

        if ($media === null || $media->status === MediaStatus::Ready) {
            return;
        }

        $current->runAs($media->workspace_id, fn () => $this->process($media, $images, $probe));
    }

    protected function process(Media $media, ImageManagerInterface $images, VideoProbe $probe): void
    {
        $media->forceFill(['status' => MediaStatus::Processing, 'error' => null])->save();

        $local = $this->localCopy($media);

        try {
            match ($media->type) {
                MediaType::Image => $this->processImage($media, $local, $images),
                MediaType::Video => $this->processVideo($media, $local, $images, $probe),
            };
        } catch (MediaProcessingException $e) {
            $this->fail($media, $e->getMessage());
        } catch (Throwable $e) {
            $this->fail($media, 'Processing failed: '.$e->getMessage());
            report($e);
        } finally {
            @unlink($local);
        }
    }

    protected function processImage(Media $media, string $local, ImageManagerInterface $images): void
    {
        // Header only: never decode an image that would blow up memory.
        $info = @getimagesize($local);

        if ($info === false || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1) {
            throw new MediaProcessingException('The file is not a readable image.');
        }

        [$width, $height] = $info;
        $maxPixels = (int) config('media.max_pixels');

        if ($width * $height > $maxPixels) {
            throw new MediaProcessingException(sprintf(
                'Image is too large (%dx%d, %s pixels; limit %s).',
                $width, $height, number_format($width * $height), number_format($maxPixels),
            ));
        }

        $image = $images->read($local);
        $variants = [];

        foreach ((array) config('media.image_variants') as $name => $maxWidth) {
            $variants[$name] = $this->storeWebp($media, (string) $name, (clone $image)->scaleDown(width: (int) $maxWidth));
        }

        $media->forceFill([
            'width' => $width,
            'height' => $height,
            'variants' => $variants,
            'status' => MediaStatus::Ready,
            'error' => null,
        ])->save();
    }

    protected function processVideo(Media $media, string $local, ImageManagerInterface $images, VideoProbe $probe): void
    {
        $binaries = $probe->binaries();

        if ($binaries === null) {
            Log::warning('ffmpeg not found, skipping video processing.', [
                'media_id' => $media->id,
                'ffmpeg' => config('media.ffmpeg.ffmpeg_binary'),
                'ffprobe' => config('media.ffmpeg.ffprobe_binary'),
            ]);

            $media->forceFill(['status' => MediaStatus::Skipped, 'error' => null])->save();

            return;
        }

        $meta = $probe->metadata($binaries['ffprobe'], $local);

        $frame = tempnam(sys_get_temp_dir(), 'sf-frame-').'.png';

        try {
            $at = $meta['duration'] !== null ? min(1.0, $meta['duration'] / 2) : 0.0;
            $probe->frame($binaries['ffmpeg'], $local, $frame, $at);

            $thumbnail = $this->storeWebp(
                $media,
                'thumbnail',
                $images->read($frame)->scaleDown(width: (int) config('media.ffmpeg.thumbnail_width', 400)),
            );
        } finally {
            @unlink($frame);
        }

        $media->forceFill([
            ...$meta,
            'variants' => ['thumbnail' => $thumbnail],
            'status' => MediaStatus::Ready,
            'error' => null,
        ])->save();
    }

    /**
     * @return array{path: string, width: int, height: int, size: int, mime: string}
     */
    protected function storeWebp(Media $media, string $name, ImageInterface $image): array
    {
        $encoded = $image->toWebp(quality: (int) config('media.webp_quality', 80));
        $path = sprintf('%s/variants/%s/%s.webp', dirname($media->path), pathinfo($media->path, PATHINFO_FILENAME), $name);

        Storage::disk($media->disk)->put($path, (string) $encoded);

        return [
            'path' => $path,
            'width' => $image->width(),
            'height' => $image->height(),
            'size' => strlen((string) $encoded),
            'mime' => 'image/webp',
        ];
    }

    /**
     * Copy the original to a local temp file (the disk may be R2).
     */
    protected function localCopy(Media $media): string
    {
        $stream = Storage::disk($media->disk)->readStream($media->path);

        if ($stream === null) {
            throw new MediaProcessingException("Original file is missing: {$media->path}");
        }

        $local = tempnam(sys_get_temp_dir(), 'sf-media-');
        $target = fopen($local, 'wb');
        stream_copy_to_stream($stream, $target);
        fclose($target);
        fclose($stream);

        return $local;
    }

    protected function fail(Media $media, string $error): void
    {
        Log::warning('Media processing failed.', ['media_id' => $media->id, 'error' => $error]);

        $media->forceFill(['status' => MediaStatus::Failed, 'error' => $error])->save();
    }

    public function failed(?Throwable $e): void
    {
        $media = Media::acrossWorkspaces()->find($this->mediaId);

        if ($media !== null && $media->status->isProcessing()) {
            $media->forceFill(['status' => MediaStatus::Failed, 'error' => $e?->getMessage() ?? 'Processing failed.'])->save();
        }
    }
}
