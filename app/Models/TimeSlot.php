<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\TimeSlotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A weekly queue slot of a channel: `day_of_week` (0 = Sunday) at `time`
 * ("HH:MM") wall-clock in `timezone`. See App\Services\Posts\QueueScheduler.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $channel_id
 * @property int $day_of_week
 * @property string $time
 * @property string $timezone
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Channel $channel
 */
#[Fillable(['channel_id', 'day_of_week', 'time', 'timezone'])]
class TimeSlot extends Model
{
    use BelongsToWorkspace;

    /** @use HasFactory<TimeSlotFactory> */
    use HasFactory;

    public const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }
}
