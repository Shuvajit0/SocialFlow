<?php

namespace App\Notifications;

use App\Models\WorkspaceInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WorkspaceInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * The signed URL is built when the invite is sent (the plain token is
     * never stored), so it travels with the queued notification.
     */
    public function __construct(
        public string $workspaceName,
        public string $inviterName,
        public string $role,
        public string $url,
    ) {}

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
            ->subject("You're invited to {$this->workspaceName} on ".config('app.name'))
            ->line("{$this->inviterName} invited you to join **{$this->workspaceName}** as {$this->role}.")
            ->action('Accept invitation', $this->url)
            ->line('This link expires in '.WorkspaceInvitation::VALID_DAYS.' days. If you did not expect this invitation, you can ignore this email.');
    }
}
