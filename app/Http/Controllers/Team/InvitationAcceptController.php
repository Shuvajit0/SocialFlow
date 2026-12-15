<?php

namespace App\Http\Controllers\Team;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Services\Workspaces\WorkspaceMembers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public side of an invitation: the signed link from the email, and
 * accepting it. The token must belong to the invitation in the URL, so a
 * token from another invitation (or workspace) is rejected.
 */
class InvitationAcceptController extends Controller
{
    public const SESSION_KEY = 'pending_invitation';

    public function show(Request $request, int $invitation, WorkspaceMembers $members): Response|RedirectResponse
    {
        $token = (string) $request->query('token');
        $invite = WorkspaceInvitation::findWithToken($invitation, $token) ?? abort(403, 'This invitation link is not valid.');
        $workspace = $invite->workspace()->firstOrFail();

        /** @var User|null $user */
        $user = $request->user();

        // Already in (e.g. opened the link again after accepting): just go there.
        if ($user !== null && $workspace->hasMember($user) && $invite->isFor($user)
            && (! $invite->isAccepted() || $invite->accepted_by === $user->id)) {
            $members->accept($invite, $user);

            return to_route('dashboard');
        }

        $state = match (true) {
            $invite->isAccepted() => 'used',
            $invite->isExpired() => 'expired',
            $user !== null && ! $invite->isFor($user) => 'wrong_user',
            default => 'valid',
        };

        if ($user === null && $state === 'valid') {
            // Accepted automatically after registering with the invited email;
            // after logging in, the user comes back here.
            $request->session()->put(self::SESSION_KEY, ['id' => $invite->id, 'token' => $token]);
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return Inertia::render('invitations/show', [
            'invitation' => [
                'id' => $invite->id,
                'email' => $invite->email,
                'role' => $invite->role->value,
                'workspace' => $workspace->name,
                'inviter' => $invite->inviter?->name,
            ],
            'token' => $token,
            'state' => $state,
            'loggedIn' => $user !== null,
            'userEmail' => $user?->email,
        ]);
    }

    public function accept(Request $request, int $invitation, WorkspaceMembers $members): RedirectResponse
    {
        $invite = WorkspaceInvitation::findWithToken($invitation, (string) $request->input('token'))
            ?? abort(403, 'This invitation link is not valid.');

        /** @var User $user */
        $user = $request->user();

        abort_unless($invite->isFor($user), 403, "This invitation was sent to {$invite->email}.");

        $workspace = $members->accept($invite, $user);

        // The link reached this inbox, so the email address is proven.
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $request->session()->forget(self::SESSION_KEY);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Welcome to {$workspace->name}!"]);

        return to_route('dashboard');
    }
}
