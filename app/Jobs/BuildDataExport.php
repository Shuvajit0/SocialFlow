<?php

namespace App\Jobs;

use App\Jobs\Concerns\RunsLong;
use App\Models\DataExport;
use App\Notifications\DataExportReadyNotification;
use App\Services\Privacy\DataExporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Throwable;

/**
 * Builds a "download your data" zip (DataExporter) and tells its owner
 * (bell + email, signed link). Runs on the reports queue: slow, memory-heavy.
 */
class BuildDataExport implements ShouldQueue
{
    use Dispatchable, Queueable, RunsLong;

    public int $tries = 2;

    public int $timeout = 170;

    public function __construct(public int $exportId)
    {
        $this->onQueue((string) config('reports.queue', 'reports'));
        $this->onLongConnection();
    }

    public function handle(DataExporter $exporter): void
    {
        $export = DataExport::query()->with('user')->find($this->exportId);

        if ($export === null || $export->user === null || $export->status === DataExport::READY) {
            return;
        }

        $exporter->build($export);

        $export->user->notify(DataExportReadyNotification::for($export->refresh()));
    }

    public function failed(?Throwable $e): void
    {
        DataExport::query()->whereKey($this->exportId)->update(['status' => DataExport::FAILED]);
    }
}
