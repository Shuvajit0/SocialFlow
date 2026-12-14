<?php

namespace App\Console\Commands;

use App\Enums\PostTargetStatus;
use App\Events\PostTargetNeedsAttention;
use App\Jobs\PublishToChannel;
use App\Models\PostTarget;
use App\Support\CurrentWorkspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('posts:release-stale-locks')]
#[Description('Recover post targets whose publish worker crashed or timed out')]
class ReleaseStaleLocks extends Command
{
    public function handle(CurrentWorkspace $current): int
    {
        $staleBefore = now()->subMinutes((int) config('social.publish.lock_timeout_minutes', 10));

        $stale = PostTarget::acrossWorkspaces()
            ->where('status', PostTargetStatus::Publishing)
            ->whereNotNull('locked_at')
            ->where('locked_at', '<', $staleBefore)
            ->get();

        $requeued = 0;
        $unknown = 0;

        foreach ($stale as $target) {
            // Guarded by the same owner and staleness, so concurrent runs (or a
            // worker that just woke up) cannot both act on the row.
            $guard = PostTarget::acrossWorkspaces()
                ->whereKey($target->id)
                ->where('status', PostTargetStatus::Publishing)
                ->where('locked_at', '<', $staleBefore)
                ->when(
                    $target->job_uuid === null,
                    fn (Builder $q) => $q->whereNull('job_uuid'),
                    fn (Builder $q) => $q->where('job_uuid', $target->job_uuid),
                );

            if ($target->publish_started_at === null) {
                // The API was never called: safe to queue again.
                $ok = $guard->whereNull('publish_started_at')->update([
                    'status' => PostTargetStatus::Queued,
                    'locked_at' => null,
                    'job_uuid' => null,
                    'updated_at' => now(),
                ]) === 1;

                if ($ok) {
                    $requeued++;
                    $channel = $current->runAs($target->workspace_id, fn () => $target->channel);

                    PublishToChannel::dispatch($target->id)->onQueue($channel->provider->publishQueue());
                }

                continue;
            }

            // The API call started but no result was saved: the platform may have the post.
            $error = 'The platform may or may not have accepted this post. Please check the channel.';

            $ok = $guard->update([
                'status' => PostTargetStatus::Unknown,
                'locked_at' => null,
                'error' => $error,
                'updated_at' => now(),
            ]) === 1;

            if ($ok) {
                $unknown++;
                $current->runAs($target->workspace_id, function () use ($target, $error): void {
                    $target->refresh();
                    PostTargetNeedsAttention::dispatch($target, $error);
                    $target->post->refreshPublishStatus();
                });
            }
        }

        $this->components->info("Re-queued {$requeued}, marked {$unknown} as unknown.");

        return self::SUCCESS;
    }
}
