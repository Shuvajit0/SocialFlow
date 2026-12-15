<?php

namespace App\Http\Controllers\Team;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Policies\WorkspacePolicy;
use App\Services\Plans\PlanLimits;
use App\Services\Workspaces\WorkspaceMembers;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Members (team) page: members, pending invitations, seats.
 */
class MemberController extends Controller
{
    public function index(Request $request, PlanLimits $limits, WorkspacePolicy $policy): Response
    {
        $workspace = $this->workspace();
        $user = $request->user();
        Gate::authorize('viewMembers', $workspace);

        $canManage = Gate::allows('manageMembers', $workspace);

        $members = $workspace->users()
            ->orderBy('workspace_user.id')
            ->get()
            ->map(fn (User $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'role' => $member->pivot->role->value,
                'joined_at' => $member->pivot->created_at?->toIso8601String(),
                'is_billing_owner' => $member->id === $workspace->owner_id,
                'is_you' => $member->id === $user->id,
                'can_change_role' => $canManage && Gate::allows('changeRole', [$workspace, $member, WorkspaceRole::Editor]),
                'can_remove' => $canManage && Gate::allows('removeMember', [$workspace, $member]),
            ]);

        $invitations = $canManage
            ? WorkspaceInvitation::query()
                ->pending()
                ->latest('id')
                ->get()
                ->map(fn (WorkspaceInvitation $invitation) => [
                    'id' => $invitation->id,
                    'email' => $invitation->email,
                    'role' => $invitation->role->value,
                    'expires_at' => $invitation->expires_at->toIso8601String(),
                ])
            : [];

        return Inertia::render('members/index', [
            'members' => $members,
            'invitations' => $invitations,
            'canManage' => $canManage,
            'assignableRoles' => array_map(fn (WorkspaceRole $r) => $r->value, $policy->assignableRoles($user, $workspace)),
            'seats' => [
                'used' => $limits->seatsUsed($workspace),
                'max' => $limits->maxMembers($workspace),
                'canInvite' => $limits->canInvite($workspace),
                'message' => $limits->maxMembers($workspace) === null ? null : $limits->seatLimitMessage($workspace),
            ],
            'clients' => [
                'used' => $limits->clientsUsed($workspace),
                'max' => $limits->maxClients($workspace),
                'canInvite' => $limits->canInvite($workspace, null, WorkspaceRole::Client),
                'message' => $limits->maxClients($workspace) === null ? null : $limits->clientLimitMessage($workspace),
            ],
            'inviteUrl' => $canManage ? $request->session()->get('inviteUrl') : null,
        ]);
    }

    public function update(Request $request, User $member, WorkspaceMembers $members): RedirectResponse
    {
        $workspace = $this->workspace();
        abort_unless($workspace->hasMember($member), 404);

        $data = $request->validate([
            'role' => ['required', Rule::enum(WorkspaceRole::class)],
        ]);
        $role = WorkspaceRole::from($data['role']);

        Gate::authorize('changeRole', [$workspace, $member, $role]);
        $members->changeRole($workspace, $member, $role);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$member->name} is now {$role->value}."]);

        return back();
    }

    public function destroy(User $member, WorkspaceMembers $members): RedirectResponse
    {
        $workspace = $this->workspace();
        abort_unless($workspace->hasMember($member), 404);

        Gate::authorize('removeMember', [$workspace, $member]);
        $members->remove($workspace, $member);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Removed {$member->name}."]);

        return back();
    }

    protected function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
}
