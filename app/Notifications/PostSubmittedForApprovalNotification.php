<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Enums\WorkspaceRole;
use App\Models\User;

class PostSubmittedForApprovalNotification extends WorkspaceNotification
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
        return NotificationType::ApprovalRequested;
    }

    public function title(): string
    {
        return 'A post needs your approval';
    }

    public function body(): string
    {
        return "{$this->actorName} sent a post for approval: \"{$this->excerpt}\"";
    }

    public function url(): string
    {
        return route('approvals.index', absolute: false);
    }

    public function actionText(): string
    {
        return 'Review post';
    }

    protected function canReceive(User $user, WorkspaceRole $role): bool
    {
        return in_array($role, [WorkspaceRole::Owner, WorkspaceRole::Admin, WorkspaceRole::Approver], true);
    }
}
