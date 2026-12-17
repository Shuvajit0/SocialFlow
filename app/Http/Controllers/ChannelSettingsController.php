<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Http\Requests\Channels\StoreTimeSlotRequest;
use App\Models\Channel;
use App\Models\TimeSlot;
use App\Services\Analytics\PostInsights;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Per-channel settings: the weekly queue time slots, and slot suggestions
 * from the analytics best times (PostInsights::suggestionsFor).
 */
class ChannelSettingsController extends Controller
{
    use ChecksWorkspaceRole;

    public function show(Request $request, Channel $channel, PostInsights $insights): Response
    {
        $timezone = $request->user()->timezone ?: 'UTC';
        $slots = $channel->timeSlots()->get(['id', 'day_of_week', 'time', 'timezone']);
        $suggestions = $insights->suggestionsFor($channel, $timezone);
        $existing = $slots->map(fn (TimeSlot $s) => $s->day_of_week.' '.$s->time)->all();

        return Inertia::render('channels/settings', [
            'channel' => [...$channel->only(['id', 'provider', 'name', 'status']), 'avatar_url' => $channel->avatarUrl()],
            'slots' => $slots,
            'days' => TimeSlot::DAYS,
            'timezone' => $timezone,
            'suggestions' => [
                'source' => $suggestions['source'],
                'source_label' => $suggestions['source_label'],
                'slots' => array_map(fn (array $s) => [
                    'day_of_week' => $s['day_of_week'],
                    'time' => $s['time'],
                    'label' => $s['label'],
                    'posts' => $s['posts'],
                    'engagement_rate' => $s['engagement_rate'],
                    'exists' => in_array($s['day_of_week'].' '.$s['time'], $existing, true),
                ], $suggestions['slots']),
            ],
            'canManage' => $this->canManageChannels($request),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function storeSlot(StoreTimeSlotRequest $request, Channel $channel): RedirectResponse
    {
        abort_unless($this->canManageChannels($request), 403);

        $slot = $channel->timeSlots()->create($request->validated());

        return back()->with('status', 'Added '.TimeSlot::DAYS[$slot->day_of_week]." {$slot->time} slot.");
    }

    /**
     * Adds the suggested slots the user confirmed (the ones the dialog
     * showed), but only those that are still current suggestions: the
     * server recomputes them and never trusts the client's list. Slots the
     * channel already has are not duplicated.
     */
    public function storeSuggestedSlots(Request $request, Channel $channel, PostInsights $insights): RedirectResponse
    {
        abort_unless($this->canManageChannels($request), 403);

        $validated = $request->validate([
            'slots' => ['required', 'array', 'min:1', 'max:'.max(1, (int) config('analytics.insights.best_times', 3))],
            'slots.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'slots.*.time' => ['required', 'date_format:H:i'],
        ]);

        $timezone = $request->user()->timezone ?: 'UTC';
        $current = collect($insights->suggestionsFor($channel, $timezone)['slots'])
            ->map(fn (array $s) => $s['day_of_week'].' '.$s['time'])
            ->all();

        $added = $existed = $stale = 0;

        foreach (collect($validated['slots'])->unique(fn (array $s) => $s['day_of_week'].' '.$s['time']) as $slot) {
            if (! in_array((int) $slot['day_of_week'].' '.$slot['time'], $current, true)) {
                $stale++;

                continue;
            }

            $created = $channel->timeSlots()->firstOrCreate(
                ['day_of_week' => (int) $slot['day_of_week'], 'time' => $slot['time']],
                ['timezone' => $timezone],
            );

            $created->wasRecentlyCreated ? $added++ : $existed++;
        }

        $message = $added === 0 ? 'No new slots added.' : "Added {$added} suggested ".str('slot')->plural($added).'.';

        if ($existed > 0) {
            $message .= " {$existed} already existed.";
        }

        if ($stale > 0) {
            $message .= " Skipped {$stale} that ".($stale === 1 ? 'is' : 'are').' no longer a best time.';
        }

        return back()->with('status', $message);
    }

    public function destroySlot(Request $request, Channel $channel, TimeSlot $timeSlot): RedirectResponse
    {
        abort_unless($this->canManageChannels($request), 403);

        $timeSlot->delete();

        return back()->with('status', 'Slot removed.');
    }
}
