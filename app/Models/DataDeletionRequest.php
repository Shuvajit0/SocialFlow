<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A platform's data deletion request (Meta's callback). The platform user ID
 * is only kept as a keyed hash; the confirmation code is shown on the public
 * status page.
 *
 * @property int $id
 * @property string $provider
 * @property string $provider_user_hash
 * @property string $confirmation_code
 * @property string $status pending | completed
 * @property int $channels_deleted
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DataDeletionRequest extends Model
{
    public const PENDING = 'pending';

    public const COMPLETED = 'completed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'channels_deleted' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public static function hashUserId(string $provider, string $userId): string
    {
        return hash_hmac('sha256', $provider.':'.$userId, (string) config('app.key'));
    }
}
