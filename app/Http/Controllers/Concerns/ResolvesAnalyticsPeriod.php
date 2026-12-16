<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Controllers\DashboardController;
use App\Models\Channel;
use App\Services\Analytics\DateRange;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The dashboard's `range` + `channel` filters, for the exports: the same
 * validation, so an export always matches what the dashboard shows.
 */
trait ResolvesAnalyticsPeriod
{
    /**
     * @return array{0: DateRange, 1: Channel|null}
     */
    protected function analyticsPeriod(Request $request): array
    {
        $validated = $request->validate([
            'range' => ['nullable', 'integer', Rule::in(DateRange::ALLOWED_DAYS)],
            'channel' => ['nullable', 'integer'],
        ]);

        $days = (int) ($validated['range'] ?? DashboardController::DEFAULT_DAYS);

        // Scoped lookup: a channel of another workspace is simply not found.
        $channel = isset($validated['channel']) ? Channel::query()->findOrFail($validated['channel']) : null;

        return [DateRange::forDays($days, $request->user()->timezone ?: 'UTC'), $channel];
    }
}
