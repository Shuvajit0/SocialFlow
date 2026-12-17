<?php

namespace App\Jobs;

use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Events\ChannelNeedsReconnect;
use App\Events\PostTargetNeedsAttention;
use App\Models\Channel;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\Workspace;
use App\Services\Media\Exceptions\MediaNotReadyException;
use App\Services\Media\Exceptions\MediaProcessingException;
use App\Services\Plans\ChannelLockDigest;
use App\Services\Plans\PlanLimits;
use App\Services\Social\ChannelTokens;
use App\Services\Social\Exceptions\PublishFailedException;
use App\Services\Social\Exceptions\RateLimitedException;
use App\Services\Social\Exceptions\TokenExpiredException;
use App\Services\Social\SocialProviderManager;
use App\Support\CurrentWorkspace;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Publishes one post target on its channel. Runs on the provider's queue
 * (publish-facebook, publish-instagram, ...). See docs/PLAN.md,
 * "Scheduling and publishing engine" and "Crash recovery".
 *
 * Duplicate protection:
 * - The row is claimed with an atomic conditional update (locked_at + job_uuid).
 * - publish_started_at is set (again conditionally, only by the owner) right
 *   before the API call. A row with publish_started_at is never claimed again:
 *   if the outcome is lost it becomes `unknown` instead of being retried.
 * - Every later write is guarded by `job_uuid = $this->uuid`.
 */
