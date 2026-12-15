<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Enums\WorkspaceRole;
use App\Models\User;

class ChannelNeedsReconnectNotification extends WorkspaceNotification
{
    public function __construct(
        int $workspaceId,
        string $workspaceName,
        public int $channelId,
        public string $channelName,
        public string $providerLabel,
        public string $reason,
    ) {
        parent::__construct($workspaceId, $workspaceName);
    }

    public function type(): NotificationType
    {
        return NotificationType::ChannelReconnect;
    }

    public function title(): string
    {
        return "Reconnect {$this->channelName}";
    }

    public function body(): string
    {
        return "Your {$this->providerLabel} channel {$this->channelName} lost access, so posts to it can't be published. Reconnect it to keep publishing.";
    }

    public function url(): string
    {
        return route('channels.index', absolute: false);
    }

    public function actionText(): string
    {
        return 'Reconnect';
    }

    protected function canReceive(User $user, WorkspaceRole $role): bool
    {
        return in_array($role, [WorkspaceRole::Owner, WorkspaceRole::Admin], true);
    }
}
