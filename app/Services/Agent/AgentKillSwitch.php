<?php

namespace App\Services\Agent;

use App\Enums\AgentRunStatus;
use App\Enums\ApprovalAction;
use App\Enums\PostSource;
use App\Enums\PostStatus;
use App\Models\AgentRun;
use App\Models\Approval;
use App\Models\Post;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The agent's kill switches (docs/PLAN.md, "Kill switch ar hard limit"):
 *
 * - AGENT_GLOBAL_DISABLE (config agent.global_disable) for the whole system;
 * - the workspace's `agent_paused` toggle (owner / admin, one click);
 * - a super admin's workspace suspension (workspaces.suspended_at).
 *
 * While either is on: no new runs, running runs stop at their next tool call,
 * agent posts can't be approved and the dispatcher skips them. Pausing a
 * workspace also cancels its active runs and sends its scheduled agent posts
 * back to pending_approval.
 */
class AgentKillSwitch
{
    public function __construct(protected CurrentWorkspace $current) {}

    public function globallyDisabled(): bool
    {
        return (bool) config('agent.global_disable', false);
    }

    /**
     * Why the agent is off for this workspace (AgentRun::STOP_*), or null.
     * Reads the flag from the database, not a possibly stale model.
     */
    public function reason(Workspace|int $workspace): ?string
    {
        if ($this->globallyDisabled()) {
            return AgentRun::STOP_GLOBAL_DISABLE;
        }

        $id = $workspace instanceof Workspace ? $workspace->id : $workspace;
        $row = DB::table('workspaces')->where('id', $id)->first(['agent_paused', 'suspended_at']);

        return match (true) {
            $row === null => null,
            $row->suspended_at !== null => AgentRun::STOP_SUSPENDED,
            (bool) $row->agent_paused => AgentRun::STOP_KILL_SWITCH,
            default => null,
        };
    }

    public function isDisabled(Workspace|int $workspace): bool
    {
        return $this->reason($workspace) !== null;
    }

    public function message(?string $reason): string
    {
        return match ($reason) {
            AgentRun::STOP_GLOBAL_DISABLE => 'Agent mode is temporarily turned off for everyone.',
            AgentRun::STOP_SUSPENDED => 'This workspace is suspended. Contact support.',
            default => 'The AI agent is paused for this workspace.',
        };
    }

    /**
     * Pause the agent: flag, cancel active runs, hold agent posts that were
     * already approved. Returns how many posts went back to approval.
     */
    public function pause(Workspace $workspace, ?User $by = null): int
    {
        return DB::transaction(function () use ($workspace, $by): int {
            $workspace->forceFill(['agent_paused' => true])->save();

            $this->cancelActiveRuns($workspace->id, AgentRun::STOP_KILL_SWITCH);

            return $this->current->runAs($workspace, fn (): int => $this->holdAgentPosts($by));
        });
    }

    public function resume(Workspace $workspace): void
    {
        $workspace->forceFill(['agent_paused' => false])->save();
    }

    public function cancelActiveRuns(int $workspaceId, string $reason): int
    {
        return AgentRun::acrossWorkspaces()
            ->where('workspace_id', $workspaceId)
            ->whereIn('status', array_map(fn (AgentRunStatus $s) => $s->value, AgentRunStatus::active()))
            ->update([
                'status' => AgentRunStatus::Cancelled->value,
                'stop_reason' => $reason,
                'finished_at' => CarbonImmutable::now(),
                'updated_at' => CarbonImmutable::now(),
            ]);
    }

    /**
     * Scheduled / approved agent posts of the current workspace go back to
     * pending_approval (publishing ones are already on their way).
     */
    protected function holdAgentPosts(?User $by): int
    {
        $posts = Post::query()
            ->where('source', PostSource::Agent)
            ->whereIn('status', [PostStatus::Scheduled, PostStatus::Approved])
            ->lockForUpdate()
            ->get();

        foreach ($posts as $post) {
            $post->status = PostStatus::PendingApproval;
            $post->save();

            Approval::create([
                'post_id' => $post->id,
                'user_id' => null,
                'action' => ApprovalAction::Submitted,
                'comment' => 'Sent back for approval: the AI agent was paused'.($by ? " by {$by->name}" : '').'.',
            ]);
        }

        return $posts->count();
    }
}
