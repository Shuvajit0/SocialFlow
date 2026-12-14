<?php

namespace App\Services\Media;

use App\Services\Media\Exceptions\MediaProcessingException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Thin wrapper around ffprobe / ffmpeg. Commands are always built as argument
 * arrays (never a shell string) and run with the configured timeout.
 */
class VideoProbe
{
    /**
     * Resolved binaries, or null when either is not installed (`which ffmpeg`).
     *
     * @return array{ffmpeg: string, ffprobe: string}|null
     */
    public function binaries(): ?array
    {
        $finder = new ExecutableFinder;

        $ffmpeg = $this->resolve($finder, (string) config('media.ffmpeg.ffmpeg_binary'));
        $ffprobe = $this->resolve($finder, (string) config('media.ffmpeg.ffprobe_binary'));

        return $ffmpeg === null || $ffprobe === null ? null : ['ffmpeg' => $ffmpeg, 'ffprobe' => $ffprobe];
    }

    /**
     * @return array{width: int|null, height: int|null, duration: float|null}
     */
    public function metadata(string $ffprobe, string $file): array
    {
        $output = $this->run([
            $ffprobe, '-v', 'error',
            '-print_format', 'json',
            '-show_streams', '-show_format',
            $file,
        ]);

        $data = json_decode($output, true);

        if (! is_array($data)) {
            throw new MediaProcessingException('ffprobe returned unreadable output.');
        }

        $video = collect($data['streams'] ?? [])->firstWhere('codec_type', 'video');

        if ($video === null) {
            throw new MediaProcessingException('No video stream found.');
        }

        $duration = $data['format']['duration'] ?? $video['duration'] ?? null;

        return [
            'width' => isset($video['width']) ? (int) $video['width'] : null,
            'height' => isset($video['height']) ? (int) $video['height'] : null,
            'duration' => $duration !== null ? round((float) $duration, 3) : null,
        ];
    }

    /**
     * Extract one frame as PNG into $target.
     */
    public function frame(string $ffmpeg, string $file, string $target, float $at): void
    {
        $this->run([
            $ffmpeg, '-v', 'error', '-y',
            '-ss', (string) $at,
            '-i', $file,
            '-frames:v', '1',
            '-f', 'image2', '-c:v', 'png',
            $target,
        ]);

        if (! is_file($target) || filesize($target) === 0) {
            throw new MediaProcessingException('ffmpeg produced no thumbnail frame.');
        }
    }

    /**
     * @param  array<int, string>  $command
     */
    protected function run(array $command): string
    {
        $process = new Process($command);
        $process->setTimeout((float) config('media.ffmpeg.timeout', 60));

        try {
            $process->run();
        } catch (ProcessTimedOutException $e) {
            throw new MediaProcessingException(basename($command[0]).' timed out after '.$process->getTimeout().'s.', previous: $e);
        }

        if (! $process->isSuccessful()) {
            throw new MediaProcessingException(sprintf(
                '%s failed (exit %s): %s',
                basename($command[0]),
                $process->getExitCode(),
                trim(mb_substr($process->getErrorOutput(), 0, 500)),
            ));
        }

        return $process->getOutput();
    }

    protected function resolve(ExecutableFinder $finder, string $binary): ?string
    {
        if ($binary === '') {
            return null;
        }

        if (str_contains($binary, DIRECTORY_SEPARATOR)) {
            return is_file($binary) && is_executable($binary) ? $binary : null;
        }

        return $finder->find($binary);
    }
}
