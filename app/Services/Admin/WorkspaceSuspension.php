<?php

namespace App\Services\Admin;

use App\Enums\PostStatus;
use App\Models\AgentRun;
use App\Models\Post;
use App\Models\Workspace;
use App\Notifications\MissedWhileSuspendedNotification;
use App\Services\Agent\AgentKillSwitch;
use Illuminate\Validation\ValidationException;

/**
 * A super admin's workspace suspension (docs/PLAN.md, "Super-admin panel"):
 * nothing publishes and the agent is off, but every row stays.
 *
 * - The dispatcher leaves due posts scheduled; a PublishToChannel job that
 *   was already queued puts its target back without calling the platform.
 * - The agent kill switch reads suspended_at (no new runs, running ones stop).
 * - Scheduling, publish now, queueing, rescheduling and approving are refused.
 * - On unsuspend, posts overdue by more than config('admin.stale_after_hours')
 *   go back to draft (no surprise posts from days ago) and the billing owner
 *   is told; the rest publish as usual.
 */
class WorkspaceSuspension
{
    public const MESSAGE = 'This workspace is suspended, so nothing can be scheduled or published. Contact support.';

    public function __construct(protected AgentKillSwitch $killSwitch) {}

    /**
     * @throws ValidationException
     */
    public static function assertActive(Workspace|int $workspace, string $key = 'post'): void
    {
        $id = $workspace instanceof Workspace ? $workspace->id : $workspace;

        if (Workspace::suspendedById($id)) {
            throw ValidationException::withMessages([$key => self::MESSAGE]);
        }
    }

    public function suspend(Workspace $workspace, string $reason): void
    {
        $workspace->forceFill([
            'suspended_at' => now(),
            'suspended_reason' => mb_substr($reason, 0, 1000),
        ])->save();

        $this->killSwitch->cancelActiveRuns($workspace->id, AgentRun::STOP_SUSPENDED);
    }

    /**
     * Returns how many overdue posts went back to draft.
     */
    public function unsuspend(Workspace $workspace): int
    {
        $staleBefore = now()->subHours(max(0, (int) config('admin.stale_after_hours', 6)));

        $stale = Post::acrossWorkspaces()
            ->where('workspace_id', $workspace->id)
            ->where('status', PostStatus::Scheduled)
            ->where('scheduled_at', '<', $staleBefore)
            ->lockForUpdate()
            ->pluck('id');

        if ($stale->isNotEmpty()) {
            Post::acrossWorkspaces()->whereKey($stale)->update([
                'status' => PostStatus::Draft->value,
                'updated_at' => now(),
            ]);
        }

        $workspace->forceFill(['suspended_at' => null, 'suspended_reason' => null])->save();

        if ($stale->isNotEmpty()) {
            // Queued after the surrounding transaction commits.
            $workspace->owner?->notify(new MissedWhileSuspendedNotification($workspace->id, $workspace->name, $stale->count()));
        }

        return $stale->count();
    }
}
