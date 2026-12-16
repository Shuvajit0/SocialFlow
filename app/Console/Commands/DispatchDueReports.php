<?php

namespace App\Console\Commands;

use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Jobs\GenerateReportPdf;
use App\Jobs\SendScheduledReport;
use App\Models\Report;
use App\Models\Workspace;
use App\Services\Plans\PlanLimits;
use App\Services\Reports\ReportPeriods;
use App\Support\ReportSchedule;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Bus;

/**
 * Creates the scheduled report of every workspace whose weekly / monthly
 * send time (owner's timezone) has come, then generates and mails it.
 *
 * Idempotent: one report per workspace and period key (unique index), so
 * running twice (or on two servers) sends each period once. Workspaces whose
 * plan no longer includes scheduled reports are skipped.
 */
#[Signature('reports:dispatch-due')]
#[Description('Generate and email the scheduled analytics reports that are due')]
class DispatchDueReports extends Command
{
    public function handle(PlanLimits $limits, ReportPeriods $periods): int
    {
        $dispatched = 0;

        Workspace::query()
            ->with('owner:id,timezone')
            ->whereNotNull('settings')
            ->chunkById(200, function ($workspaces) use ($limits, $periods, &$dispatched): void {
                foreach ($workspaces as $workspace) {
                    /** @var Workspace $workspace */
                    $schedule = ReportSchedule::fromWorkspace($workspace);

                    if (! $schedule->enabled() || $schedule->recipientIds === [] || ! $limits->scheduledReports($workspace)) {
                        continue;
                    }

                    $timezone = $workspace->owner?->timezone ?: 'UTC';
                    $period = $periods->due($schedule, $timezone);

                    if ($period === null || $this->exists($workspace, (string) $period->key)) {
                        continue;
                    }

                    try {
                        $report = Report::query()->make([
                            'kind' => ReportKind::Scheduled,
                            'period_key' => $period->key,
                            'filters' => ['channel' => null, 'previous_start' => $period->previousStart->toDateString()],
                            'period_start' => $period->start->utc(),
                            'period_end' => $period->end->utc(),
                            'as_of' => now(),
                            'timezone' => $timezone,
                            'status' => ReportStatus::Pending,
                        ]);
                        $report->workspace_id = $workspace->id;
                        $report->save();
                    } catch (UniqueConstraintViolationException) {
                        continue; // Another run created it first.
                    }

                    Bus::chain([
                        new GenerateReportPdf($report->id),
                        new SendScheduledReport($report->id),
                    ])->onQueue(config('reports.queue', 'reports'))->dispatch();

                    $dispatched++;
                }
            });

        $this->components->info("Dispatched {$dispatched} scheduled report(s).");

        return self::SUCCESS;
    }

    protected function exists(Workspace $workspace, string $key): bool
    {
        return Report::acrossWorkspaces()->where('workspace_id', $workspace->id)->where('period_key', $key)->exists();
    }
}
