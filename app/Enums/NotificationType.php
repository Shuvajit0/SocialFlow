<?php

namespace App\Enums;

/**
 * Kinds of notifications a user can get. In-app (database) is always on;
 * email can be turned off per type in settings/notifications.
 */
enum NotificationType: string
{
    case ApprovalRequested = 'approval_requested';
    case PostApproved = 'post_approved';
    case PostRejected = 'post_rejected';
    case PostCommented = 'post_commented';
    case ChannelReconnect = 'channel_reconnect';
    case PublishFailed = 'publish_failed';
    case MediaExpiring = 'media_expiring';

    public function label(): string
    {
        return match ($this) {
            self::ApprovalRequested => 'A post needs my approval',
            self::PostApproved => 'My post was approved',
            self::PostRejected => 'My post was rejected',
            self::PostCommented => 'New comments on posts I follow',
            self::ChannelReconnect => 'A channel needs to be reconnected',
            self::PublishFailed => 'Publishing failed or needs checking',
            self::MediaExpiring => 'My unused media will be deleted soon',
        };
    }

    public function defaultEmail(): bool
    {
        return $this !== self::PostCommented;
    }
}
