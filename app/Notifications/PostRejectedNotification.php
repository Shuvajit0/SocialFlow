<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use Illuminate\Notifications\Messages\MailMessage;

class PostRejectedNotification extends WorkspaceNotification
{
    public function __construct(
        int $workspaceId,
        string $workspaceName,
        string $actorName,
        public int $postId,
        public string $excerpt,
        public ?string $comment,
    ) {
        parent::__construct($workspaceId, $workspaceName, $actorName);
    }

    public function type(): NotificationType
    {
        return NotificationType::PostRejected;
    }

    public function title(): string
    {
        return 'Your post was rejected';
    }

    public function body(): string
    {
        $body = "{$this->actorName} rejected \"{$this->excerpt}\".";

        return filled($this->comment) ? $body.' Reason: '.$this->comment : $body;
    }

    public function url(): string
    {
        return route('posts.show', $this->postId, absolute: false);
    }

    public function actionText(): string
    {
        return 'Edit post';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [...parent::toArray($notifiable), 'comment' => $this->comment];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->baseMail()->line("{$this->actorName} rejected \"{$this->excerpt}\". It is back in draft.");

        if (filled($this->comment)) {
            $mail->line('**Reason:** '.$this->comment);
        }

        return $mail->action($this->actionText(), url($this->url()));
    }
}
