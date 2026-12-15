<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Models\Channel;
use App\Services\Analytics\AnalyticsDashboard;
use App\Services\Analytics\DateRange;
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

    public function index(Request $request, AnalyticsDashboard $dashboard): Response
    {
        abort_unless($this->allowsInWorkspace($request, 'viewAnalytics'), 403);

        $validated = $request->validate([
            'range' => ['nullable', 'integer', Rule::in(DateRange::ALLOWED_DAYS)],
            'channel' => ['nullable', 'integer'],
        ]);

        $days = (int) ($validated['range'] ?? self::DEFAULT_DAYS);

        // Scoped lookup: a channel of another workspace is simply not found.
        $channel = isset($validated['channel']) ? Channel::query()->findOrFail($validated['channel']) : null;

        $range = DateRange::forDays($days, $request->user()->timezone ?: 'UTC');

        return Inertia::render('dashboard', [
            'filters' => [
                'range' => $days,
                'channel' => $channel?->id,
            ],
            'ranges' => DateRange::ALLOWED_DAYS,
            'channels' => Channel::query()
                ->orderBy('name')
                ->get(['id', 'name', 'provider'])
                ->map(fn (Channel $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'platform' => $c->provider->value,
                    'platform_label' => $c->provider->label(),
                ]),
            'analytics' => $dashboard->build($range, $channel),
        ]);
    }
}
