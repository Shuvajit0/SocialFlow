<?php

namespace App\Enums;

enum PostStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Scheduled = 'scheduled';
    case Publishing = 'publishing';
    case Published = 'published';
    case PartiallyPublished = 'partially_published';
    case Failed = 'failed';

    /**
     * Media on such a post is kept for good (docs/PLAN.md, "Unused media cleanup").
     *
     * @return array<int, self>
     */
    public static function keepingMediaForever(): array
    {
        return [self::Published, self::PartiallyPublished];
    }

    /**
     * Media on such a post is kept while the post stays in this status; it
     * gets an expiry again if the post goes back to draft or is deleted.
     *
     * @return array<int, self>
     */
    public static function holdingMedia(): array
    {
        return [self::Scheduled, self::Publishing];
    }

    /**
     * Statuses the composer may still change. Once publishing has started
     * (publishing, published, partially published) a post is read-only.
     * `failed` stays editable: nothing reached the platform, the user can fix
     * and reschedule it.
     *
     * @return array<int, self>
     */
    public static function editable(): array
    {
        return [self::Draft, self::PendingApproval, self::Approved, self::Scheduled, self::Failed];
    }

    public function isEditable(): bool
    {
        return in_array($this, self::editable(), true);
    }
}
