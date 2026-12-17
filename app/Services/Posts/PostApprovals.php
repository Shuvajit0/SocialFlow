<?php

namespace App\Services\Posts;

use App\Enums\ApprovalAction;
use App\Enums\PostSource;
use App\Enums\PostStatus;
use App\Events\PostApproved;
use App\Events\PostRejected;
use App\Models\Approval;
use App\Models\Channel;
use App\Models\Post;
use App\Models\User;
use App\Services\Admin\WorkspaceSuspension;
use App\Services\Agent\AgentKillSwitch;
use App\Services\Plans\PlanLimits;
use App\Services\Posts\Exceptions\StalePostVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approve / reject a post waiting for approval. Authorization
 * (WorkspacePolicy::decidePost) happens before; this class re-checks the
 * post's state under a row lock, so a decision never races an edit, another
 * approver or the scheduler.
 *
 * Every decision is added to the `approvals` history.
 */
class PostApprovals
{
    public function __construct(
        protected PostDispatcher $dispatcher,
        protected AgentKillSwitch $agentKillSwitch,
        protected PlanLimits $plans,
    ) {}

    /**
     * pending_approval -> scheduled. With $publishNow the post is due right
     * away and dispatched after commit; with $scheduledAtLocal the approver
     * picks a new time. A time that has already passed is refused (422).
     *
     * @throws StalePostVersion|ValidationException
     */
    public function approve(
        Post $post,
        User $approver,
        string $version,
        bool $publishNow = false,
        ?string $scheduledAtLocal = null,
        ?string $timezone = null,
    ): Post {
        [$post, $approval] = DB::transaction(function () use ($post, $approver, $version, $publishNow, $scheduledAtLocal, $timezone): array {
            $post = $this->lockPending($post, $version);

            // Kill switch: while the agent is paused, its drafts stay on hold.
            if ($post->source === PostSource::Agent && ($reason = $this->agentKillSwitch->reason($post->workspace_id)) !== null) {
                throw ValidationException::withMessages([
                    'post' => $this->agentKillSwitch->message($reason).' Its drafts can be approved once it is resumed.',
                ]);
            }

            // A suspended workspace (super-admin panel): nothing gets approved.
            WorkspaceSuspension::assertActive($post->workspace_id);

            // A locked channel takes no new posts; the draft stays pending.
            $this->plans->assertChannelsUnlocked(
                Channel::acrossWorkspaces()->whereKey($post->targets()->pluck('channel_id'))->get(),
                'post',
            );

            if ($publishNow) {
                $post->scheduled_at = CarbonImmutable::now();
            } elseif ($scheduledAtLocal !== null && $scheduledAtLocal !== '') {
                $post->scheduleFor($scheduledAtLocal, $timezone ?: $post->timezone);

                if (! $post->scheduled_at->isFuture()) {
                    throw ValidationException::withMessages(['scheduled_at' => 'Pick a time in the future.']);
                }
            } elseif ($post->scheduled_at === null || ! $post->scheduled_at->isFuture()) {
                throw ValidationException::withMessages([
                    'scheduled_at' => 'The scheduled time has passed. Pick a new time or approve & publish now.',
                ]);
            }

            $post->status = PostStatus::Scheduled;
            $post->save();

            $approval = $this->record($post, $approver, ApprovalAction::Approved, null);

            return [$post, $approval];
        });

        PostApproved::dispatch($post, $approver, $approval);

        if ($publishNow) {
            // Only queues PublishToChannel jobs; never talks to a platform here.
            $this->dispatcher->dispatch($post);
            $post->refresh();
        }

        return $post;
    }

    /**
     * pending_approval -> draft, with the reason in the history.
     *
     * @throws StalePostVersion|ValidationException
     */
    public function reject(Post $post, User $approver, string $version, string $comment): Post
    {
        [$post, $approval] = DB::transaction(function () use ($post, $approver, $version, $comment): array {
            $post = $this->lockPending($post, $version);

            $post->status = PostStatus::Draft;
            $post->save();

            return [$post, $this->record($post, $approver, ApprovalAction::Rejected, $comment)];
        });

        PostRejected::dispatch($post, $approver, $approval);

        return $post;
    }

    protected function lockPending(Post $post, string $version): Post
    {
        $post = Post::query()->lockForUpdate()->findOrFail($post->getKey());

        if ($post->status !== PostStatus::PendingApproval) {
            throw ValidationException::withMessages([
                'post' => 'This post is no longer waiting for approval.',
            ])->status(409);
        }

        if (! hash_equals($post->version(), $version)) {
            throw new StalePostVersion;
        }

        return $post;
    }

    protected function record(Post $post, User $user, ApprovalAction $action, ?string $comment): Approval
    {
        return Approval::create([
            'post_id' => $post->id,
            'user_id' => $user->id,
            'action' => $action,
            'comment' => $comment,
        ]);
    }
}
