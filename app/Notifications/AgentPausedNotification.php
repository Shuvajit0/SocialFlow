<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Enums\WorkspaceRole;
use App\Models\User;

/**
 * The anomaly guard paused an agent run (admins only).
 */
class AgentPausedNotification extends WorkspaceNotification
{
    public function __construct(
        int $workspaceId,
        string $workspaceName,
        public int $runId,
        public string $reason,
    ) {
        parent::__construct($workspaceId, $workspaceName, 'AI agent');
    }

    public function type(): NotificationType
    {
        return NotificationType::AgentAlert;
    }

    public function title(): string
    {
        return 'An AI agent run was paused';
    }

    public function body(): string
    {
        return "{$this->reason} The run was stopped; its drafts still wait for approval. Check the run's log before starting a new one.";
    }

    public function url(): string
    {
        return route('agent.runs.show', $this->runId, absolute: false);
    }

    public function actionText(): string
    {
        return 'Open the run';
    }

    protected function canReceive(User $user, WorkspaceRole $role): bool
    {
        return in_array($role, [WorkspaceRole::Owner, WorkspaceRole::Admin], true);
    }
}
