<?php

namespace App\Services\Privacy;

use App\Jobs\DeleteStoredFiles;
use App\Models\Workspace;
use App\Services\Billing\BillingGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deletes a workspace and everything in it, at once (docs/PLAN.md, "Deploy,
 * privacy and data deletion"):
 *
 * 1. The Stripe subscription is cancelled first; if Stripe fails nothing is
 *    deleted (no charging a workspace that no longer exists).
 * 2. The workspace row goes; foreign keys cascade to channels (and their
 *    encrypted tokens), posts, targets, media rows, metrics, approvals,
 *    comments, reports, agent runs and steps, brand data, AI credits,
 *    invitations, subscriptions; notifications via Workspace::deleting.
 *    Members' current_workspace_id is nulled by its FK.
 * 3. The files (media originals and variants, report PDFs, the logo, channel
 *    avatars) are deleted by a queued job after the commit.
 */
class WorkspaceEraser
{
    public function __construct(protected BillingGateway $billing, protected StoredFiles $files) {}

    public function erase(Workspace $workspace): void
    {
        $this->billing->cancelNow($workspace);

        $files = $this->files->forWorkspace($workspace);

        DB::transaction(function () use ($workspace): void {
            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->first()?->delete();
        });

        if ($files !== []) {
            DeleteStoredFiles::dispatch($files);
        }

        Log::info('Workspace erased', ['workspace_id' => $workspace->id, 'files' => count($files)]);
    }
}