class PublishToChannel implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Kept well below social.publish.lock_timeout_minutes. */
    public int $timeout;

    /** Retries are bounded by retryUntil() and the attempts column. */
    public int $tries = 0;

    public bool $failOnTimeout = true;

    /** Stable across release() (it is part of the payload); sent as idempotency key. */
    public string $uuid;

    public function __construct(public int $targetId)
    {
        $this->uuid = (string) Str::uuid();
        $this->timeout = (int) config('social.publish.job_timeout', 120);
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(SocialProviderManager $providers, CurrentWorkspace $current): void
    {
        $target = PostTarget::acrossWorkspaces()->find($this->targetId);

        if ($target === null) {
            return;
        }

        $current->runAs($target->workspace_id, fn () => $this->process($target, $providers));
    }

    protected function process(PostTarget $target, SocialProviderManager $providers): void
    {
        // Idempotency: already on the platform, never publish again.
        if ($target->external_post_id !== null) {
            if ($target->status !== PostTargetStatus::Published) {
                $target->forceFill(['status' => PostTargetStatus::Published, 'locked_at' => null])->save();
            }
            $target->post->refreshPublishStatus();

            return;
        }

        // Queued before a super admin suspended the workspace: put the target
        // back (no API call) so it publishes after unsuspend, or goes back to
        // draft if it is long overdue by then (WorkspaceSuspension).
        if (Workspace::suspendedById((int) $target->workspace_id)) {
            $this->holdForSuspension($target);

            return;
        }

        if (! $this->claim($target)) {
            return; // Another worker owns it, or it is already done.
        }

        $target->refresh();

        $channel = null;

        // Everything before publish_started_at: no API call has been made yet,
        // so any failure is safe to retry.
        try {
            $channel = $target->channel;

            if ($channel === null || ! $channel->isActive()) {
                $this->markFailed($target, 'Channel needs to be reconnected.');

                return;
            }

            // Queued before a downgrade: the channel is now beyond the plan's
            // limit. Never reaches the platform.
            if ($channel->isLockedByPlan()) {
                $this->markFailed($target, PlanLimits::CHANNEL_LOCKED_ERROR);
                app(ChannelLockDigest::class)->record($target->workspace_id);

                return;
            }

            $provider = $providers->for($channel->provider);
            app(ChannelTokens::class)->ensureFresh($channel, $provider);
            $this->ensureMediaReady($target);
        } catch (MediaNotReadyException $e) {
            // Variants still processing: wait without counting an attempt.
            $this->retryLater($target, (int) config('media.not_ready_release_delay', 60), $e);

            return;
        } catch (MediaProcessingException $e) {
            $this->markFailed($target, $e->getMessage());

            return;
        } catch (RateLimitedException $e) {
            $this->retryLater($target, $e->retryAfter, $e);

            return;
        } catch (TokenExpiredException $e) {
            $this->needsReconnect($target, $channel, $e);

            return;
        } catch (Throwable $e) {
            $this->retryWithBackoff($target, $e);

            return;
        }

        // Ownership guard: only the owner may start the API call, and only once.
        $started = $target->updateIfOwnedBy(
            $this->uuid,
            ['publish_started_at' => now()],
            fn (Builder $q) => $q->whereNull('publish_started_at'),
        );

        if (! $started) {
            return;
        }

        try {
            $result = $provider->publish($target);
        } catch (RateLimitedException $e) {
            $this->retryLater($target, $e->retryAfter, $e);

            return;
        } catch (TokenExpiredException $e) {
            $this->needsReconnect($target, $channel, $e);

            return;
        } catch (PublishFailedException $e) {
            $this->retryWithBackoff($target, $e);

            return;
        } catch (Throwable $e) {
            // The request may have reached the platform: never retry blindly.
            $this->markUnknown($target, 'Publishing may or may not have succeeded: '.$e->getMessage());

            return;
        }

        $saved = $target->updateIfOwnedBy($this->uuid, [
            'status' => PostTargetStatus::Published,
            'external_post_id' => $result->externalPostId,
            'url' => $result->url,
            'published_at' => now(),
            'attempts' => $target->attempts + 1,
            'locked_at' => null,
            'error' => null,
        ]);

        if (! $saved) {
            Log::critical('Published but could not record the result: job lost ownership.', [
                'post_target_id' => $target->id,
                'external_post_id' => $result->externalPostId,
            ]);

            return;
        }

        $target->post->refreshPublishStatus();
    }

    /**
     * Atomic claim: succeeds only for an unclaimed (or stale) row whose API
     * call has never started.
     */
    protected function holdForSuspension(PostTarget $target): void
    {
        DB::transaction(function () use ($target): void {
            $held = PostTarget::acrossWorkspaces()
                ->whereKey($target->id)
                ->whereIn('status', [PostTargetStatus::Queued->value, PostTargetStatus::Pending->value])
                ->whereNull('publish_started_at')
                ->update(['status' => PostTargetStatus::Pending->value, 'locked_at' => null, 'job_uuid' => null, 'updated_at' => now()]);

            if ($held === 1) {
                Post::acrossWorkspaces()->whereKey($target->post_id)->where('status', PostStatus::Publishing)
                    ->update(['status' => PostStatus::Scheduled->value, 'updated_at' => now()]);
            }
        });
    }

    protected function claim(PostTarget $target): bool
    {
        $staleBefore = now()->subMinutes((int) config('social.publish.lock_timeout_minutes', 10));

        return PostTarget::acrossWorkspaces()
            ->whereKey($target->getKey())
            ->whereIn('status', [PostTargetStatus::Queued, PostTargetStatus::Publishing])
            ->whereNull('external_post_id')
            ->whereNull('publish_started_at')
            ->where(fn (Builder $q) => $q->whereNull('locked_at')->orWhere('locked_at', '<', $staleBefore))
            ->update([
                'status' => PostTargetStatus::Publishing,
                'locked_at' => now(),
                'job_uuid' => $this->uuid,
                'updated_at' => now(),
            ]) === 1;
    }

    /**
     * Media must be done processing before publishing. Providers always upload
     * the ORIGINAL file (variants are previews only); waiting here just makes
     * sure metadata is known and broken files are caught before the API call.
     *
     * @throws MediaNotReadyException while any media is pending / processing
     * @throws MediaProcessingException when any media failed processing or was deleted
     */
    protected function ensureMediaReady(PostTarget $target): void
    {
        $media = $target->post->media()->withTrashed()->get();

        foreach ($media as $item) {
            /** @var Media $item */
            // Never publish without the media the user picked: a removed
            // (expired / deleted) file fails the target for good.
            if ($item->trashed()) {
                throw new MediaProcessingException('Media removed');
            }

            if ($item->status->isProcessing()) {
                throw new MediaNotReadyException("Media #{$item->id} is still being processed.");
            }

            if (! $item->isReadyForPublishing()) {
                throw new MediaProcessingException("Media processing failed for #{$item->id}: {$item->error}");
            }
        }
    }

    /**
     * Rate limited: retry after the delay without counting an attempt.
     */
    protected function retryLater(PostTarget $target, int $delay, Throwable $e): void
    {
        $ok = $target->updateIfOwnedBy($this->uuid, [
            'status' => PostTargetStatus::Queued,
            'locked_at' => null,
            'publish_started_at' => null,
            'error' => $e->getMessage(),
        ]);

        if ($ok) {
            $this->release($delay);
        }
    }

    /**
     * Certainly not published: exponential backoff, then failed.
     */
    protected function retryWithBackoff(PostTarget $target, Throwable $e): void
    {
        $attempts = $target->attempts + 1;
        $maxRetries = (int) config('social.publish.max_retries', 3);

        if ($attempts > $maxRetries) {
            $this->markFailed($target, $e->getMessage(), ['attempts' => $attempts]);

            return;
        }

        $backoff = (array) config('social.publish.backoff', [60, 300, 1800]);
        $delay = (int) ($backoff[$attempts - 1] ?? end($backoff));

        $ok = $target->updateIfOwnedBy($this->uuid, [
            'status' => PostTargetStatus::Queued,
            'attempts' => $attempts,
            'locked_at' => null,
            'publish_started_at' => null,
            'error' => $e->getMessage(),
        ]);

        if ($ok) {
            $this->release($delay);
        }
    }

    protected function needsReconnect(PostTarget $target, ?Channel $channel, TokenExpiredException $e): void
    {
        if ($channel !== null) {
            $channel->markNeedsReconnect();
            ChannelNeedsReconnect::dispatch($channel, $e->getMessage());
        }

        $this->markFailed($target, 'Channel needs to be reconnected: '.$e->getMessage());
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function markFailed(PostTarget $target, string $error, array $extra = []): void
    {
        $ok = $target->updateIfOwnedBy($this->uuid, [
            'status' => PostTargetStatus::Failed,
            'locked_at' => null,
            'publish_started_at' => null,
            'error' => $error,
            ...$extra,
        ]);

        if ($ok) {
            $target->post->refreshPublishStatus();
        }
    }

    /**
     * Keeps publish_started_at and job_uuid, so a late success can still be recorded.
     */
    protected function markUnknown(PostTarget $target, string $error): void
    {
        $ok = $target->updateIfOwnedBy($this->uuid, [
            'status' => PostTargetStatus::Unknown,
            'locked_at' => null,
            'error' => $error,
        ]);

        if ($ok) {
            PostTargetNeedsAttention::dispatch($target, $error);
            $target->post->refreshPublishStatus();
        }
    }

    /**
     * The job itself failed (worker timeout, retryUntil passed).
     */
    public function failed(?Throwable $e): void
    {
        $target = PostTarget::acrossWorkspaces()->find($this->targetId);

        if ($target === null || $target->job_uuid !== $this->uuid
            || $target->status->isTerminal() || $target->status === PostTargetStatus::Unknown) {
            return;
        }

        app(CurrentWorkspace::class)->runAs($target->workspace_id, function () use ($target, $e): void {
            $reason = $e?->getMessage() ?? 'Publish job failed.';

            if ($target->publish_started_at !== null) {
                $this->markUnknown($target, 'Publishing may or may not have succeeded: '.$reason);
            } else {
                $this->markFailed($target, $reason);
            }
        });
    }
}
