<?php

namespace App\Jobs;

use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Jobs\Concerns\RunsLong;
use App\Models\Channel;
use App\Models\Report;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\ReportReadyNotification;
use App\Services\Reports\ReportPdf;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Renders a report's PDF and stores it on the media disk
 * (reports/{workspace}/{uuid}.pdf). A manual report then notifies its
 * requester; a scheduled one is mailed by SendScheduledReport (chained).
 */
class GenerateReportPdf implements ShouldQueue
{
    use Dispatchable, Queueable, RunsLong;

    public int $tries = 3;

    public int $timeout = 150;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    public function __construct(public int $reportId)
    {
        $this->onQueue(config('reports.queue', 'reports'));
        $this->onLongConnection();
    }

    public function handle(CurrentWorkspace $current, ReportPdf $pdf): void
    {
        $report = Report::acrossWorkspaces()->find($this->reportId);

        if ($report === null || $report->status === ReportStatus::Ready) {
            return;
        }

        $workspace = Workspace::find($report->workspace_id);

        if ($workspace === null) {
            return;
        }

        $current->runAs($workspace, function () use ($report, $workspace, $pdf): void {
            $channel = $report->channelId() === null ? null : Channel::query()->find($report->channelId());
            $range = $report->dateRange();
            $bytes = $pdf->render($workspace, $range, $channel);

            $disk = (string) config('media.disk', 'local');
            $path = "reports/{$workspace->id}/".Str::uuid().'.pdf';
            Storage::disk($disk)->put($path, $bytes);

            $report->forceFill([
                'status' => ReportStatus::Ready,
                'disk' => $disk,
                'path' => $path,
                'error' => null,
                'generated_at' => now(),
            ])->save();

            if ($report->kind === ReportKind::Manual && $report->requested_by !== null) {
                User::find($report->requested_by)?->notify(new ReportReadyNotification(
                    $workspace->id,
                    $workspace->name,
                    $report->id,
                    self::periodLabel($report),
                    $report->downloadUrl(),
                ));
            }
        });
    }

    public function failed(?Throwable $e): void
    {
        Report::acrossWorkspaces()->whereKey($this->reportId)->update([
            'status' => ReportStatus::Failed->value,
            'error' => Str::limit((string) $e?->getMessage(), 1000),
        ]);
    }

    public static function periodLabel(Report $report): string
    {
        $start = CarbonImmutable::instance($report->period_start)->setTimezone($report->timezone);
        $end = CarbonImmutable::instance($report->period_end)->setTimezone($report->timezone)->subSecond();

        return $start->format('M j').' – '.$end->format('M j, Y');
    }
}
