<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A post that shows the brand's style on one channel (docs/PLAN.md, "Brand
 * examples"). auto = picked by engagement rate (refreshed weekly), pinned =
 * kept by the user through refreshes, manual = pasted by the user.
 * The text is a snapshot: the platform post may be deleted later.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $channel_id
 * @property int|null $post_target_id
 * @property string $content_snapshot
 * @property float|null $engagement_rate
 * @property string $source
 * @property bool $excluded
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BrandExample extends Model
{
    use BelongsToWorkspace;

    public const SOURCE_AUTO = 'auto';

    public const SOURCE_PINNED = 'pinned';

    public const SOURCE_MANUAL = 'manual';

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return [
            'engagement_rate' => 'float',
            'excluded' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /**
     * @return BelongsTo<PostTarget, $this>
     */
    public function postTarget(): BelongsTo
    {
        return $this->belongsTo(PostTarget::class);
    }
}
