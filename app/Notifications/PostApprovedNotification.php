<?php

namespace App\Notifications;

use App\Enums\NotificationType;

class PostApprovedNotification extends WorkspaceNotification
{
    public function __construct(
        int $workspaceId,
        string $workspaceName,
        string $actorName,
        public int $postId,
        public string $excerpt,
    ) {
        parent::__construct($workspaceId, $workspaceName, $actorName);
    }

    public function type(): NotificationType
    {
        return NotificationType::PostApproved;
    }

    public function title(): string
    {
        return 'Your post was approved';
    }

    public function body(): string
    {
        return "{$this->actorName} approved \"{$this->excerpt}\".";
    }

    public function url(): string
    {
        return route('posts.show', $this->postId, absolute: false);
    }

    public function actionText(): string
    {
        return 'View post';
    }
}
