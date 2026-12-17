<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PostTargetStatus;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Admin\Concerns\SearchesText;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminActionRequest;
use App\Http\Requests\Admin\ExtendTrialRequest;
use App\Http\Requests\Admin\GrantCreditsRequest;
use App\Http\Requests\Admin\PlanOverrideRequest;
use App\Models\AdminAuditLog;
use App\Models\PostTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Admin\AdminActions;
use App\Services\Ai\AiCredits;
use App\Services\Billing\BillingPlans;
use App\Services\Billing\BillingSync;
use App\Services\Plans\PlanLimits;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Workspaces in the super-admin panel. Channel tokens are never selected;
 * post content is never sent (only through the audited content endpoint).
 */
class AdminWorkspaceController extends Controller
{
    use SearchesText;

    public function __construct(protected AdminActions $actions) {}

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));

        $workspaces = Workspace::query()
            ->with('owner:id,name,email')
            ->withCount('users')
            ->when($q !== '', function ($query) use ($q): void {
                $query->where(function ($inner) use ($q): void {
                    $this->whereContains($inner, ['name', 'slug'], $q);
                    $inner->orWhereHas('owner', fn ($owner) => $this->whereContains($owner, ['email'], $q));
                });
            })
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Workspace $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'owner_email' => $w->owner?->email,
                'plan' => $w->plan,
                'plan_override' => $w->hasActivePlanOverride() ? $w->plan_override : null,
                'trial_ends_at' => $w->trial_ends_at?->isFuture() ? $w->trial_ends_at->toIso8601String() : null,
                'suspended' => $w->isSuspended(),
                'members' => $w->users_count,
                'created_at' => $w->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/workspaces/index', ['workspaces' => $workspaces, 'q' => $q]);
    }

    public function show(Workspace $workspace, PlanLimits $limits, AiCredits $credits, BillingSync $billing, BillingPlans $plans, CurrentWorkspace $current): Response
    {
        $workspace->load('owner:id,name,email');
        $subscription = $billing->subscription($workspace);

        $members = $workspace->users()->orderBy('users.name')->get(['users.id', 'users.name', 'users.email'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->pivot->role->value]);

        // Explicit columns: tokens never leave the database here.
        $channels = DB::table('channels')
            ->where('workspace_id', $workspace->id)
            ->orderBy('name')
            ->get(['id', 'name', 'provider', 'status', 'created_at'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name, 'provider' => $c->provider, 'status' => $c->status]);

        $failed = PostTarget::acrossWorkspaces()
            ->where('post_targets.workspace_id', $workspace->id)
            ->whereIn('post_targets.status', [PostTargetStatus::Failed, PostTargetStatus::Unknown])
            ->join('channels', 'channels.id', '=', 'post_targets.channel_id')
            ->orderByDesc('post_targets.updated_at')
            ->limit(10)
            ->get(['post_targets.id', 'post_targets.post_id', 'post_targets.status', 'post_targets.error', 'post_targets.attempts', 'post_targets.updated_at', 'channels.name as channel_name', 'channels.provider as channel_provider'])
            ->map(fn (PostTarget $t) => [
                'id' => $t->id,
                'post_id' => $t->post_id,
                'status' => $t->status->value,
                'error' => $t->error,
                'attempts' => $t->attempts,
                'channel' => $t->getAttribute('channel_name'),
                'provider' => $t->getAttribute('channel_provider'),
                'updated_at' => $t->updated_at?->toIso8601String(),
            ]);

        $usage = $current->runAs($workspace, fn () => [
            'channels' => ['used' => $limits->channelsUsed($workspace), 'max' => $limits->maxChannels($workspace)],
            'seats' => ['used' => $limits->membersUsingSeats($workspace), 'max' => $limits->maxMembers($workspace)],
            'clients' => ['used' => $limits->clientMembers($workspace), 'max' => $limits->maxClients($workspace)],
            'ai' => [...$credits->summary($workspace), 'bonus' => $credits->balanceFor($workspace)->text_credits_bonus],
        ]);

        return Inertia::render('admin/workspaces/show', [
            'workspace' => [
                'id' => $workspace->id,
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'created_at' => $workspace->created_at?->toIso8601String(),
                'owner' => $workspace->owner?->only(['id', 'name', 'email']),
                'plan' => $workspace->plan,
                'plan_override' => $workspace->plan_override,
                'plan_override_ends_at' => $workspace->plan_override_ends_at?->toIso8601String(),
                'plan_before_override' => $workspace->plan_before_override,
                'trial_ends_at' => $workspace->trial_ends_at?->toIso8601String(),
                'payment_failed_at' => $workspace->payment_failed_at?->toIso8601String(),
                'billing_grace_ends_at' => $workspace->billing_grace_ends_at?->toIso8601String(),
                'stripe_customer' => $workspace->stripe_id !== null,
                'subscription' => $subscription === null ? null : [
                    'status' => $subscription->stripe_status,
                    'plan' => $plans->planForPrice($subscription->stripe_price),
                    'ends_at' => $subscription->ends_at?->toIso8601String(),
                ],
                'agent_paused' => (bool) $workspace->agent_paused,
                'suspended_at' => $workspace->suspended_at?->toIso8601String(),
                'suspended_reason' => $workspace->suspended_reason,
            ],
            'counts' => [
                'members' => $members->where('role', '!=', WorkspaceRole::Client->value)->count(),
                'clients' => $members->where('role', WorkspaceRole::Client->value)->count(),
                'channels' => $channels->count(),
            ],
            'members' => $members->values(),
            'channels' => $channels->values(),
            'usage' => $usage,
            'failedTargets' => $failed->values(),
            'plans' => array_keys((array) config('plans.plans', [])),
            'audit' => AdminAuditLog::query()->where('subject_type', 'workspace')->where('subject_id', $workspace->id)->latest('id')->limit(20)->get()
                ->map(fn (AdminAuditLog $log) => AdminAuditLogController::present($log)),
        ]);
    }

    public function overridePlan(PlanOverrideRequest $request, Workspace $workspace): RedirectResponse
    {
        $endsAt = CarbonImmutable::parse((string) $request->validated('ends_at'))->endOfDay();
        $plan = (string) $request->validated('plan');
        $this->actions->overridePlan($request->user(), $workspace, $plan, $endsAt, $request->reason());

        return $this->done("{$workspace->name} is on {$plan} until {$endsAt->toFormattedDateString()}.");
    }

    public function clearOverride(AdminActionRequest $request, Workspace $workspace): RedirectResponse
    {
        $this->actions->clearPlanOverride($request->user(), $workspace, $request->reason());

        return $this->done('Plan override removed.');
    }

    public function extendTrial(ExtendTrialRequest $request, Workspace $workspace): RedirectResponse
    {
        $days = (int) $request->validated('days');
        $this->actions->extendTrial($request->user(), $workspace, $days, $request->reason());

        return $this->done("Trial extended by {$days} days.");
    }

    public function grantCredits(GrantCreditsRequest $request, Workspace $workspace): RedirectResponse
    {
        $credits = (int) $request->validated('credits');
        $this->actions->grantAiCredits($request->user(), $workspace, $credits, $request->reason());

        return $this->done("Added {$credits} AI credits for this month.");
    }

    public function pauseAgent(AdminActionRequest $request, Workspace $workspace): RedirectResponse
    {
        $this->actions->pauseAgent($request->user(), $workspace, $request->reason());

        return $this->done('The agent is paused.');
    }

    public function resumeAgent(AdminActionRequest $request, Workspace $workspace): RedirectResponse
    {
        $this->actions->resumeAgent($request->user(), $workspace, $request->reason());

        return $this->done('The agent is running again.');
    }

    public function suspend(AdminActionRequest $request, Workspace $workspace): RedirectResponse
    {
        $this->actions->suspendWorkspace($request->user(), $workspace, $request->reason());

        return $this->done("{$workspace->name} is suspended.");
    }

    public function unsuspend(AdminActionRequest $request, Workspace $workspace): RedirectResponse
    {
        $this->actions->unsuspendWorkspace($request->user(), $workspace, $request->reason());

        return $this->done("{$workspace->name} is active again.");
    }

    public function destroy(AdminActionRequest $request, Workspace $workspace): RedirectResponse
    {
        $name = $workspace->name;
        $this->actions->deleteWorkspace($request->user(), $workspace, $request->reason());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Deleted {$name}."]);

        return redirect()->route('admin.workspaces.index');
    }

    protected function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
