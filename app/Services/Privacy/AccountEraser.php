<?php

namespace App\Services\Privacy;

use App\Jobs\DeleteStoredFiles;
use App\Models\DataExport;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\AccountDeletedNotification;
use App\Services\Workspaces\WorkspaceMembers;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a user's account at once (docs/PLAN.md, "Deploy, privacy and data
 * deletion"). A billing owner must first transfer or delete each workspace
 * they own: deleting the user would otherwise cascade (workspaces.owner_id)
 * and silently delete their team's workspaces.
 *
 * Their memberships are removed like a normal "remove member" (off scheduled
 * report recipient lists, their notifications from those workspaces gone).
 * Content they wrote in other people's workspaces stays (it belongs to that
 * workspace) with the author / reviewer set to null by the foreign keys.
 * Pending invitations to their email, their exports, passkeys, sessions and
 * notifications are deleted. A confirmation goes to the old email address.
 */
class AccountEraser
{
    public function __construct(protected WorkspaceMembers $members) {}

    /**
     * Workspaces the user is the billing owner of (they block deletion).
     *
     * @return Collection<int, Workspace>
     */
    public function blockingWorkspaces(User $user)
    {
        return Workspace::query()->where('owner_id', $user->id)->orderBy('name')->get(['id', 'name', 'owner_id']);
    }

    /**
     * @throws ValidationException when the user still owns a workspace
     */
    public function ensureErasable(User $user): void
    {
        $blocking = $this->blockingWorkspaces($user);

        if ($blocking->isNotEmpty()) {
            throw ValidationException::withMessages([
                'account' => 'Transfer or delete the workspaces you own first: '.$blocking->pluck('name')->implode(', ').'.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    public function erase(User $user): void
    {
        $this->ensureErasable($user);

        $email = $user->email;
        $name = $user->name;

        $files = DataExport::query()->where('user_id', $user->id)->whereNotNull('path')->get(['disk', 'path'])
            ->map(fn (DataExport $e) => ['disk' => (string) $e->disk, 'path' => (string) $e->path])
            ->all();

        DB::transaction(function () use ($user): void {
            foreach ($user->workspaces()->get() as $workspace) {
                $this->members->remove($workspace, $user);
            }

            WorkspaceInvitation::acrossWorkspaces()->whereRaw('lower(email) = ?', [mb_strtolower($user->email)])->whereNull('accepted_at')->delete();

            DB::table('notifications')
                ->where('notifiable_type', $user->getMorphClass())
                ->where('notifiable_id', $user->id)
                ->delete();

            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            // Cascades: passkeys, data_exports, report_deliveries, memberships.
            $user->delete();
        });

        if ($files !== []) {
            DeleteStoredFiles::dispatch($files);
        }

        Notification::route('mail', [$email => $name])->notify(new AccountDeletedNotification($name));

        Log::info('Account erased', ['user_id' => $user->id]);
    }
}
