<?php

namespace App\Notifications;

use App\Enums\NotificationType;

/**
 * To the previous billing owner after a transfer (bell + email).
 */
class OwnershipTransferredNotification extends WorkspaceNotification
{
    public function __construct(int $workspaceId, string $workspaceName, public string $newOwnerName)
    {
        parent::__construct($workspaceId, $workspaceName, $newOwnerName);
    }

    public function type(): NotificationType
    {
        return NotificationType::Billing;
    }

    public function title(): string
    {
        return 'Billing ownership transferred';
    }

    public function body(): string
    {
        return "{$this->newOwnerName} is now the billing owner. Your saved cards were removed from this workspace's billing; you stay an owner until you leave or are removed.";
    }

    public function url(): string
    {
        return route('members.index', absolute: false);
    }

    public function actionText(): string
    {
        return 'Open members';
    }
}
