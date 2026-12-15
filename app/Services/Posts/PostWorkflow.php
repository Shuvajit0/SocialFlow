<?php

namespace App\Services\Posts;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\User;

/**
 * Decides the status a composer action leads to.
 *
 * Today: draft -> draft, schedule / publish now -> scheduled. The approval
 * workflow (roadmap step 5) plugs in here: when the workspace requires
 * approval for this user / these channels, return PendingApproval instead of
 * Scheduled, and let the approver move it on.
 */
class PostWorkflow
{
    public const ACTION_DRAFT = 'draft';

    public const ACTION_SCHEDULE = 'schedule';

    public const ACTION_PUBLISH_NOW = 'publish_now';

    /** Schedule at each channel's next free queue slot (QueueScheduler). */
    public const ACTION_QUEUE = 'queue';

    /** @var array<int, string> */
    public const ACTIONS = [self::ACTION_DRAFT, self::ACTION_SCHEDULE, self::ACTION_PUBLISH_NOW, self::ACTION_QUEUE];

    public function statusFor(string $action, Post $post, User $user): PostStatus
    {
        return match ($action) {
            self::ACTION_DRAFT => PostStatus::Draft,
            // Approval gate goes here (PostStatus::PendingApproval).
            self::ACTION_SCHEDULE, self::ACTION_PUBLISH_NOW, self::ACTION_QUEUE => PostStatus::Scheduled,
        };
    }
}
