<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Http\Controllers\Concerns\ResolvesAnalyticsPeriod;
use App\Http\Controllers\Controller;
use App\Services\Reports\PostCsvExporter;
use App\Support\CurrentWorkspace;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV export of the dashboard's posts (docs/PLAN.md, "Reports"). Every role,
 * clients included, like the dashboard; drafts never appear.
 */
class ReportExportController extends Controller
{
    use ChecksWorkspaceRole, ResolvesAnalyticsPeriod;

    public function csv(Request $request, PostCsvExporter $exporter, CurrentWorkspace $current): StreamedResponse
    {
        abort_unless($this->allowsInWorkspace($request, 'viewAnalytics'), 403);

        [$range, $channel] = $this->analyticsPeriod($request);
        $workspace = $current->get() ?? abort(404);

        // The body is written while the response is sent: keep the tenant explicit.
        return response()->streamDownload(
            fn () => $current->runAs($workspace->id, function () use ($exporter, $range, $channel): void {
                $out = fopen('php://output', 'wb');
                $exporter->write($out, $range, $channel?->id);
                fclose($out);
            }),
            $exporter->fileName($workspace->slug, $range),
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
