<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Notifications\Channels\WorkspaceDatabaseChannel;
use App\Support\NotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base for every notification about something in a workspace.
 *
 * - Queued, sent after the surrounding transaction commits.
 * - In-app (database) always; mail when the user's preference for the type is
 *   on; broadcast (a ping, the bell then fetches /notifications/summary) only
 *   when Reverb is the broadcaster.
 * - Carries only scalars: workspace-scoped models can't be restored in a queued
 *   job without a current workspace.
 * - shouldSend() runs at send time: a user who has left the workspace (or whose
 *   role no longer allows it) gets nothing.
 */
abstract class WorkspaceNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $workspaceId,
        public string $workspaceName,
        public ?string $actorName = null,
    ) {
        $this->afterCommit();
    }

    abstract public function type(): NotificationType;

    abstract public function title(): string;

    abstract public function body(): string;

    /**
     * Relative path of the page the notification opens.
     */
    abstract public function url(): string;

    public function actionText(): string
    {
        return 'Open';
    }

    /**
     * Extra send-time check on top of membership.
     */
    protected function canReceive(User $user, WorkspaceRole $role): bool
    {
        return true;
    }

    /**
     * Whether this notification writes to the bell (digests are mail only).
     */
    protected function inApp(): bool
    {
        return true;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = [];

        if ($this->inApp()) {
            $channels[] = WorkspaceDatabaseChannel::class;

            if (config('broadcasting.default') === 'reverb') {
                $channels[] = 'broadcast';
            }
        }

        if ($notifiable instanceof User && NotificationPreferences::wantsEmail($notifiable, $this->type())) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        if (! $notifiable instanceof User) {
            return false;
        }

        $role = $notifiable->roleIn($this->workspaceId);

        return $role !== null && $this->canReceive($notifiable, $role);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type()->value,
            'workspace_id' => $this->workspaceId,
            'workspace_name' => $this->workspaceName,
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => $this->url(),
            'actor_name' => $this->actorName,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage(['id' => $this->id, 'type' => $this->type()->value]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->baseMail()
            ->line($this->body())
            ->action($this->actionText(), url($this->url()));
    }

    /**
     * Subject and greeting; the "Manage email notifications" footer is added
     * by the mail template (see manageLink()) so every mail carries it.
     */
    protected function baseMail(): MailMessage
    {
        return (new MailMessage)
            ->subject("[{$this->workspaceName}] {$this->title()}")
            ->greeting($this->title())
            ->salutation(self::manageLine());
    }

    /**
     * Footer for every notification mail.
     */
    public static function manageLine(): string
    {
        return '[Manage email notifications]('.route('notifications.settings.edit').')';
    }

    protected static function excerpt(string $text, int $length = 80): string
    {
        return str((string) preg_replace('/\s+/u', ' ', trim($text)))->limit($length)->toString();
    }
}
