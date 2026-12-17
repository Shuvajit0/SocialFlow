<?php

namespace App\Jobs;

use App\Jobs\Concerns\RunsLong;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes files of erased data (media originals and variants, reports, logo,
 * avatars, exports) after their database rows are gone. Idempotent: a missing
 * file is not an error, so a retry finishes what is left.
 */
class DeleteStoredFiles implements ShouldQueue
{
    use Dispatchable, Queueable, RunsLong;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600, 3600];

    /**
     * @param  list<array{disk: string, path: string}>  $files
     */
    public function __construct(public array $files)
    {
        $this->onQueue((string) config('media.queue', 'media'));
        $this->onLongConnection();
    }

    public function handle(): void
    {
        foreach (collect($this->files)->groupBy('disk') as $disk => $files) {
            $paths = $files->pluck('path')->filter()->unique()->values()->all();

            foreach (array_chunk($paths, 500) as $chunk) {
                Storage::disk((string) $disk)->delete($chunk);
            }
        }
    }
}
