<?php

namespace App\Http\Controllers;

use App\Enums\SocialProvider;
use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Models\Channel;
use App\Services\Analytics\AnalyticsDashboard;
use App\Services\Analytics\DateRange;
use App\Services\Analytics\PostInsights;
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

    public function index(Request $request, AnalyticsDashboard $dashboard, PostInsights $insights): Response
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
        ]);
    }
}
