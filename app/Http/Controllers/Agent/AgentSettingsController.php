<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Agent\AgentKillSwitch;
use App\Services\Agent\AgentLimits;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * The workspace's agent kill switch and daily cap (owners and admins).
 * The cap can only be lowered below AgentLimits::MAX_POSTS_PER_DAY.
 */
class AgentSettingsController extends Controller
{
    public function update(Request $request, AgentKillSwitch $killSwitch): RedirectResponse
    {
        $workspace = app(CurrentWorkspace::class)->get() ?? abort(404);
        Gate::authorize('manageSettings', $workspace);

        $data = $request->validate([
            'paused' => ['sometimes', 'boolean'],
            'daily_cap' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.AgentLimits::MAX_POSTS_PER_DAY],
        ], [
            'daily_cap.max' => 'The agent can draft at most '.AgentLimits::MAX_POSTS_PER_DAY.' posts a day.',
        ]);

        $message = 'Agent settings saved.';

        if (array_key_exists('daily_cap', $data)) {
            $workspace->forceFill(['agent_daily_cap' => $data['daily_cap']])->save();
        }

        if (array_key_exists('paused', $data)) {
            if ($data['paused'] && ! $workspace->agent_paused) {
                $held = $killSwitch->pause(Workspace::query()->findOrFail($workspace->id), $request->user());
                $message = 'AI agent paused.'.($held > 0 ? " {$held} approved agent post(s) went back to approval." : '');
            } elseif (! $data['paused'] && $workspace->agent_paused) {
                $killSwitch->resume($workspace);
                $message = 'AI agent resumed.';
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
