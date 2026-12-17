<?php

namespace App\Services\Posts;

use App\Enums\ApprovalAction;
use App\Enums\PostSource;
use App\Enums\PostStatus;
use App\Events\PostSubmittedForApproval;
use App\Models\Approval;
use App\Models\Channel;
use App\Models\Post;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Admin\WorkspaceSuspension;
use App\Services\Media\PostMediaAttacher;
use App\Services\Plans\PlanLimits;
use App\Support\CurrentWorkspace;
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
        protected CurrentWorkspace $current,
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

            // A suspended workspace (super-admin panel) keeps drafts only.
            if ($action !== PostWorkflow::ACTION_DRAFT) {
                WorkspaceSuspension::assertActive($this->workspace(), 'action');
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

            $post->status = $this->workflow->statusFor($action, $this->workspace(), $author, $channels->pluck('id')->all());
            $post->save();

            $this->rebuildTargets($post, $channels, $overrides);
            $this->attacher->sync($post, $mediaIds);
            $this->recordSubmission($post, $author);

            return $post;
        });

        // Waiting for approval: the approver's "Approve & publish now" dispatches it.
        if ($action === PostWorkflow::ACTION_PUBLISH_NOW && $post->status === PostStatus::Scheduled) {
            // Do not wait for the per-minute scheduler.
            $this->dispatcher->dispatch($post);
            $post->refresh();
        }

        return $post;
    }

    /**
     * Move a post to another time (calendar drag and drop). Same rules as an
     * edit in the composer: locked re-check of isEditable(), stored in UTC,
     * targets rebuilt (same channels and overrides), and the approval gate
     * for the user who moved it.
     */
    public function reschedule(Post $post, User $user, string $scheduledAtLocal, string $timezone): Post
    {
        return DB::transaction(function () use ($post, $user, $scheduledAtLocal, $timezone): Post {
            $post = $this->lockEditable($post);
            $targets = $post->targets()->get();
            $channels = Channel::query()->whereKey($targets->pluck('channel_id'))->get();

            // A draft only moves on the calendar; anything else is scheduled.
            if ($post->status !== PostStatus::Draft) {
                WorkspaceSuspension::assertActive($post->workspace_id, 'scheduled_at');
                app(PlanLimits::class)->assertChannelsUnlocked($channels);
            }

            $post->scheduleFor($scheduledAtLocal, $timezone);

            if ($post->status !== PostStatus::Draft) {
                $post->status = $this->workflow->statusFor(
                    PostWorkflow::ACTION_SCHEDULE,
                    $this->workspace(),
                    $user,
                    $targets->pluck('channel_id')->map(fn ($id) => (int) $id)->all(),
                );
            }

            $post->save();
            $this->recordSubmission($post, $user);

            $this->rebuildTargets(
                $post,
                $channels,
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
                $target->status = $this->workflow->statusFor(PostWorkflow::ACTION_QUEUE, $this->workspace(), $author, [$channel->id]);
                $target->save();

                $this->rebuildTargets($target, collect([$channel]), [$channel->id => $overrides[$channel->id] ?? null]);
                $this->attacher->sync($target, $mediaIds);
                $this->recordSubmission($target, $author);

                $posts->push($target);
            }

            return $posts;
        });
    }

    /**
     * A save that left the post waiting for approval is a (re-)submission:
     * add it to the history and tell the approvers once the transaction commits.
     */
    protected function recordSubmission(Post $post, User $user): void
    {
        if ($post->status !== PostStatus::PendingApproval) {
            return;
        }

        Approval::create([
            'post_id' => $post->id,
            'user_id' => $user->id,
            'action' => ApprovalAction::Submitted,
        ]);

        DB::afterCommit(fn () => PostSubmittedForApproval::dispatch($post, $user));
    }

    protected function workspace(): Workspace
    {
        return $this->current->get() ?? throw new \LogicException('PostComposer needs a current workspace.');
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
        PostTargets::rebuild($post, $channels, $overrides);
    }
}
