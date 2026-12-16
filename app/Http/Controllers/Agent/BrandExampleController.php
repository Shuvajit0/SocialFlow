<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\BrandExample;
use App\Models\Channel;
use App\Services\Agent\BrandExamples;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Brand examples in workspace settings (owners and admins): pin, exclude,
 * paste an example (new workspaces), refresh now.
 */
class BrandExampleController extends Controller
{
    public function __construct(protected BrandExamples $examples) {}

    public function store(Request $request): RedirectResponse
    {
        $workspace = $this->authorizeSettings();

        $data = $request->validate([
            // Rule::exists bypasses Eloquent scopes: constrain the workspace explicitly.
            'channel_id' => ['required', 'integer', Rule::exists('channels', 'id')->where('workspace_id', $workspace)],
            'text' => ['required', 'string', 'max:5000'],
        ]);

        $channel = Channel::query()->findOrFail($data['channel_id']);

        if ($this->examples->manualCount($channel) >= BrandExamples::MAX_MANUAL) {
            throw ValidationException::withMessages(['text' => 'Up to '.BrandExamples::MAX_MANUAL.' pasted examples per channel.']);
        }

        $this->examples->addManual($channel, $data['text']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Example added.']);

        return back();
    }

    public function update(Request $request, BrandExample $example): RedirectResponse
    {
        $this->authorizeSettings();

        $data = $request->validate(['action' => ['required', Rule::in(['pin', 'unpin', 'exclude', 'include'])]]);

        match ($data['action']) {
            'pin' => $this->examples->pin($example),
            'unpin' => $this->examples->unpin($example),
            'exclude' => $this->examples->exclude($example),
            'include' => $this->examples->include($example),
        };

        return back();
    }

    public function refresh(): RedirectResponse
    {
        $this->authorizeSettings();

        Channel::query()->get()->each(fn (Channel $channel) => $this->examples->refresh($channel));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Brand examples refreshed.']);

        return back();
    }

    protected function authorizeSettings(): int
    {
        $workspace = app(CurrentWorkspace::class)->get() ?? abort(404);
        Gate::authorize('manageSettings', $workspace);

        return $workspace->id;
    }
}
