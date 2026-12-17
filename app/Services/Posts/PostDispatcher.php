<?php

namespace App\Services\Posts;

use App\Enums\PostSource;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Jobs\PublishToChannel;
use App\Models\Post;
use App\Models\Workspace;
use App\Services\Agent\AgentKillSwitch;
use App\Services\Plans\ChannelLockDigest;
use App\Services\Plans\PlanLimits;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;

/**
 * Moves one due post from `scheduled` to `publishing` and queues a
 * PublishToChannel job per pending target. Used by the per-minute
 * `posts:dispatch-due` command and by the composer's "Publish now".
 */
class PostDispatcher
{
    public function __construct(
        protected CurrentWorkspace $current,
        protected AgentKillSwitch $agentKillSwitch,
        protected PlanLimits $plans,
        protected ChannelLockDigest $lockDigest,
    ) {}

    /**
     * @return int number of jobs queued (0 if the post was not due / already taken)
     */
    public function dispatch(Post|int $post): int
    {
        $id = $post instanceof Post ? $post->getKey() : $post;

        return DB::transaction(function () use ($id): int {
            /** @var Post|null $post */
            $post = Post::acrossWorkspaces()->lockForUpdate()->find($id);

            // Re-check under the lock: another run may have taken it.
            if ($post === null || $post->status !== PostStatus::Scheduled || $post->scheduled_at === null || $post->scheduled_at->isFuture()) {
                return 0;
            }

            // Suspended by a super admin: the post stays scheduled (on
            // unsuspend, long-overdue ones go back to draft instead).
            if (Workspace::suspendedById((int) $post->workspace_id)) {
                return 0;
            }

            // Backstop for the agent kill switch: pausing sends agent posts back
            // to approval, but never let one out while the agent is off.
            if ($post->source === PostSource::Agent && $this->agentKillSwitch->isDisabled($post->workspace_id)) {
                return 0;
            }

            return $this->current->runAs($post->workspace_id, function () use ($post): int {
                $targets = $post->targets()
                    ->with('channel')
                    ->where('status', PostTargetStatus::Pending)
                    ->get();

                $post->status = $targets->isEmpty() ? PostStatus::Failed : PostStatus::Publishing;
                $post->save();

                // Channels beyond the plan's limit: fail without a job (the
                // data stays; the owner gets the daily lock digest).
                $workspace = Workspace::find($post->workspace_id);
                $locked = $workspace === null ? [] : $this->plans->lockedChannelIds($workspace);
                $queued = 0;
                $lockedTargets = 0;

                foreach ($targets as $target) {
                    if (in_array((int) $target->channel_id, $locked, true)) {
                        $target->status = PostTargetStatus::Failed;
                        $target->error = PlanLimits::CHANNEL_LOCKED_ERROR;
                        $target->save();
                        $lockedTargets++;

                        continue;
                    }

                    $queued++;
                    $target->status = PostTargetStatus::Queued;
                    $target->save();

                    PublishToChannel::dispatch($target->id)
                        ->onQueue($target->channel->provider->publishQueue())
                        ->afterCommit();
                }

                if ($lockedTargets > 0) {
                    $post->refreshPublishStatus();
                    $this->lockDigest->record($post->workspace_id);
                }

                return $queued;
            });
        });
    }
}
