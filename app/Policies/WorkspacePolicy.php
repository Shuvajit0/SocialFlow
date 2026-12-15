<?php

namespace App\Policies;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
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

    public function manageChannels(User $user, Workspace $workspace): bool
    {
        return $this->is($user, $workspace, [WorkspaceRole::Owner, WorkspaceRole::Admin]);
    }

    public function viewMembers(User $user, Workspace $workspace): bool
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
