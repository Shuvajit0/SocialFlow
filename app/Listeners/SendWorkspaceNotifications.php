<?php

namespace App\Listeners;

use App\Events\ChannelNeedsReconnect;
use App\Events\MediaExpiringSoon;
use App\Models\Media;
use App\Models\Workspace;
use App\Notifications\ChannelNeedsReconnectNotification;
use App\Notifications\MediaExpiringDigestNotification;
use App\Services\Notifications\Recipients;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

/**
 * Channel and media events -> notifications (queued).
 */
class SendWorkspaceNotifications implements ShouldHandleEventsAfterCommit, ShouldQueue
{
    public function __construct(protected Recipients $recipients) {}

    public function handleReconnect(ChannelNeedsReconnect $event): void
    {
        $channel = $event->channel;
        $workspace = Workspace::find($channel->workspace_id);

        if ($workspace === null) {
            return;
        }

        Notification::send($this->recipients->admins($workspace->id), new ChannelNeedsReconnectNotification(
            $workspace->id, $workspace->name, $channel->id, $channel->name, $channel->provider->label(), $event->reason,
        ));
    }

    /**
     * The event fires once per workspace per daily cleanup run: one digest
     * per uploader, never one mail per file.
     */
    public function handleMediaExpiring(MediaExpiringSoon $event): void
    {
        $workspace = $event->workspace;

        $event->media
            ->filter(fn (Media $m) => $m->uploaded_by !== null)
            ->groupBy('uploaded_by')
            ->each(function ($files, $uploaderId) use ($workspace): void {
                $deleteOn = $files->min('expires_at');

                Notification::send(
                    $this->recipients->members($workspace->id, [(int) $uploaderId]),
                    new MediaExpiringDigestNotification(
                        $workspace->id,
                        $workspace->name,
                        $files->pluck('original_name')->values()->all(),
                        $deleteOn?->toFormattedDateString() ?? 'soon',
                    ),
                );
            });
    }
}
