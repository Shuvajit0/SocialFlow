<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\Workspace;
use App\Support\ApprovalSettings;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Workspace settings (owners and admins): the approval workflow.
 */
class WorkspaceSettingsController extends Controller
{
    public function edit(): Response
    {
        $workspace = $this->workspace();
        Gate::authorize('manageSettings', $workspace);

        return Inertia::render('workspace-settings/index', [
            'approval' => ApprovalSettings::fromWorkspace($workspace)->toArray(),
            'channels' => Channel::query()->orderBy('name')->get(['id', 'provider', 'name']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('manageSettings', $workspace);

        $data = $request->validate([
            'required' => ['required', 'boolean'],
            'channel_ids' => ['present', 'array', 'max:200'],
            // Rule::exists bypasses the Eloquent scope: constrain the workspace explicitly.
            'channel_ids.*' => ['integer', 'distinct', Rule::exists('channels', 'id')->where('workspace_id', $workspace->id)],
            'admins_bypass' => ['required', 'boolean'],
            'allow_self_approval' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($workspace, $data): void {
            // Other keys in `settings` may change concurrently: merge under a lock.
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);

            (new ApprovalSettings(
                required: (bool) $data['required'],
                channelIds: array_values(array_map('intval', $data['channel_ids'])),
                adminsBypass: (bool) $data['admins_bypass'],
                allowSelfApproval: (bool) $data['allow_self_approval'],
            ))->saveTo($locked);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Workspace settings saved.']);

        return back();
    }

    protected function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
}
