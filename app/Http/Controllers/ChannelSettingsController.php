<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Http\Requests\Channels\StoreTimeSlotRequest;
use App\Models\Channel;
use App\Models\TimeSlot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Per-channel settings: the weekly queue time slots.
 */
class ChannelSettingsController extends Controller
{
    use ChecksWorkspaceRole;

    public function show(Request $request, Channel $channel): Response
    {
        return Inertia::render('channels/settings', [
            'channel' => $channel->only(['id', 'provider', 'name', 'avatar', 'status']),
            'slots' => $channel->timeSlots()->get(['id', 'day_of_week', 'time', 'timezone']),
            'days' => TimeSlot::DAYS,
            'timezone' => $request->user()->timezone ?: 'UTC',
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

    public function destroySlot(Request $request, Channel $channel, TimeSlot $timeSlot): RedirectResponse
    {
        abort_unless($this->canManageChannels($request), 403);

        $timeSlot->delete();

        return back()->with('status', 'Slot removed.');
    }
}
