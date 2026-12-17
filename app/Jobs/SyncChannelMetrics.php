<?php

namespace App\Jobs;

use App\Jobs\Concerns\HandlesMetricsErrors;
use App\Models\Channel;
use App\Models\ChannelMetric;
use App\Services\Social\ChannelTokens;
use App\Services\Social\SocialProviderManager;
use App\Support\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Reads a channel's followers and impressions into today's (UTC)
 * channel_metrics row, on the provider's metrics queue. Queued daily by
 * `metrics:sync-channels`; running twice on one day updates the same row.
 */
class SyncChannelMetrics implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, HandlesMetricsErrors, InteractsWithQueue, Queueable;

    public int $uniqueFor = 3600;

    public function __construct(public int $channelId) {}

    public function uniqueId(): string
    {
        return (string) $this->channelId;
    }

    public function handle(SocialProviderManager $providers, CurrentWorkspace $current, ChannelTokens $tokens): void
    {
        $channel = Channel::acrossWorkspaces()->find($this->channelId);

        // Locked by the plan (queued before a downgrade): no read.
        if ($channel === null || ! $channel->isActive() || $channel->isLockedByPlan()) {
            return;
        }

        $current->runAs($channel->workspace_id, function () use ($channel, $providers, $tokens): void {
            try {
                $provider = $providers->for($channel->provider);
                $tokens->ensureFresh($channel, $provider);
                $metrics = $provider->fetchChannelMetrics($channel);
            } catch (Throwable $e) {
                $this->handleMetricsError($e, $channel);

                return;
            }

            $key = ['channel_id' => $channel->id, 'date' => $metrics->capturedAt->utc()->toDateString()];
            $values = ['followers' => $metrics->followers, 'impressions' => $metrics->impressions];

            try {
                ChannelMetric::query()->updateOrCreate($key, $values);
            } catch (UniqueConstraintViolationException) {
                ChannelMetric::query()->where($key)->firstOrFail()->update($values);
            }
        });
    }
}
