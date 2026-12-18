<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use App\Services\Onboarding\Onboarding;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * The dashboard checklist's own actions (owners and admins only). The other
 * steps tick themselves when their data appears (Onboarding::state()).
 */
class OnboardingController extends Controller
{
    public function __construct(protected Onboarding $onboarding) {}

    /**
     * Step 1: the workspace's name and the user's timezone (the one the
     * composer, calendar, analytics and reports use).
     */
    public function workspace(Request $request): RedirectResponse
    {
        $workspace = $this->authorized();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'timezone' => ['required', 'string', 'timezone:all'],
        ]);

        $workspace->forceFill(['name' => trim($data['name'])])->save();
        $request->user()->forceFill(['timezone' => $data['timezone']])->save();
        $this->onboarding->complete($workspace, Onboarding::WORKSPACE);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Workspace saved.')]);

        return back();
    }

    public function skip(Request $request, string $step): RedirectResponse
    {
        $workspace = $this->authorized();

        validator(['step' => $step], ['step' => ['required', Rule::in(Onboarding::OPTIONAL)]])->validate();

        $this->onboarding->skip($workspace, $step);

        return back();
    }

    public function dismiss(): RedirectResponse
    {
        $this->onboarding->dismiss($this->authorized());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Checklist hidden. You can find every step in the sidebar.')]);

        return back();
    }

    protected function authorized(): Workspace
    {
        $workspace = app(CurrentWorkspace::class)->get() ?? abort(404);
        Gate::authorize('manageSettings', $workspace);

        return $workspace;
    }
}
