<?php

namespace App\Console\Commands;

use App\Enums\ChannelStatus;
use App\Jobs\SyncChannelMetrics;
use App\Models\Channel;
use App\Models\ChannelMetric;
use App\Models\Workspace;
use App\Services\Plans\PlanLimits;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Queues a SyncChannelMetrics job for every active channel whose last
 * channel_metrics row is at least its plan's interval old (daily for most
 * platforms; X less often on smaller plans, see config/plans.php).
 */
#[Signature('metrics:sync-channels')]
#[Description('Queue the daily follower / impressions sync of every channel that is due')]
class SyncChannelMetricsCommand extends Command
{
    public function handle(PlanLimits $limits): int
    {
        $today = now()->utc()->startOfDay();
        $workspaces = [];
        $locked = [];
        $dispatched = 0;

        Channel::acrossWorkspaces()
            ->where('status', ChannelStatus::Active)
            ->chunkById(500, function ($channels) use ($limits, $today, &$workspaces, &$locked, &$dispatched): void {
                $lastDates = ChannelMetric::acrossWorkspaces()
                    ->whereIn('channel_id', $channels->modelKeys())
                    ->groupBy('channel_id')
                    ->selectRaw('channel_id, max(date) as last_date')
                    ->pluck('last_date', 'channel_id');

                foreach ($channels as $channel) {
                    /** @var Channel $channel */
                    $workspace = $workspaces[$channel->workspace_id] ??= Workspace::find($channel->workspace_id);
                    $every = $workspace === null ? null : $limits->channelSyncEveryDays($workspace, $channel->provider);

                    if ($every === null) {
                        continue;
                    }

                    // Locked by the plan: no new reads; stored metrics stay.
                    $locked[$workspace->id] ??= $limits->lockedChannelIds($workspace);

                    if (in_array((int) $channel->id, $locked[$workspace->id], true)) {
                        continue;
                    }

                    $last = $lastDates[$channel->id] ?? null;

                    if ($last !== null && $today->copy()->subDays($every)->toDateString() < substr((string) $last, 0, 10)) {
                        continue; // Synced within the interval.
                    }

                    SyncChannelMetrics::dispatch($channel->id)->onQueue($channel->provider->metricsQueue());
                    $dispatched++;
                }
            });

        $this->components->info("Dispatched {$dispatched} channel metrics job(s).");

        return self::SUCCESS;
    }
}
