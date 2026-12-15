<?php

namespace App\Services\Posts;

use App\Enums\PostSource;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Models\Channel;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\User;
use App\Services\Media\PostMediaAttacher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saves the composer form: content, targets (one per channel, with optional
 * override text), ordered media and the schedule.
 *
 * Targets are rebuilt on every save. A post is only editable before
 * publishing starts, so no target holds publish state yet; rebuilding is
 * what "editing a scheduled post resets its targets" means.
 */
class PostComposer
{
    public function __construct(
        protected PostWorkflow $workflow,
        protected PostMediaAttacher $attacher,
        protected PostDispatcher $dispatcher,
        protected QueueScheduler $queue,
    ) {}

    /**
     * @param  Collection<int, Channel>  $channels
     * @param  array<int, string|null>  $overrides
     * @param  array<int, int>  $mediaIds
     */
    public function save(
        ?Post $post,
        User $author,
        string $action,
        string $content,
        Collection $channels,
        array $overrides,
        array $mediaIds,
        ?string $scheduledAtLocal,
        string $timezone,
    ): Post {
        $post = DB::transaction(function () use ($post, $author, $action, $content, $channels, $overrides, $mediaIds, $scheduledAtLocal, $timezone): Post {
            if ($post === null) {
                $post = new Post(['author_id' => $author->id, 'source' => PostSource::Manual]);
            } else {
                $post = $this->lockEditable($post);
            }

            $post->content = $content;
            $post->timezone = $timezone;

            if ($action === PostWorkflow::ACTION_PUBLISH_NOW) {
                $post->scheduled_at = CarbonImmutable::now();
            } elseif ($scheduledAtLocal !== null && $scheduledAtLocal !== '') {
                // A draft keeps the time the user picked, for when it is scheduled.
                $post->scheduleFor($scheduledAtLocal, $timezone);
            } else {
                $post->scheduled_at = null;
            }

            $post->status = $this->workflow->statusFor($action, $post, $author);
            $post->save();

            $this->rebuildTargets($post, $channels, $overrides);
            $this->attacher->sync($post, $mediaIds);

            return $post;
        });

        if ($action === PostWorkflow::ACTION_PUBLISH_NOW) {
            // Do not wait for the per-minute scheduler.
            $this->dispatcher->dispatch($post);
            $post->refresh();
        }

        return $post;
    }

    /**
     * Move a post to another time (calendar drag and drop). Same rules as an
     * edit in the composer: locked re-check of isEditable(), stored in UTC,
     * targets rebuilt (same channels and overrides).
     */
    public function reschedule(Post $post, string $scheduledAtLocal, string $timezone): Post
    {
        return DB::transaction(function () use ($post, $scheduledAtLocal, $timezone): Post {
            $post = $this->lockEditable($post);

            $post->scheduleFor($scheduledAtLocal, $timezone);

            if ($post->status !== PostStatus::Draft) {
                $post->status = $this->workflow->statusFor(PostWorkflow::ACTION_SCHEDULE, $post, $post->author ?? new User);
            }

            $post->save();

            $targets = $post->targets()->get();
            $this->rebuildTargets(
                $post,
                Channel::query()->whereKey($targets->pluck('channel_id'))->get(),
                $targets->pluck('override_content', 'channel_id')->all(),
            );

            return $post;
        });
    }

    /**
     * "Add to queue": one post per channel, each at that channel's next free
     * time slot, linked by a shared group_uuid when more than one. Editing an
     * existing post keeps it for the first channel.
     *
     * @param  Collection<int, Channel>  $channels
     * @param  array<int, string|null>  $overrides
     * @param  array<int, int>  $mediaIds
     * @return Collection<int, Post>
     *
     * @throws ValidationException when a channel has no free slot
     */
    public function queue(
        ?Post $post,
        User $author,
        string $content,
        Collection $channels,
        array $overrides,
        array $mediaIds,
    ): Collection {
        return DB::transaction(function () use ($post, $author, $content, $channels, $overrides, $mediaIds): Collection {
            if ($post !== null) {
                $post = $this->lockEditable($post);
            }

            // Serialize concurrent queueing on the same channels, so two
            // requests cannot both take the same free slot.
            Channel::query()->whereKey($channels->pluck('id'))->lockForUpdate()->get();

            $slots = [];
            $missing = [];

            foreach ($channels as $channel) {
                $at = $this->queue->nextSlot($channel, ignorePostId: $post?->id);

                if ($at === null) {
                    $missing[] = $channel->name;
                } else {
                    $slots[$channel->id] = $at;
                }
            }

            if ($missing !== []) {
                throw ValidationException::withMessages([
                    'channel_ids' => 'No free queue slot for '.implode(', ', $missing).'. Add time slots in the channel settings.',
                ]);
            }

            $group = $channels->count() > 1 ? (string) Str::uuid() : null;
            $posts = collect();

            foreach ($channels->values() as $i => $channel) {
                $target = ($i === 0 && $post !== null)
                    ? $post
                    : new Post(['author_id' => $author->id, 'source' => PostSource::Manual]);

                $target->content = $content;
                // The slot's own zone, for display; scheduled_at is stored in UTC.
                $target->timezone = $slots[$channel->id]->getTimezone()->getName();
                $target->scheduled_at = $slots[$channel->id];
                $target->group_uuid = $group;
                $target->status = $this->workflow->statusFor(PostWorkflow::ACTION_QUEUE, $target, $author);
                $target->save();

                $this->rebuildTargets($target, collect([$channel]), [$channel->id => $overrides[$channel->id] ?? null]);
                $this->attacher->sync($target, $mediaIds);

                $posts->push($target);
            }

            return $posts;
        });
    }

    /**
     * Re-read the post under a row lock: the scheduler may have started publishing.
     */
    protected function lockEditable(Post $post): Post
    {
        $post = Post::query()->lockForUpdate()->findOrFail($post->getKey());

        if (! $post->isEditable()) {
            throw ValidationException::withMessages([
                'post' => 'Publishing has already started; this post can no longer be edited.',
            ]);
        }

        return $post;
    }

    /**
     * @param  Collection<int, Channel>  $channels
     * @param  array<int, string|null>  $overrides
     */
    protected function rebuildTargets(Post $post, Collection $channels, array $overrides): void
    {
        $post->targets()->delete();

        foreach ($channels as $channel) {
            PostTarget::create([
                'post_id' => $post->id,
                'channel_id' => $channel->id,
                'override_content' => $overrides[$channel->id] ?? null,
                'status' => PostTargetStatus::Pending,
            ]);
        }
    }
}
