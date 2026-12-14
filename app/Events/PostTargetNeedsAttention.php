<?php

namespace App\Events;

use App\Models\PostTarget;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A publish ended in the `unknown` state: the platform may or may not have
 * the post, so the user is asked to check. Notification listeners are added later.
 */
class PostTargetNeedsAttention
{
    use Dispatchable;

    public function __construct(public PostTarget $target, public string $reason) {}
}
