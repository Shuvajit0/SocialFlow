<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Enums\WorkspaceRole;
use App\Models\User;

/**
 * The agent drafted posts that wait for approval.
 */
class AgentDraftsReadyNotification extends WorkspaceNotification
{
    public function __construct(
        int $workspaceId,
        string $workspaceName,
        public int $runId,
        public int $count,
    ) {
        parent::__construct($workspaceId, $workspaceName, 'AI agent');
    }

    public function type(): NotificationType
    {
        return NotificationType::ApprovalRequested;
    }

    public function title(): string
    {
        return $this->count === 1 ? 'The AI agent drafted a post for approval' : "The AI agent drafted {$this->count} posts for approval";
    }

    public function body(): string
    {
        return 'Review the agent\'s drafts: nothing is scheduled until someone approves it.';
    }

    public function url(): string
    {
        return route('approvals.index', absolute: false);
    }

    public function actionText(): string
    {
        return 'Review drafts';
    }

    protected function canReceive(User $user, WorkspaceRole $role): bool
    {
        return in_array($role, [WorkspaceRole::Owner, WorkspaceRole::Admin, WorkspaceRole::Approver], true);
    }
}
