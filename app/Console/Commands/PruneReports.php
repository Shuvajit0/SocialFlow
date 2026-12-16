<?php

namespace App\Console\Commands;

use App\Models\Report;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes report PDFs (file + row) older than reports.keep_days: their
 * download links expired after reports.link_days anyway. Scheduled reports'
 * rows are kept (without a file) so their period key still blocks a resend.
 */
#[Signature('reports:prune')]
#[Description('Delete expired report PDFs')]
class PruneReports extends Command
{
    public function handle(): int
    {
        $cutoff = now()->subDays((int) config('reports.keep_days', 8));
        $deleted = 0;

        Report::acrossWorkspaces()
            ->where('created_at', '<', $cutoff)
            ->where(fn ($q) => $q->whereNotNull('path')->orWhereNull('period_key'))
            ->chunkById(200, function ($reports) use (&$deleted): void {
                foreach ($reports as $report) {
                    /** @var Report $report */
                    if ($report->disk !== null && $report->path !== null) {
                        Storage::disk($report->disk)->delete($report->path);
                    }

                    if ($report->period_key === null) {
                        $report->delete();
                    } else {
                        $report->forceFill(['path' => null])->save();
                    }

                    $deleted++;
                }
            });

        $this->components->info("Pruned {$deleted} report(s).");

        return self::SUCCESS;
    }
}
