<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Confirmation to the billing owner after they deleted a workspace. Mail only:
 * the workspace (and its bell entries) no longer exist.
 */
class WorkspaceDeletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $workspaceName)
    {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Workspace \"{$this->workspaceName}\" was deleted")
            ->greeting('Workspace deleted')
            ->line("You deleted the workspace \"{$this->workspaceName}\". Its subscription was cancelled, and its channels (with their access tokens), posts, media files, reports, analytics and AI data were deleted.")
            ->line('Backups are overwritten within 30 days. If you did not do this, reply to this email right away.')
            ->action('Open '.config('app.name'), route('dashboard'));
    }
}
