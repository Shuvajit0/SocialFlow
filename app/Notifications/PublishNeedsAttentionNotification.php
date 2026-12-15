<?php

namespace App\Notifications;

use App\Enums\NotificationType;

/**
 * Publishing failed, partially failed, or ended `unknown` (the platform may or
 * may not have the post: the user is asked to check).
 */
class PublishNeedsAttentionNotification extends WorkspaceNotification
{
    public const FAILED = 'failed';

    public const PARTIALLY_PUBLISHED = 'partially_published';

    public const UNKNOWN = 'unknown';

    public function __construct(
        int $workspaceId,
        string $workspaceName,
        public int $postId,
        public string $excerpt,
        public string $outcome,
        public ?string $detail = null,
    ) {
        parent::__construct($workspaceId, $workspaceName);
    }

    public function type(): NotificationType
    {
        return NotificationType::PublishFailed;
    }

    public function title(): string
    {
        return match ($this->outcome) {
            self::PARTIALLY_PUBLISHED => 'A post was only partly published',
            self::UNKNOWN => 'Check whether a post was published',
            default => 'A post failed to publish',
        };
    }

    public function body(): string
    {
        $body = match ($this->outcome) {
            self::PARTIALLY_PUBLISHED => "\"{$this->excerpt}\" was published on some channels but failed on others.",
            self::UNKNOWN => "We couldn't confirm whether \"{$this->excerpt}\" reached {$this->detail}. Please check the channel before retrying.",
            default => "\"{$this->excerpt}\" could not be published.",
        };

        return $this->outcome !== self::UNKNOWN && filled($this->detail) ? $body.' '.$this->detail : $body;
    }

    public function url(): string
    {
        return route('posts.show', $this->postId, absolute: false);
    }

    public function actionText(): string
    {
        return 'View post';
    }
}
