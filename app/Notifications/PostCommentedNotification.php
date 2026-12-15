<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Enums\WorkspaceRole;
use App\Models\Post;
use App\Models\User;

/**
 * One in-app notification per comment. Email goes out grouped, through
 * App\Jobs\SendCommentDigest (PostCommentsDigestNotification).
 */
class PostCommentedNotification extends WorkspaceNotification
{
    public function __construct(
        int $workspaceId,
        string $workspaceName,
        string $actorName,
        public int $postId,
        public int $commentId,
        public string $excerpt,
        public string $commentExcerpt,
        public bool $internal,
    ) {
        parent::__construct($workspaceId, $workspaceName, $actorName);
    }

    public function type(): NotificationType
    {
        return NotificationType::PostCommented;
    }

    public function title(): string
    {
        return "{$this->actorName} commented on a post";
    }

    public function body(): string
    {
        return "\"{$this->commentExcerpt}\" on \"{$this->excerpt}\"";
    }

    public function url(): string
    {
        return route('posts.show', $this->postId, absolute: false);
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return array_values(array_diff(parent::via($notifiable), ['mail']));
    }

    protected function canReceive(User $user, WorkspaceRole $role): bool
    {
        if ($role !== WorkspaceRole::Client) {
            return true;
        }

        if ($this->internal) {
            return false;
        }

        $post = Post::acrossWorkspaces()->find($this->postId);

        return $post !== null && $post->isVisibleTo($role);
    }
}
