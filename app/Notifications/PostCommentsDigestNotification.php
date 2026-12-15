<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * One email for all comments on a post within the comment window
 * (config notifications.comment_mail_window_minutes). Mail only: each comment
 * already has its own in-app notification.
 */
class PostCommentsDigestNotification extends WorkspaceNotification
{
    /**
     * @param  array<int, array{author: string, body: string}>  $comments
     */
    public function __construct(
        int $workspaceId,
        string $workspaceName,
        public int $postId,
        public string $excerpt,
        public array $comments,
    ) {
        parent::__construct($workspaceId, $workspaceName);
    }

    public function type(): NotificationType
    {
        return NotificationType::PostCommented;
    }

    public function title(): string
    {
        $count = count($this->comments);

        return $count === 1 ? 'New comment on a post' : "{$count} new comments on a post";
    }

    public function body(): string
    {
        return "On \"{$this->excerpt}\"";
    }

    public function url(): string
    {
        return route('posts.show', $this->postId, absolute: false);
    }

    protected function inApp(): bool
    {
        return false;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->baseMail()->line($this->body().':');

        foreach ($this->comments as $comment) {
            $mail->line("**{$comment['author']}:** {$comment['body']}");
        }

        return $mail->action('View comments', url($this->url()));
    }
}
