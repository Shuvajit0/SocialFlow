<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/**
 * The database channel, plus the notification's workspace in its own indexed
 * column, so removing a member can delete their notifications from that
 * workspace with a plain `where` (see WorkspaceMembers::remove()).
 */
class WorkspaceDatabaseChannel extends DatabaseChannel
{
    /**
     * @return array<string, mixed>
     */
    protected function buildPayload($notifiable, Notification $notification)
    {
        $payload = parent::buildPayload($notifiable, $notification);
        $payload['workspace_id'] = $payload['data']['workspace_id'] ?? null;

        return $payload;
    }
}
