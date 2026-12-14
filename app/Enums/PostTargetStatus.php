<?php

namespace App\Enums;

enum PostTargetStatus: string
{
    /** Post not yet due. */
    case Pending = 'pending';
    /** A PublishToChannel job is queued (or released for a retry). */
    case Queued = 'queued';
    /** A worker holds the lock. */
    case Publishing = 'publishing';
    case Published = 'published';
    case Failed = 'failed';
    /** The API call may have succeeded; the user has to check the platform. */
    case Unknown = 'unknown';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Published, self::Failed], true);
    }
}
