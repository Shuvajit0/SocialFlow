<?php

namespace App\Listeners;

use App\Enums\NotificationType;
use App\Events\PostApproved;
use App\Events\PostCommented;
use App\Events\PostPublishFailed;
use App\Events\PostRejected;
use App\Events\PostSubmittedForApproval;
use App\Events\PostTargetNeedsAttention;
use App\Jobs\SendCommentDigest;
use App\Models\Post;
use App\Models\Workspace;
use App\Notifications\PostApprovedNotification;
use App\Notifications\PostCommentedNotification;
use App\Notifications\PostRejectedNotification;
use App\Notifications\PostSubmittedForApprovalNotification;
use App\Notifications\PublishNeedsAttentionNotification;
use App\Services\Notifications\Recipients;
use App\Services\Plans\PlanLimits;
use App\Support\CurrentWorkspace;
use App\Support\NotificationPreferences;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Post workflow events -> notifications. Queued; recipients are worked out
 * when the listener runs (see Recipients), not when the event fired.
 */
class SendPostNotifications implements ShouldHandleEventsAfterCommit, ShouldQueue
{
    public function __construct(protected Recipients $recipients, protected CurrentWorkspace $current) {}

    public function handleSubmitted(PostSubmittedForApproval $event): void
    {
        $post = $event->post;

        $this->current->runAs($post->workspace_id, fn () => Notification::send(
            $this->recipients->forApprovalRequest($post, $event->submittedBy),
            new PostSubmittedForApprovalNotification(
                $post->workspace_id, $this->workspaceName($post), $event->submittedBy->name, $post->id, $this->excerpt($post),
            ),
        ));
    }

    public function handleApproved(PostApproved $event): void
    {
        $post = $event->post;

        $this->current->runAs($post->workspace_id, fn () => Notification::send(
            $this->recipients->forDecision($post, $event->approver),
            new PostApprovedNotification(
                $post->workspace_id, $this->workspaceName($post), $event->approver->name, $post->id, $this->excerpt($post),
            ),
        ));
    }

    public function handleRejected(PostRejected $event): void
    {
        $post = $event->post;

        $this->current->runAs($post->workspace_id, fn () => Notification::send(
            $this->recipients->forDecision($post, $event->approver),
            new PostRejectedNotification(
                $post->workspace_id, $this->workspaceName($post), $event->approver->name, $post->id, $this->excerpt($post), $event->approval->comment,
            ),
        ));
    }

    public function handleCommented(PostCommented $event): void
    {
        $comment = $event->comment;

        $this->current->runAs($comment->workspace_id, function () use ($comment): void {
            $post = Post::query()->find($comment->post_id);

            if ($post === null) {
                return;
            }

            $recipients = $this->recipients->forComment($comment, $post);

            Notification::send($recipients, new PostCommentedNotification(
                $post->workspace_id,
                $this->workspaceName($post),
                $comment->user?->name ?? 'Someone',
                $post->id,
                $comment->id,
                $this->excerpt($post),
                str((string) preg_replace('/\s+/u', ' ', $comment->body))->limit(120)->toString(),
                $comment->internal,
            ));

            // Email: one digest per recipient and post per window.
            $window = (int) config('notifications.comment_mail_window_minutes', 10);

            foreach ($recipients as $user) {
                if (! NotificationPreferences::wantsEmail($user, NotificationType::PostCommented)) {
                    continue;
                }

                if (Cache::add(SendCommentDigest::windowKey($user->id, $post->id), $comment->id, now()->addMinutes($window))) {
                    SendCommentDigest::dispatch($user->id, $post->id, $comment->id)->delay(now()->addMinutes($window));
                }
            }
        });
    }

    public function handlePublishFailed(PostPublishFailed $event): void
    {
        $post = $event->post;

        $this->current->runAs($post->workspace_id, function () use ($post, $event): void {
            $failed = $post->targets()->with('channel')->get()->filter(fn ($t) => filled($t->error));

            // Only channel locks: the billing owner's daily digest covers it.
            if ($failed->isNotEmpty() && $failed->every(fn ($t) => $t->error === PlanLimits::CHANNEL_LOCKED_ERROR)) {
                return;
            }

            $errors = $failed
                ->map(fn ($t) => ($t->channel?->name ?? 'A channel').': '.$t->error)
                ->take(3)
                ->implode('; ');

            Notification::send($this->recipients->forPublishProblem($post), new PublishNeedsAttentionNotification(
                $post->workspace_id, $this->workspaceName($post), $post->id, $this->excerpt($post), $event->status->value, $errors ?: null,
            ));
        });
    }

    public function handleNeedsAttention(PostTargetNeedsAttention $event): void
    {
        $target = $event->target;

        $this->current->runAs($target->workspace_id, function () use ($target): void {
            $post = Post::query()->find($target->post_id);

            if ($post === null) {
                return;
            }

            Notification::send($this->recipients->forPublishProblem($post), new PublishNeedsAttentionNotification(
                $post->workspace_id,
                $this->workspaceName($post),
                $post->id,
                $this->excerpt($post),
                PublishNeedsAttentionNotification::UNKNOWN,
                $target->channel?->name ?? 'the channel',
            ));
        });
    }

    protected function workspaceName(Post $post): string
    {
        return Workspace::find($post->workspace_id)?->name ?? '';
    }

    protected function excerpt(Post $post): string
    {
        return str((string) preg_replace('/\s+/u', ' ', trim($post->content)))->limit(80)->toString();
    }
}
