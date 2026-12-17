<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One super-admin action (docs/PLAN.md, "Super-admin panel"): who did what to
 * whom, why, from where and when. Append-only: rows are written by
 * App\Services\Admin\AdminAudit and never updated or deleted. Not
 * workspace-scoped: the panel works across every tenant.
 *
 * `metadata` never holds post content, tokens or request bodies.
 *
 * @property int $id
 * @property int|null $admin_id
 * @property string $admin_email
 * @property string $action
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $subject_label
 * @property string $reason
 * @property array<string, mixed>|null $metadata
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
class AdminAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The admin audit log is append-only.'));
        static::deleting(fn () => throw new LogicException('The admin audit log is append-only.'));
    }

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
