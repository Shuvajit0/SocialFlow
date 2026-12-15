<?php

namespace App\Models;

use App\Enums\ApprovalAction;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One entry of a post's approval history (submitted / approved / rejected).
 * Rows are only ever added, never changed.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $post_id
 * @property int|null $user_id
 * @property ApprovalAction $action
 * @property string|null $comment
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['post_id', 'user_id', 'action', 'comment'])]
class Approval extends Model
{
    use BelongsToWorkspace;

    protected function casts(): array
    {
        return [
            'action' => ApprovalAction::class,
        ];
    }

    /**
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
