<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * A user's "download your data" zip (BuildDataExport). Not workspace-scoped:
 * it belongs to the user and spans their workspaces.
 *
 * @property int $id
 * @property int $user_id
 * @property string $uuid
 * @property string $status pending | ready | failed
 * @property string|null $disk
 * @property string|null $path
 * @property int|null $size
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DataExport extends Model
{
    public const PENDING = 'pending';

    public const READY = 'ready';

    public const FAILED = 'failed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'size' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relative signed link (the bell opens relative URLs only); the route also
     * checks that the signed-in user owns the export.
     */
    public static function downloadUrl(int $id, DateTimeInterface $expiresAt): string
    {
        return URL::temporarySignedRoute('data-export.download', $expiresAt, ['export' => $id], absolute: false);
    }
}
