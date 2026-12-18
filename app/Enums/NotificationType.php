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
    case ReportReady = 'report_ready';
    case ScheduledReport = 'scheduled_report';
    case AgentAlert = 'agent_alert';
    case Billing = 'billing';
    // The one-time getting-started tips email on day 3 of the trial (mail only).
    case Tips = 'tips';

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
            self::ReportReady => 'A PDF report I asked for is ready',
            self::ScheduledReport => 'Scheduled analytics report',
            self::AgentAlert => 'The AI agent was paused or needs attention',
            self::Billing => 'Billing: failed payments, trial ending, plan changes',
            self::Tips => 'Tips for getting started (one email during the trial)',
        };
    }

    public function defaultEmail(): bool
    {
        return $this !== self::PostCommented;
    }

    /**
     * Shown on the email preferences page. The scheduled report is turned off
     * per workspace instead (its unsubscribe link, or the admin's recipient
     * list); billing mail (a failed payment, a plan about to drop) always goes
     * to the billing owner.
     */
    public function configurable(): bool
    {
        return $this !== self::ScheduledReport && $this !== self::Billing;
    }

    /**
     * @return array<int, self>
     */
    public static function configurableCases(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type) => $type->configurable()));
    }
}
