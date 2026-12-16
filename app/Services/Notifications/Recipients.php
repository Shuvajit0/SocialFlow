<?php

namespace App\Services\Notifications;

use App\Enums\ApprovalAction;
use App\Enums\WorkspaceRole;
use App\Models\Approval;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who gets which notification. Only current members are ever returned (the
 * notification re-checks membership when it is sent), and the person who
 * caused the event is always left out.
 */
class Recipients
{
    /**
     * Owners, admins and approvers; never the submitter, and never clients.
     *
     * @return Collection<int, User>
     */
    public function forApprovalRequest(Post $post, User $submitter): Collection
    {
        return $this->withRoles($post->workspace_id, [WorkspaceRole::Owner, WorkspaceRole::Admin, WorkspaceRole::Approver])
            ->reject(fn (User $u) => $u->is($submitter))
            ->values();
    }

    /**
     * The person who last submitted the post (author if there is no history).
     *
     * @return Collection<int, User>
     */
    public function forDecision(Post $post, User $approver): Collection
    {
        $submitterId = Approval::acrossWorkspaces()
            ->where('post_id', $post->id)
            ->where('action', ApprovalAction::Submitted)
            ->orderByDesc('id')
            ->value('user_id') ?? $post->author_id;

        return $this->members($post->workspace_id, [$submitterId])
            ->reject(fn (User $u) => $u->is($approver))
            ->values();
    }

    /**
     * Post author and everyone who commented on it before; never the commenter.
     * Clients are left out of internal comments and of comments on drafts.
     *
     * @return Collection<int, User>
     */
    public function forComment(PostComment $comment, Post $post): Collection
    {
        $ids = PostComment::acrossWorkspaces()
            ->where('post_id', $post->id)
            ->where('id', '<', $comment->id)
            ->pluck('user_id')
            ->push($post->author_id)
            ->all();

        return $this->members($post->workspace_id, $ids)
            ->reject(fn (User $u) => $u->id === $comment->user_id)
            ->reject(fn (User $u) => $u->pivot->role === WorkspaceRole::Client
                && ($comment->internal || ! $post->isVisibleTo(WorkspaceRole::Client)))
            ->values();
    }

    /**
     * @return Collection<int, User>
     */
    public function admins(int $workspaceId): Collection
    {
        return $this->withRoles($workspaceId, [WorkspaceRole::Owner, WorkspaceRole::Admin]);
    }

    /**
     * Who reviews agent drafts: owners, admins and approvers (the Agent is
     * the submitter, so nobody is left out).
     *
     * @return Collection<int, User>
     */
    public function forAgentDrafts(int $workspaceId): Collection
    {
        return $this->withRoles($workspaceId, [WorkspaceRole::Owner, WorkspaceRole::Admin, WorkspaceRole::Approver]);
    }

    /**
     * Post author plus owners and admins.
     *
     * @return Collection<int, User>
     */
    public function forPublishProblem(Post $post): Collection
    {
        return $this->admins($post->workspace_id)
            ->merge($this->members($post->workspace_id, [$post->author_id]))
            ->unique('id')
            ->values();
    }

    /**
     * Current members among the given user ids.
     *
     * @param  array<int, int|null>  $userIds
     * @return Collection<int, User>
     */
    public function members(int $workspaceId, array $userIds): Collection
    {
        $ids = array_values(array_unique(array_filter($userIds)));

        if ($ids === []) {
            return new Collection;
        }

        return $this->workspace($workspaceId)?->users()->whereKey($ids)->orderBy('users.id')->get() ?? new Collection;
    }

    /**
     * @param  array<int, WorkspaceRole>  $roles
     * @return Collection<int, User>
     */
    protected function withRoles(int $workspaceId, array $roles): Collection
    {
        return $this->workspace($workspaceId)?->users()
            ->wherePivotIn('role', array_map(fn (WorkspaceRole $r) => $r->value, $roles))
            ->orderBy('users.id')
            ->get() ?? new Collection;
    }

    protected function workspace(int $id): ?Workspace
    {
        return Workspace::find($id);
    }
}
