<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A workspace's AI credits for one UTC calendar month. Changed only through
 * App\Services\Ai\AiCredits (atomic conditional updates).
 *
 * @property int $id
 * @property int $workspace_id
 * @property Carbon $period_start
 * @property int $text_credits_limit
 * @property int $text_credits_used
 * @property int $text_credits_reserved
 * @property int $text_credits_bonus admin-granted credits for this month (included in the limit)
 * @property int $image_credits_limit
 * @property int $image_credits_used
 * @property int $image_credits_reserved
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AiCreditBalance extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'text_credits_limit' => 'integer',
            'text_credits_used' => 'integer',
            'text_credits_reserved' => 'integer',
            'text_credits_bonus' => 'integer',
            'image_credits_limit' => 'integer',
            'image_credits_used' => 'integer',
            'image_credits_reserved' => 'integer',
        ];
    }
}
