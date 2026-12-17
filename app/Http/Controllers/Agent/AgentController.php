<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Http\Presenters\AgentRunPresenter;
use App\Models\AgentRun;
use App\Models\Workspace;
use App\Services\Agent\AgentKillSwitch;
use App\Services\Agent\AgentLimits;
use App\Services\Agent\AgentPostCreator;
use App\Services\Agent\AgentRuns;
use App\Services\Agent\Exceptions\AgentUnavailable;
use App\Services\Ai\AiCredits;
use App\Services\Ai\Exceptions\InsufficientAiCredits;
use App\Services\Plans\PlanLimits;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agent mode, Assistant (docs/PLAN.md): write a goal and a number of posts,
 * follow the run, read its step log, open its drafts. Owners, admins and
 * editors only. Starting a run only queues it (App\Jobs\RunAgent).
 */
class AgentController extends Controller
{
    public function __construct(protected AgentRunPresenter $presenter) {}

    public function index(Request $request, PlanLimits $limits, AgentKillSwitch $killSwitch, AiCredits $credits): Response
    {
        $workspace = $this->workspace();
        Gate::authorize('useAgent', $workspace);

        $enabled = $limits->agentEnabled($workspace);
        $reason = $killSwitch->reason($workspace);

        return Inertia::render('agent/index', [
            'agent' => [
                'enabled' => $enabled,
                'upgrade_message' => $enabled ? null : $limits->agentMessage(),
                'upgrade_url' => $limits->upgradeUrlFor($request->user(), $workspace),
                'paused' => $workspace->agent_paused,
                'globally_disabled' => $killSwitch->globallyDisabled(),
                'disabled_message' => $reason === null ? null : $killSwitch->message($reason),
                'daily_cap' => AgentLimits::dailyCap($workspace),
                'posts_today' => AgentPostCreator::postsToday(),
                'default_posts' => min(3, max(1, AgentLimits::dailyCap($workspace))),
                'goal_max' => (int) config('agent.limits.goal', 500),
                'can_manage' => Gate::allows('manageSettings', $workspace),
                'token_budget' => $limits->agentTokenBudget($workspace),
            ],
            'credits' => $credits->summary($workspace),
            'runs' => AgentRun::query()
                ->with('user:id,name')
                ->withCount('posts')
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (AgentRun $run) => $this->presenter->summary($run))
                ->values(),
        ]);
    }

    public function store(Request $request, AgentRuns $runs, PlanLimits $limits): RedirectResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('useAgent', $workspace);

        $cap = AgentLimits::dailyCap($workspace);

        $data = $request->validate([
            'goal' => ['required', 'string', 'max:'.config('agent.limits.goal', 500)],
            'requested_posts' => ['required', 'integer', 'min:1', "max:{$cap}"],
        ], [
            'requested_posts.max' => "At most {$cap} posts a day can be drafted by the agent.",
            'requested_posts.min' => 'Ask for at least one post.',
        ]);

        try {
            $run = $runs->start($workspace, $request->user(), trim($data['goal']), (int) $data['requested_posts']);
        } catch (AgentUnavailable $e) {
            abort($e->status, $e->getMessage());
        } catch (InsufficientAiCredits) {
            throw ValidationException::withMessages(['goal' => $limits->aiCreditsMessage()]);
        }

        return to_route('agent.runs.show', $run);
    }

    public function show(AgentRun $run): Response
    {
        Gate::authorize('useAgent', $this->workspace());

        return Inertia::render('agent/show', [
            'run' => $this->presenter->detail($run->load('user:id,name')),
            'pollSeconds' => max(1, (int) config('agent.poll_seconds', 3)),
        ]);
    }

    /**
     * Progress for polling while the run is queued or running.
     */
    public function status(AgentRun $run): JsonResponse
    {
        Gate::authorize('useAgent', $this->workspace());

        return response()->json($this->presenter->detail($run->load('user:id,name')));
    }

    protected function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
}
