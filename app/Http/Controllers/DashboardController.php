<?php

namespace App\Http\Controllers;

use App\Enums\PostStatus;
use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Enums\SocialProvider;
use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Jobs\GenerateReportPdf;
use App\Models\Channel;
use App\Models\Post;
use App\Models\Report;
use App\Services\Analytics\AnalyticsDashboard;
use App\Services\Analytics\DateRange;
use App\Services\Analytics\PostInsights;
use App\Services\Onboarding\Onboarding;
use App\Support\CurrentWorkspace;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Analytics overview (docs/PLAN.md, "Analytics dashboard"). Open to every
 * workspace role, clients included (agency reports): it only ever shows
 * published, non-draft posts and their numbers.
 */
class DashboardController extends Controller
{
    use ChecksWorkspaceRole;

    public const DEFAULT_DAYS = 30;

    public function index(Request $request, AnalyticsDashboard $dashboard, PostInsights $insights, Onboarding $onboarding): Response
    {
        abort_unless($this->allowsInWorkspace($request, 'viewAnalytics'), 403);

        $validated = $request->validate([
            'range' => ['nullable', 'integer', Rule::in(DateRange::ALLOWED_DAYS)],
            'channel' => ['nullable', 'integer'],
            // Insights only (the KPI section filters by channel).
            'platform' => ['nullable', Rule::enum(SocialProvider::class)],
        ]);

        $days = (int) ($validated['range'] ?? self::DEFAULT_DAYS);

        // Scoped lookup: a channel of another workspace is simply not found.
        $channel = isset($validated['channel']) ? Channel::query()->findOrFail($validated['channel']) : null;

        $platform = isset($validated['platform']) ? SocialProvider::from($validated['platform']) : null;
        $timezone = $request->user()->timezone ?: 'UTC';
        $range = DateRange::forDays($days, $timezone);

        $channels = Channel::query()->orderBy('name')->get(['id', 'name', 'provider']);

        return Inertia::render('dashboard', [
            'filters' => [
                'range' => $days,
                'channel' => $channel?->id,
                'platform' => $platform?->value,
            ],
            'ranges' => DateRange::ALLOWED_DAYS,
            'channels' => $channels->map(fn (Channel $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'platform' => $c->provider->value,
                'platform_label' => $c->provider->label(),
            ]),
            'platforms' => $channels
                ->map(fn (Channel $c) => $c->provider)
                ->unique(fn (SocialProvider $p) => $p->value)
                ->sortBy(fn (SocialProvider $p) => $p->label())
                ->map(fn (SocialProvider $p) => ['value' => $p->value, 'label' => $p->label()])
                ->values(),
            'analytics' => $dashboard->build($range, $channel),
            // Last 90 days, 7d snapshots only: independent of `range`.
            'insights' => $insights->build($timezone, $channel?->id, $platform),
            'reports' => $this->recentReports($request),
            // Empty state: nothing published in any period yet.
            'hasPublished' => Post::query()->where('status', PostStatus::Published)->exists(),
            // The getting-started checklist (owners and admins, until done or dismissed).
            'onboarding' => $onboarding->forDashboard(app(CurrentWorkspace::class)->get(), $request->user()),
        ]);
    }

    /**
     * The user's own PDF reports and the workspace's scheduled ones whose
     * download links are still valid, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function recentReports(Request $request): array
    {
        return Report::query()
            ->where('created_at', '>=', now()->subDays((int) config('reports.link_days', 7)))
            ->where(fn ($q) => $q->where('requested_by', $request->user()->id)->orWhere('kind', ReportKind::Scheduled))
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (Report $r) => [
                'id' => $r->id,
                'kind' => $r->kind->value,
                'status' => $r->status->value,
                'label' => GenerateReportPdf::periodLabel($r),
                'created_at' => $r->created_at?->toIso8601String(),
                'download_url' => $r->status === ReportStatus::Ready ? $r->downloadUrl() : null,
            ])
            ->all();
    }
}
