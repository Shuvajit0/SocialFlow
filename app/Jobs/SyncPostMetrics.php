<?php

namespace App\Jobs;

use App\Enums\MetricCheckpoint;
use App\Enums\PostTargetStatus;
use App\Jobs\Concerns\HandlesMetricsErrors;
use App\Models\PostMetric;
use App\Models\PostTarget;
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
 * Takes one metrics snapshot of a published target (the 1h / 24h / 7d
 * checkpoint), on the provider's metrics queue. Queued by
 * `metrics:dispatch-due`.
 *
 * The snapshot is stored under bucket_at = published_at + checkpoint offset,
 * unique per target: a retry or a second dispatch updates the same row.
 */
class SyncPostMetrics implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, HandlesMetricsErrors, InteractsWithQueue, Queueable;

    /** The unique lock expires even if a worker dies mid-job. */
    public int $uniqueFor = 3600;

    public function __construct(public int $targetId, public MetricCheckpoint $checkpoint) {}

    public function uniqueId(): string
    {
        return $this->targetId.':'.$this->checkpoint->value;
    }

    public function handle(SocialProviderManager $providers, CurrentWorkspace $current, ChannelTokens $tokens): void
    {
        $target = PostTarget::acrossWorkspaces()->find($this->targetId);

        if ($target === null) {
            return;
        }

        $current->runAs($target->workspace_id, function () use ($target, $providers, $tokens): void {
            $channel = $target->channel;

            if ($target->status !== PostTargetStatus::Published || $target->published_at === null
                || $target->external_post_id === null || $channel === null || ! $channel->isActive()
                || $channel->isLockedByPlan()) {
                return; // Locked by the plan (queued before a downgrade): no read.
            }

            try {
                $provider = $providers->for($channel->provider);
                $tokens->ensureFresh($channel, $provider);
                $metrics = $provider->fetchAnalytics($target);
            } catch (Throwable $e) {
                $this->handleMetricsError($e, $channel);

                return;
            }

            $bucketAt = $this->checkpoint->dueAt($target->published_at);
            $values = [
                'channel_id' => $target->channel_id,
                'checkpoint' => $this->checkpoint,
                'likes' => $metrics->likes,
                'comments' => $metrics->comments,
                'shares' => $metrics->shares,
                'impressions' => $metrics->impressions,
                'reach' => $metrics->reach,
                'clicks' => $metrics->clicks,
                'captured_at' => $metrics->capturedAt,
            ];

            $key = ['post_target_id' => $target->id, 'bucket_at' => $bucketAt];

            try {
                PostMetric::query()->updateOrCreate($key, $values);
            } catch (UniqueConstraintViolationException) {
                // Lost a race with another worker for the same bucket: update theirs.
                PostMetric::query()->where($key)->firstOrFail()->update($values);
            }
        });
    }
}
