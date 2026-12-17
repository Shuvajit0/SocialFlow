<?php

namespace App\Console\Commands;

use App\Enums\ChannelStatus;
use App\Enums\MetricCheckpoint;
use App\Enums\PostTargetStatus;
use App\Jobs\SyncPostMetrics;
use App\Models\PostTarget;
use App\Models\Workspace;
use App\Services\Plans\PlanLimits;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Queues a SyncPostMetrics job for every published target whose 1h / 24h /
 * 7d checkpoint (counted from published_at) has passed without a snapshot,
 * as far as the workspace's plan reads that platform (config/plans.php).
 *
 * Polling instead of week-long delayed jobs: nothing is lost when the queue
 * is flushed or a deploy restarts workers. Checkpoints overdue by more than
 * social.metrics.grace_hours are skipped.
 */
#[Signature('metrics:dispatch-due')]
#[Description('Queue metrics snapshots of published posts that are due (1h, 24h, 7d)')]
class DispatchDueMetrics extends Command
{
    public function handle(PlanLimits $limits): int
    {
        $grace = (int) config('social.metrics.grace_hours', 48);
        $workspaces = [];
        $locked = [];
        $dispatched = 0;

        foreach (MetricCheckpoint::cases() as $checkpoint) {
            $dueBefore = now()->subHours($checkpoint->hours());

            PostTarget::acrossWorkspaces()
                ->with(['channel' => fn ($q) => $q->acrossWorkspaces()->select(['id', 'provider', 'status'])])
                ->where('status', PostTargetStatus::Published)
                ->whereNotNull('external_post_id')
                ->where('published_at', '<=', $dueBefore)
                ->where('published_at', '>=', $dueBefore->copy()->subHours($grace))
                ->whereHas('channel', fn (Builder $q) => $q->acrossWorkspaces()->where('status', ChannelStatus::Active))
                ->whereNotExists(fn (QueryBuilder $q) => $q->selectRaw('1')
                    ->from('post_metrics')
                    ->whereColumn('post_metrics.post_target_id', 'post_targets.id')
                    ->where('post_metrics.checkpoint', $checkpoint->value))
                ->chunkById(500, function ($targets) use ($checkpoint, $limits, &$workspaces, &$locked, &$dispatched): void {
                    foreach ($targets as $target) {
                        /** @var PostTarget $target */
                        $workspace = $workspaces[$target->workspace_id] ??= Workspace::find($target->workspace_id);

                        if ($workspace === null || ! in_array($checkpoint, $limits->metricCheckpoints($workspace, $target->channel->provider), true)) {
                            continue;
                        }

                        // Locked by the plan: no new reads; stored metrics stay.
                        $locked[$workspace->id] ??= $limits->lockedChannelIds($workspace);

                        if (in_array((int) $target->channel_id, $locked[$workspace->id], true)) {
                            continue;
                        }

                        SyncPostMetrics::dispatch($target->id, $checkpoint)
                            ->onQueue($target->channel->provider->metricsQueue());
                        $dispatched++;
                    }
                });
        }

        $this->components->info("Dispatched {$dispatched} metrics job(s).");

        return self::SUCCESS;
    }
}
