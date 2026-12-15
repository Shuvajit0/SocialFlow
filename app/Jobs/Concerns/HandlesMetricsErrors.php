<?php

namespace App\Jobs\Concerns;

use App\Enums\ChannelStatus;
use App\Events\ChannelNeedsReconnect;
use App\Models\Channel;
use App\Services\Social\Exceptions\RateLimitedException;
use App\Services\Social\Exceptions\TokenExpiredException;
use DateTimeInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Error handling shared by the metrics sync jobs, mirroring PublishToChannel:
 * rate limit → release after the platform's delay; token expired → channel
 * needs a reconnect; anything else → exponential backoff, then give up (a
 * missed snapshot is never a user-facing failure).
 *
 * The using job must `use InteractsWithQueue`.
 */
trait HandlesMetricsErrors
{
    /** Retries are bounded by retryUntil() and social.metrics.max_retries. */
    public int $tries = 0;

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    protected function handleMetricsError(Throwable $e, Channel $channel): void
    {
        if ($e instanceof RateLimitedException) {
            $this->release($e->retryAfter);

            return;
        }

        if ($e instanceof TokenExpiredException) {
            // Only the first job to notice notifies; the rest see an inactive channel.
            $flagged = Channel::acrossWorkspaces()
                ->whereKey($channel->id)
                ->where('status', ChannelStatus::Active)
                ->update(['status' => ChannelStatus::NeedsReconnect, 'updated_at' => now()]) === 1;

            if ($flagged) {
                ChannelNeedsReconnect::dispatch($channel->refresh(), $e->getMessage());
            }

            return;
        }

        $attempt = $this->attempts();
        $maxRetries = (int) config('social.metrics.max_retries', 3);

        if ($attempt > $maxRetries) {
            Log::warning('Metrics sync gave up.', [
                'job' => static::class,
                'channel_id' => $channel->id,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        $backoff = (array) config('social.metrics.backoff', [60, 300, 1800]);
        $this->release((int) ($backoff[$attempt - 1] ?? end($backoff)));
    }
}
