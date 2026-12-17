<?php

namespace App\Jobs;

use App\Enums\ReportStatus;
use App\Jobs\Concerns\RunsLong;
use App\Models\Report;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\ScheduledReportNotification;
use App\Services\Analytics\AnalyticsDashboard;
use App\Support\CurrentWorkspace;
use App\Support\ReportSchedule;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * Mails a generated scheduled report to the workspace's chosen recipients
 * who are still members right now (a removed member gets nothing). One
 * report_deliveries row per recipient is claimed before queueing the mail,
 * so a retry never mails anyone twice.
 */
class SendScheduledReport implements ShouldQueue
{
    use Dispatchable, Queueable, RunsLong;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public function __construct(public int $reportId)
    {
        $this->onQueue(config('reports.queue', 'reports'));
        $this->onLongConnection();
    }

    public function handle(CurrentWorkspace $current, AnalyticsDashboard $dashboard): void
    {
        $report = Report::acrossWorkspaces()->find($this->reportId);
        $workspace = $report === null ? null : Workspace::find($report->workspace_id);

        if ($report === null || $workspace === null || $report->status !== ReportStatus::Ready) {
            return;
        }

        $schedule = ReportSchedule::fromWorkspace($workspace);

        // Current members among the chosen recipients, checked now.
        $recipients = $workspace->users()->whereKey($schedule->recipientIds)->get();

        if ($recipients->isEmpty()) {
            return;
        }

        $kpis = $current->runAs($workspace, function () use ($report, $dashboard): array {
            $range = $report->dateRange();
            $totals = $dashboard->periodTotals($range->start, $range->end, $range->now);

            return [
                'posts' => $totals['posts'],
                'reach' => $totals['reach'],
                'impressions' => $totals['impressions'],
                'engagement_rate' => $totals['engagement_rate'],
            ];
        });

        $downloadUrl = $report->downloadUrl();
        $periodLabel = GenerateReportPdf::periodLabel($report);
        $frequency = str_starts_with((string) $report->period_key, 'monthly:') ? 'monthly' : 'weekly';

        foreach ($recipients as $user) {
            /** @var User $user */
            $claimed = DB::table('report_deliveries')->insertOrIgnore([
                'report_id' => $report->id,
                'user_id' => $user->id,
                'sent_at' => now(),
            ]);

            if ($claimed === 0) {
                continue;
            }

            $user->notify(new ScheduledReportNotification(
                $workspace->id,
                $workspace->name,
                $report->id,
                $frequency,
                $periodLabel,
                $kpis,
                $downloadUrl,
            ));
        }
    }
}
