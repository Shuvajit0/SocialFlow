<?php

namespace App\Policies;

use App\Enums\ApprovalAction;
use App\Enums\WorkspaceRole;
use App\Models\Approval;
use App\Models\Post;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ApprovalSettings;
use Illuminate\Auth\Access\Response;

/**
 * Every workspace role rule lives here. Controllers ask through Gate /
 * ChecksWorkspaceRole and never compare roles themselves.
 */
class WorkspacePolicy
{
    public function editContent(User $user, Workspace $workspace): bool
    {
        return $this->is($user, $workspace, [WorkspaceRole::Owner, WorkspaceRole::Admin, WorkspaceRole::Editor]);
    }

    /**
     * Agent mode (docs/PLAN.md): the people who write content. The plan and
     * the kill switch are checked separately (App\Services\Agent\AgentRuns).
     */
    public function useAgent(User $user, Workspace $workspace): bool
    {
        return $this->editContent($user, $workspace);
    }

    public function manageChannels(User $user, Workspace $workspace): bool
    {
        return $this->is($user, $workspace, [WorkspaceRole::Owner, WorkspaceRole::Admin]);
    }

    /**
     * Channels, media and the team page: everyone but clients.
     */
    public function viewWorkspaceTools(User $user, Workspace $workspace): bool
    {
        $role = $this->role($user, $workspace);

        return $role !== null && $role !== WorkspaceRole::Client;
    }

    /**
     * The analytics dashboard: every role, clients included (agency reports).
     */
    public function viewAnalytics(User $user, Workspace $workspace): bool
    {
        return $this->role($user, $workspace) !== null;
    }

    public function viewMembers(User $user, Workspace $workspace): bool
    {
        return $this->viewWorkspaceTools($user, $workspace);
    }

    public function manageSettings(User $user, Workspace $workspace): bool
    {
        return $this->is($user, $workspace, [WorkspaceRole::Owner, WorkspaceRole::Admin]);
    }

    /**
     * May review posts at all (the Needs approval page, the sidebar badge).
     */
    public function approvePosts(User $user, Workspace $workspace): bool
    {
        return $this->is($user, $workspace, [WorkspaceRole::Owner, WorkspaceRole::Admin, WorkspaceRole::Approver, WorkspaceRole::Client]);
    }

    /**
     * Approve or reject this post. The person who last submitted it may not,
     * unless the workspace allows self-approval.
     */
    public function decidePost(User $user, Workspace $workspace, Post $post): Response
    {
        if (! $this->approvePosts($user, $workspace)) {
            return Response::deny('You are not allowed to approve posts.');
        }

        if ($post->workspace_id !== $workspace->id) {
            return Response::denyAsNotFound();
        }

        if (! ApprovalSettings::fromWorkspace($workspace)->allowSelfApproval && $this->lastSubmitterId($post) === $user->id) {
            return Response::deny('You submitted this post; another approver must review it.');
        }

        return Response::allow();
    }

    /**
     * Billing (plan, Checkout, Customer Portal): only the billing owner
     * (workspaces.owner_id), not every member with the owner role.
     */
    public function manageBilling(User $user, Workspace $workspace): bool
    {
        return $workspace->isBillingOwner($user) && $this->role($user, $workspace) !== null;
    }

    /**
     * Deleting the workspace or handing it to someone else: the billing owner only.
     */
    public function deleteWorkspace(User $user, Workspace $workspace): bool
    {
        return $this->manageBilling($user, $workspace);
    }

    public function commentOnPosts(User $user, Workspace $workspace): bool
    {
        return $this->role($user, $workspace) !== null;
    }

    public function manageMembers(User $user, Workspace $workspace): bool
    {
        return $this->is($user, $workspace, [WorkspaceRole::Owner, WorkspaceRole::Admin]);
    }

    public function invite(User $user, Workspace $workspace, WorkspaceRole $role): Response
    {
        if (! $this->manageMembers($user, $workspace)) {
            return Response::deny('Only owners and admins can invite people.');
        }

        if ($role === WorkspaceRole::Owner && ! $this->isOwner($user, $workspace)) {
            return Response::deny('Only an owner can invite another owner.');
        }

        return Response::allow();
    }

    public function changeRole(User $user, Workspace $workspace, User $member, WorkspaceRole $role): Response
    {
        if (($denied = $this->memberGuard($user, $workspace, $member, 'change the role of')) !== null) {
            return $denied;
        }

        if ($role === WorkspaceRole::Owner && ! $this->isOwner($user, $workspace)) {
            return Response::deny('Only an owner can make someone an owner.');
        }

        return Response::allow();
    }

    public function removeMember(User $user, Workspace $workspace, User $member): Response
    {
        return $this->memberGuard($user, $workspace, $member, 'remove') ?? Response::allow();
    }

    /**
     * Rules shared by role change and removal.
     */
    protected function memberGuard(User $user, Workspace $workspace, User $member, string $action): ?Response
    {
        if (! $this->manageMembers($user, $workspace)) {
            return Response::deny('Only owners and admins can manage members.');
        }

        if ($member->id === $workspace->owner_id) {
            return Response::deny("You can't {$action} the workspace owner.");
        }

        if ($member->id === $user->id) {
            return Response::deny("You can't {$action} yourself.");
        }

        if ($this->isOwner($member, $workspace) && ! $this->isOwner($user, $workspace)) {
            return Response::deny("Only an owner can {$action} another owner.");
        }

        return null;
    }

    /**
     * Roles the user may give in an invitation.
     *
     * @return array<int, WorkspaceRole>
     */
    public function assignableRoles(User $user, Workspace $workspace): array
    {
        if (! $this->manageMembers($user, $workspace)) {
            return [];
        }

        return array_values(array_filter(
            WorkspaceRole::cases(),
            fn (WorkspaceRole $role) => $role !== WorkspaceRole::Owner || $this->isOwner($user, $workspace),
        ));
    }

    protected function lastSubmitterId(Post $post): ?int
    {
        $id = Approval::acrossWorkspaces()
            ->where('post_id', $post->id)
            ->where('action', ApprovalAction::Submitted)
            ->orderByDesc('id')
            ->value('user_id');

        return $id === null ? null : (int) $id;
    }

    protected function isOwner(User $user, Workspace $workspace): bool
    {
        return $this->role($user, $workspace) === WorkspaceRole::Owner;
    }

    /**
     * @param  array<int, WorkspaceRole>  $roles
     */
    protected function is(User $user, Workspace $workspace, array $roles): bool
    {
        return in_array($this->role($user, $workspace), $roles, true);
    }

    protected function role(User $user, Workspace $workspace): ?WorkspaceRole
    {
        return $user->roleIn($workspace);
    }
}
