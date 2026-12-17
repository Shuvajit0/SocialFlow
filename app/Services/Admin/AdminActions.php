<?php

namespace App\Services\Admin;

use App\Models\Post;
use App\Models\PostTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Agent\AgentKillSwitch;
use App\Services\Ai\AiCredits;
use App\Services\Billing\BillingSync;
use App\Services\Privacy\AccountEraser;
use App\Services\Privacy\WorkspaceEraser;
use App\Support\CurrentWorkspace;
use App\Support\SuperAdmins;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Every super-admin action (docs/PLAN.md, "Super-admin panel"). Each one runs
 * in a transaction with its AdminAudit row, so an action is never done
 * without its audit row and a failed action leaves none.
 */
class AdminActions
{
    public function __construct(
        protected AdminAudit $audit,
        protected BillingSync $billing,
        protected AiCredits $credits,
        protected AgentKillSwitch $killSwitch,
        protected WorkspaceSuspension $suspension,
        protected AccountEraser $accountEraser,
        protected WorkspaceEraser $workspaceEraser,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Users
    |--------------------------------------------------------------------------
    */

    public function resendVerification(User $admin, User $user, string $reason): void
    {
        if ($user->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['user' => 'This email address is already verified.']);
        }

        DB::transaction(function () use ($admin, $user, $reason): void {
            $this->audit->record($admin, 'user.resend_verification', $user, $reason);
            $user->sendEmailVerificationNotification();
        });
    }

    public function suspendUser(User $admin, User $user, string $reason): void
    {
        $this->refuseSelfOrAdmin($admin, $user, 'suspend');

        DB::transaction(function () use ($admin, $user, $reason): void {
            $user->forceFill([
                'suspended_at' => now(),
                'suspended_reason' => mb_substr(trim($reason), 0, 1000),
            ]);
            // Remember-me cookies stop working too.
            $user->setRememberToken(Str::random(60));
            $user->save();

            // Database sessions are removed here; any other session driver is
            // logged out on its next request (EnsureUserNotSuspended).
            $sessions = DB::table('sessions')->where('user_id', $user->id)->delete();

            $this->audit->record($admin, 'user.suspend', $user, $reason, ['sessions_removed' => $sessions]);
        });
    }

    public function unsuspendUser(User $admin, User $user, string $reason): void
    {
        DB::transaction(function () use ($admin, $user, $reason): void {
            $user->forceFill(['suspended_at' => null, 'suspended_reason' => null])->save();
            $this->audit->record($admin, 'user.unsuspend', $user, $reason);
        });
    }

