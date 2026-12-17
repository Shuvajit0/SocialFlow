<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the address of an account that was just deleted (the user row is
 * gone, so it is routed by email). Mail only; carries only the first name.
 */
class AccountDeletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $name)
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
        $app = (string) config('app.name');

        return (new MailMessage)
            ->subject("Your {$app} account was deleted")
            ->greeting('Hi '.str($this->name)->before(' ')->limit(40).',')
            ->line("Your {$app} account and its personal data have been deleted, as you asked.")
            ->line('Your memberships, notifications, saved passkeys, sign-in sessions and data exports are gone. Posts you wrote in workspaces owned by other people stay in those workspaces, without your name.')
            ->line('Backups are overwritten within 30 days. If you did not ask for this, reply to this email right away.')
            ->action('Read how we handle data deletion', route('legal.data-deletion'))
            ->salutation("— The {$app} team");
    }
}
