<?php

namespace App\Console\Commands;

use App\Models\DataExport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('exports:prune')]
#[Description('Delete expired data export zips and their rows')]
class PruneDataExports extends Command
{
    public function handle(): int
    {
        $count = 0;

        DataExport::query()
            ->where(fn ($q) => $q->where('expires_at', '<=', now())
                // Never finished (failed, or stuck pending for a day).
                ->orWhere(fn ($q) => $q->where('status', '!=', DataExport::READY)->where('created_at', '<=', now()->subDay())))
            ->chunkById(200, function ($exports) use (&$count): void {
                foreach ($exports as $export) {
                    if ($export->disk !== null && $export->path !== null) {
                        Storage::disk($export->disk)->delete($export->path);
                    }

                    $export->delete();
                    $count++;
                }
            });

        $this->info("Pruned {$count} data exports.");

        return self::SUCCESS;
    }
}
