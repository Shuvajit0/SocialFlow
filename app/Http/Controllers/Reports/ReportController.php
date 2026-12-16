<?php

namespace App\Http\Controllers\Reports;

use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Http\Controllers\Concerns\ResolvesAnalyticsPeriod;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateReportPdf;
use App\Models\Report;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PDF reports (docs/PLAN.md, "Reports"): generated on the queue, downloaded
 * through a signed link that also requires membership of the report's
 * workspace.
 */
class ReportController extends Controller
{
    use ChecksWorkspaceRole, ResolvesAnalyticsPeriod;

    /**
     * Queue a PDF of what the dashboard shows (range + channel).
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->allowsInWorkspace($request, 'viewAnalytics'), 403);

        [$range, $channel] = $this->analyticsPeriod($request);

        $report = Report::query()->create([
            'requested_by' => $request->user()->id,
            'kind' => ReportKind::Manual,
            'filters' => [
                'range' => $range->days,
                'channel' => $channel?->id,
                'previous_start' => $range->toArray()['previous_start'],
            ],
            'period_start' => $range->start,
            'period_end' => $range->end,
            'as_of' => $range->now,
            'timezone' => $range->timezone,
            'status' => ReportStatus::Pending,
        ]);

        GenerateReportPdf::dispatch($report->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Generating the PDF report. We'll notify you when it's ready."]);

        return back();
    }

    /**
     * Signed (reports.link_days) and for members of the report's workspace
     * only: a signed link that leaks, or a removed member, gets a 403.
     * Outside the `workspace` middleware: works whatever the current workspace.
     */
    public function download(Request $request, int $report): StreamedResponse
    {
        $model = Report::acrossWorkspaces()->find($report);
        $workspace = $model === null ? null : Workspace::find($model->workspace_id);

        abort_if($model === null || $workspace === null, 404);
        abort_unless(Gate::forUser($request->user())->allows('viewAnalytics', $workspace), 403);
        abort_unless($model->status === ReportStatus::Ready && $model->disk !== null && $model->path !== null, 404);

        $disk = Storage::disk($model->disk);
        abort_unless($disk->exists($model->path), 404);

        return $disk->download($model->path, $model->fileName(), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
