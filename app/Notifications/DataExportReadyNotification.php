<?php

namespace App\Notifications;

use App\Models\DataExport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Your data export is ready": bell and email, with a signed link (valid
 * until the export expires) that only its owner can open.
 */
class DataExportReadyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $exportId, public string $expiresAt)
    {
        $this->afterCommit();
    }

    public static function for(DataExport $export): self
    {
        return new self($export->id, (string) $export->expires_at?->toIso8601String());
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function url(): string
    {
        return DataExport::downloadUrl($this->exportId, now()->parse($this->expiresAt));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'data_export',
            'workspace_id' => null,
            'workspace_name' => '',
            'title' => 'Your data export is ready',
            'body' => 'Download it before '.now()->parse($this->expiresAt)->utc()->format('M j, Y').'.',
            'url' => $this->url(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your '.config('app.name').' data export is ready')
            ->greeting('Your data export is ready')
            ->line('The zip has your profile, workspace memberships and the posts, comments, approvals, channels and media list of your workspaces, as JSON.')
            ->line('The link works until '.now()->parse($this->expiresAt)->utc()->format('M j, Y').' and only when you are signed in.')
            ->action('Download', url($this->url()));
    }
}
