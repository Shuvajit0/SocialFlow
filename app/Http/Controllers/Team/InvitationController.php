<?php

namespace App\Http\Controllers\Team;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use App\Services\Plans\PlanLimits;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Sending and revoking invitations (owners and admins).
 */
class InvitationController extends Controller
{
    public function store(Request $request, PlanLimits $limits): RedirectResponse
    {
        $workspace = $this->workspace();
        $user = $request->user();

        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(WorkspaceRole::class)],
        ]);
        $role = WorkspaceRole::from($data['role']);
        $email = WorkspaceInvitation::normalizeEmail($data['email']);

        Gate::authorize('invite', [$workspace, $role]);

        if ($workspace->users()->whereRaw('lower(users.email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => 'This person is already a member.']);
        }

        $limits->assertCanInvite($workspace, $email, $role);
        $this->ensureNotRateLimited($workspace->id, $user->id);

        [$invitation, $token] = WorkspaceInvitation::issue($workspace, $email, $role, $user);
        $url = $invitation->acceptUrl($token);

        Notification::route('mail', $email)->notify(
            new WorkspaceInvitationNotification($workspace->name, $user->name, $role->value, $url),
        );

        RateLimiter::hit($this->workspaceKey($workspace->id), 3600);
        RateLimiter::hit($this->userKey($user->id), 86400);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Invitation sent to {$email}."]);

        // Shown once on the Members page so the link can also be shared by hand.
        return back()->with('inviteUrl', $url);
    }

    public function destroy(WorkspaceInvitation $invitation): RedirectResponse
    {
        Gate::authorize('manageMembers', $this->workspace());

        $invitation->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Invitation to {$invitation->email} revoked."]);

        return back();
    }

    /**
     * Anti-spam limits on invitation emails (config/team.php), separate from seats.
     *
     * @throws ValidationException
     */
    protected function ensureNotRateLimited(int $workspaceId, int $userId): void
    {
        $checks = [
            [$this->workspaceKey($workspaceId), (int) config('team.invites.per_workspace_per_hour')],
            [$this->userKey($userId), (int) config('team.invites.per_user_per_day')],
        ];

        foreach ($checks as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

                throw ValidationException::withMessages([
                    'email' => "Too many invitations. Try again in {$minutes} ".($minutes === 1 ? 'minute' : 'minutes').'.',
                ])->status(429);
            }
        }
    }

    protected function workspaceKey(int $workspaceId): string
    {
        return "invites:ws:{$workspaceId}";
    }

    protected function userKey(int $userId): string
    {
        return "invites:user:{$userId}";
    }

    protected function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
}
