<?php

namespace App\Services\Privacy;

use App\Enums\WorkspaceRole;
use App\Jobs\TransferBillingOwner;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hands a workspace's billing ownership (workspaces.owner_id) to another
 * member, e.g. before the current owner deletes their account.
 *
 * The new owner must already be an owner or admin of the workspace; they get
 * the owner role. The previous owner keeps the owner role (they can leave or
 * be removed afterwards). Stripe follows in TransferBillingOwner: the
 * customer's email / name become the new owner's, the previous owner's saved
 * cards are detached, and the new owner is asked to add a card before the
 * next renewal (workspaces.payment_method_due_at, billing page banner). With
 * no card by then, the renewal fails and the normal failed payment → grace →
 * Free flow takes over.
 */
class OwnershipTransfer
{
    public function transfer(Workspace $workspace, User $to): Workspace
    {
        $previousOwnerId = $workspace->owner_id;

        $workspace = DB::transaction(function () use ($workspace, $to): Workspace {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);

            if ($locked->owner_id === $to->id) {
                throw ValidationException::withMessages(['user_id' => 'They already own this workspace.']);
            }

            if (! in_array($to->roleIn($locked), [WorkspaceRole::Owner, WorkspaceRole::Admin], true)) {
                throw ValidationException::withMessages(['user_id' => 'Ownership can only go to an owner or admin of this workspace.']);
            }

            $locked->users()->updateExistingPivot($to->id, ['role' => WorkspaceRole::Owner->value]);
            $locked->owner()->associate($to);
            $locked->save();

            return $locked;
        });

        TransferBillingOwner::dispatch($workspace->id, $previousOwnerId)->afterCommit();

        return $workspace;
    }
}
