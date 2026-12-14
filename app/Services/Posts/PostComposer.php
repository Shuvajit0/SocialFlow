<?php

namespace App\Services\Posts;

use App\Enums\PostSource;
use App\Enums\PostTargetStatus;
use App\Models\Channel;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\User;
use App\Services\Media\PostMediaAttacher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
                // Lock and re-check: the scheduler may have started publishing.
                $post = Post::query()->lockForUpdate()->findOrFail($post->getKey());

                if (! $post->isEditable()) {
                    throw ValidationException::withMessages([
                        'post' => 'Publishing has already started; this post can no longer be edited.',
                    ]);
                }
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
