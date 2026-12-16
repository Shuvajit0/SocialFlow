<?php

namespace App\Services\Agent;

use App\Enums\PostStatus;
use App\Models\AgentRun;
use App\Models\Post;
use App\Models\Workspace;
use App\Notifications\AgentDraftsReadyNotification;
use App\Services\Notifications\Recipients;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Tells approvers about a run's drafts, once per post (ids kept in
 * plan.announced). Call with the run's workspace as CurrentWorkspace.
 */
class AgentApprovalRequests
{
    public function __construct(protected Recipients $recipients) {}

    /**
     * @param  array<int, int>|null  $postIds  null = every draft of the run
     * @return array<int, int> the posts announced now
     */
    public function announce(AgentRun $run, ?array $postIds = null): array
    {
        $ids = DB::transaction(function () use ($run, $postIds): array {
            $fresh = AgentRun::query()->lockForUpdate()->findOrFail($run->id);
            $already = array_map('intval', (array) (($fresh->plan ?? [])['announced'] ?? []));

            $ids = Post::query()
                ->where('agent_run_id', $run->id)
                ->where('status', PostStatus::PendingApproval)
                ->when($postIds !== null, fn ($q) => $q->whereKey($postIds))
                ->whereNotIn('id', $already)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($ids !== []) {
                $fresh->mergePlan(['announced' => [...$already, ...$ids]])->save();
                $run->plan = $fresh->plan;
            }

            return $ids;
        });

        if ($ids !== []) {
            $workspace = Workspace::query()->findOrFail($run->workspace_id);

            Notification::send(
                $this->recipients->forAgentDrafts($workspace->id),
                new AgentDraftsReadyNotification($workspace->id, $workspace->name, $run->id, count($ids)),
            );
        }

        return $ids;
    }

    /**
     * @param  array<int, int>  $postIds
     */
    public function allAnnounced(AgentRun $run, array $postIds): bool
    {
        $plan = AgentRun::query()->findOrFail($run->id)->plan ?? [];
        $already = array_map('intval', (array) ($plan['announced'] ?? []));

        return $postIds !== [] && array_diff($postIds, $already) === [];
    }
}
