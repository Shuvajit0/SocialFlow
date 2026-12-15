<?php

namespace App\Events;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A post was sent for approval (new, edited or re-submitted).
 * Fired after the transaction commits; notification listeners come later.
 */
class PostSubmittedForApproval
{
    use Dispatchable;

    public function __construct(public Post $post, public User $submittedBy) {}
}
