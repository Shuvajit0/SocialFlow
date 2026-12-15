<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\Team\InvitationAcceptController;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\Workspaces\WorkspaceMembers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        $user = DB::transaction(function () use ($input): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            // Every new user starts with a personal workspace they own.
            Workspace::createFor($user, $user->name."'s Workspace");

            return $user;
        });

        $this->acceptPendingInvitation($user);

        return $user;
    }

    /**
     * A guest who opened an invitation link and then registers with the
     * invited email joins that workspace right away (and the email counts as
     * verified, since the link reached that inbox).
     */
    protected function acceptPendingInvitation(User $user): void
    {
        $pending = session()->pull(InvitationAcceptController::SESSION_KEY);

        if (! is_array($pending)) {
            return;
        }

        $invitation = WorkspaceInvitation::findWithToken($pending['id'] ?? 0, $pending['token'] ?? null);

        if ($invitation === null || ! $invitation->isFor($user)) {
            return;
        }

        try {
            app(WorkspaceMembers::class)->accept($invitation, $user);
            $user->markEmailAsVerified();
        } catch (ValidationException) {
            // Expired, used or no free seat: the user keeps their own workspace.
        }
    }
}
