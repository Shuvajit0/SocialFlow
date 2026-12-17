<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Enums\WorkspaceRole;
use App\Models\User;

/**
 * After a suspension: posts that were due long ago went back to draft
 * instead of publishing late. The billing owner reschedules them.
 */
class MissedWhileSuspendedNotification extends WorkspaceNotification
{
    public function __construct(int $workspaceId, string $workspaceName, public int $count)
    {
        parent::__construct($workspaceId, $workspaceName, 'SocialFlow');
    }

    public function type(): NotificationType
    {
        return NotificationType::PublishFailed;
    }

    public function title(): string
    {
        return $this->count === 1
            ? '1 post was missed while the workspace was suspended'
            : "{$this->count} posts were missed while the workspace was suspended";
    }

    public function body(): string
    {
        return ($this->count === 1 ? 'It is' : 'They are').' back in drafts and were not published late. Reschedule them when you are ready.';
    }

    public function url(): string
    {
        return route('posts.index', ['tab' => 'draft'], absolute: false);
    }

    public function actionText(): string
    {
        return 'Reschedule posts';
    }

    protected function canReceive(User $user, WorkspaceRole $role): bool
    {
        return $role !== WorkspaceRole::Client;
    }
}
