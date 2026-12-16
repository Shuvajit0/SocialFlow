<?php

namespace App\Services\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\Notifications\NotificationCleanup;
use App\Services\Plans\PlanLimits;
use App\Support\ReportSchedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Membership changes. Authorization happens before (WorkspacePolicy); this
 * class keeps the invariants under a lock on the workspace row, so two
 * concurrent requests can't break them:
 *
 * - the billing owner (workspaces.owner_id) is never demoted or removed,
 * - a workspace always keeps at least one owner,
 * - members never exceed the plan's seats, clients never exceed max_clients.
 */
class WorkspaceMembers
{
    public function __construct(protected PlanLimits $limits) {}

    public function changeRole(Workspace $workspace, User $member, WorkspaceRole $role): void
    {
        DB::transaction(function () use ($workspace, $member, $role): void {
            $workspace = $this->lock($workspace);
            $this->guardBillingOwner($workspace, $member, 'role');

            $current = $member->roleIn($workspace);

            if ($current === null) {
                throw ValidationException::withMessages(['role' => 'This user is not a member of the workspace.']);
            }

            if ($current === WorkspaceRole::Owner && $role !== WorkspaceRole::Owner) {
                $this->guardLastOwner($workspace, 'role');
            }

            // Clients and the other roles are counted separately (max_clients vs seats).
            $toClient = $role === WorkspaceRole::Client;

            if ($toClient !== ($current === WorkspaceRole::Client) && ! $this->limits->canAddMember($workspace, $role)) {
                throw ValidationException::withMessages(['role' => $this->limits->limitMessage($workspace, $role)]);
            }

            $workspace->users()->updateExistingPivot($member->id, ['role' => $role->value]);
        });
    }

    public function remove(Workspace $workspace, User $member): void
    {
        DB::transaction(function () use ($workspace, $member): void {
            $workspace = $this->lock($workspace);
            $this->guardBillingOwner($workspace, $member, 'member');

            if ($member->roleIn($workspace) === WorkspaceRole::Owner) {
                $this->guardLastOwner($workspace, 'member');
            }

            $workspace->users()->detach($member->id);

            // Off the scheduled report list (sending re-checks membership too).
            $schedule = ReportSchedule::fromWorkspace($workspace);

            if (in_array($member->id, $schedule->recipientIds, true)) {
                $schedule->withoutRecipient($member->id)->saveTo($workspace);
            }

            // Their bell must not keep links into a workspace they left.
            NotificationCleanup::forMember($workspace->id, $member);

            if ($member->current_workspace_id === $workspace->id) {
                $member->forceFill(['current_workspace_id' => null])->save();
            }
        });
    }

    /**
     * Add the user to the invitation's workspace and make it their current one.
     * Accepting again as an existing member is a no-op (idempotent).
     *
     * @throws ValidationException
     */
    public function accept(WorkspaceInvitation $invitation, User $user): Workspace
    {
        return DB::transaction(function () use ($invitation, $user): Workspace {
            $workspace = $this->lock($invitation->workspace()->firstOrFail());
            $invitation = WorkspaceInvitation::acrossWorkspaces()->lockForUpdate()->findOrFail($invitation->id);

            if ($invitation->isAccepted() && $invitation->accepted_by !== $user->id) {
                $this->fail('This invitation has already been used.');
            }

            if ($workspace->hasMember($user)) {
                if (! $invitation->isAccepted()) {
                    $this->markAccepted($invitation, $user);
                }

                $user->switchWorkspace($workspace);

                return $workspace;
            }

            if ($invitation->isAccepted()) {
                $this->fail('This invitation has already been used.');
            }

            if ($invitation->isExpired()) {
                $this->fail('This invitation has expired. Ask for a new one.');
            }

            if (! $invitation->isFor($user)) {
                $this->fail("This invitation was sent to {$invitation->email}.");
            }

            if (! $this->limits->canAddMember($workspace, $invitation->role)) {
                $what = $invitation->role === WorkspaceRole::Client ? 'client slots' : 'seats';
                $this->fail("{$workspace->name} has no free {$what} on its plan. Ask an owner to upgrade, then try again.");
            }

            $workspace->addMember($user, $invitation->role);
            $this->markAccepted($invitation, $user);
            $user->switchWorkspace($workspace);

            return $workspace;
        });
    }

    protected function markAccepted(WorkspaceInvitation $invitation, User $user): void
    {
        $invitation->forceFill(['accepted_at' => now(), 'accepted_by' => $user->id])->save();
    }

    protected function lock(Workspace $workspace): Workspace
    {
        return Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
    }

    protected function guardBillingOwner(Workspace $workspace, User $member, string $key): void
    {
        if ($member->id === $workspace->owner_id) {
            throw ValidationException::withMessages([$key => "The workspace owner can't be demoted or removed."]);
        }
    }

    protected function guardLastOwner(Workspace $workspace, string $key): void
    {
        $owners = $workspace->users()->wherePivot('role', WorkspaceRole::Owner->value)->count();

        if ($owners <= 1) {
            throw ValidationException::withMessages([$key => 'A workspace needs at least one owner.']);
        }
    }

    protected function fail(string $message): never
    {
        throw ValidationException::withMessages(['invitation' => $message]);
    }
}