    /**
     * Same rules as "Delete account": a billing owner must transfer or
     * delete their workspaces first (422).
     */
    public function deleteUser(User $admin, User $user, string $reason): void
    {
        $this->refuseSelfOrAdmin($admin, $user, 'delete');
        $this->accountEraser->ensureErasable($user);

        DB::transaction(function () use ($admin, $user, $reason): void {
            $this->audit->record($admin, 'user.delete', $user, $reason, ['workspaces' => $user->workspaces()->count()]);
            $this->accountEraser->erase($user);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Workspaces
    |--------------------------------------------------------------------------
    */

    public function overridePlan(User $admin, Workspace $workspace, string $plan, DateTimeInterface $endsAt, string $reason): void
    {
        DB::transaction(function () use ($admin, $workspace, $plan, $endsAt, $reason): void {
            $from = $workspace->fresh()?->plan;
            $this->billing->overridePlan($workspace, $plan, $endsAt);
            $this->audit->record($admin, 'workspace.plan_override', $workspace, $reason, [
                'from' => $from,
                'plan' => $plan,
                'ends_at' => $endsAt->format(DATE_ATOM),
            ]);
        });
    }

    public function clearPlanOverride(User $admin, Workspace $workspace, string $reason): void
    {
        if ($workspace->plan_override === null) {
            throw ValidationException::withMessages(['plan' => 'This workspace has no plan override.']);
        }

        DB::transaction(function () use ($admin, $workspace, $reason): void {
            $plan = $this->billing->endOverride($workspace);
            $this->audit->record($admin, 'workspace.plan_override_cleared', $workspace, $reason, [
                'override' => $workspace->plan_override,
                'plan' => $plan,
            ]);
        });
    }

    public function extendTrial(User $admin, Workspace $workspace, int $days, string $reason): void
    {
        DB::transaction(function () use ($admin, $workspace, $days, $reason): void {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            $from = $locked->trial_ends_at;
            $base = $from !== null && $from->isFuture() ? $from : now();

            $locked->forceFill([
                'trial_ends_at' => $base->copy()->addDays($days),
                'trial_reminded_at' => null,
            ])->save();

            $plan = $this->billing->apply($locked);

            $this->audit->record($admin, 'workspace.trial_extend', $workspace, $reason, [
                'days' => $days,
                'from' => $from?->toIso8601String(),
                'to' => $locked->trial_ends_at?->toIso8601String(),
                'plan' => $plan,
            ]);
        });
    }

    public function grantAiCredits(User $admin, Workspace $workspace, int $credits, string $reason): void
    {
        DB::transaction(function () use ($admin, $workspace, $credits, $reason): void {
            $balance = $this->credits->grantBonus($workspace, $credits);
            $this->audit->record($admin, 'workspace.ai_credits_grant', $workspace, $reason, [
                'credits' => $credits,
                'period_start' => $balance->period_start->toDateString(),
                'limit' => $balance->text_credits_limit,
            ]);
        });
    }

    public function pauseAgent(User $admin, Workspace $workspace, string $reason): void
    {
        DB::transaction(function () use ($admin, $workspace, $reason): void {
            $held = $this->killSwitch->pause($workspace);
            $this->audit->record($admin, 'workspace.agent_pause', $workspace, $reason, ['posts_held' => $held]);
        });
    }

    public function resumeAgent(User $admin, Workspace $workspace, string $reason): void
    {
        DB::transaction(function () use ($admin, $workspace, $reason): void {
            $this->killSwitch->resume($workspace);
            $this->audit->record($admin, 'workspace.agent_resume', $workspace, $reason);
        });
    }

    public function suspendWorkspace(User $admin, Workspace $workspace, string $reason): void
    {
        if ($workspace->isSuspended()) {
            throw ValidationException::withMessages(['workspace' => 'This workspace is already suspended.']);
        }

        DB::transaction(function () use ($admin, $workspace, $reason): void {
            $this->suspension->suspend($workspace, $reason);
            $this->audit->record($admin, 'workspace.suspend', $workspace, $reason);
        });
    }

    public function unsuspendWorkspace(User $admin, Workspace $workspace, string $reason): void
    {
        if (! $workspace->isSuspended()) {
            throw ValidationException::withMessages(['workspace' => 'This workspace is not suspended.']);
        }

        DB::transaction(function () use ($admin, $workspace, $reason): void {
            $toDraft = $this->suspension->unsuspend($workspace);
            $this->audit->record($admin, 'workspace.unsuspend', $workspace, $reason, ['posts_to_draft' => $toDraft]);
        });
    }

    public function deleteWorkspace(User $admin, Workspace $workspace, string $reason): void
    {
        DB::transaction(function () use ($admin, $workspace, $reason): void {
            $this->audit->record($admin, 'workspace.delete', $workspace, $reason, ['owner_id' => $workspace->owner_id]);
            $this->workspaceEraser->erase($workspace);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Privacy
    |--------------------------------------------------------------------------
    */

    /**
     * Post content is never in the panel's pages; reading it is its own
     * audited action.
     *
     * @return array{content: string, overrides: array<int, array{channel: string|null, content: string}>}
     */
    public function viewPostContent(User $admin, Post $post, string $reason): array
    {
        return DB::transaction(function () use ($admin, $post, $reason): array {
            $this->audit->record($admin, 'post.view_content', $post, $reason, ['workspace_id' => $post->workspace_id]);

            $overrides = app(CurrentWorkspace::class)->runAs($post->workspace_id, fn (): array => PostTarget::query()
                ->with('channel:id,workspace_id,name')
                ->where('post_id', $post->id)
                ->whereNotNull('override_content')
                ->get()
                ->map(fn (PostTarget $target) => ['channel' => $target->channel?->name, 'content' => (string) $target->override_content])
                ->values()
                ->all());

            return ['content' => (string) $post->content, 'overrides' => $overrides];
        });
    }

    protected function refuseSelfOrAdmin(User $admin, User $user, string $verb): void
    {
        if ($user->is($admin) || SuperAdmins::listed($user)) {
            throw ValidationException::withMessages(['user' => "You can't {$verb} a super admin here."]);
        }
    }
}
