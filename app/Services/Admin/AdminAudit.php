<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\Post;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * The only writer of admin_audit_logs. Every admin action calls record() in
 * the same transaction as its effect, so there is never an effect without
 * its row (or a row for an action that rolled back).
 */
class AdminAudit
{
    public function __construct(protected Request $request) {}

    /**
     * @param  array<string, mixed>  $metadata  ids and settings only: never content, tokens or request bodies
     */
    public function record(User $admin, string $action, ?Model $subject, string $reason, array $metadata = []): AdminAuditLog
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new InvalidArgumentException('An admin action needs a reason.');
        }

        return AdminAuditLog::create([
            'admin_id' => $admin->id,
            'admin_email' => $admin->email,
            'action' => $action,
            'subject_type' => $subject === null ? null : self::subjectType($subject),
            'subject_id' => $subject?->getKey(),
            'subject_label' => $subject === null ? null : self::subjectLabel($subject),
            'reason' => mb_substr($reason, 0, (int) config('admin.reason_max', 1000)),
            'metadata' => $metadata === [] ? null : $metadata,
            'ip' => $this->request->ip(),
            'user_agent' => mb_substr((string) $this->request->userAgent(), 0, 255) ?: null,
        ]);
    }

    public static function subjectType(Model $subject): string
    {
        return match (true) {
            $subject instanceof User => 'user',
            $subject instanceof Workspace => 'workspace',
            $subject instanceof Post => 'post',
            default => class_basename($subject),
        };
    }

    protected static function subjectLabel(Model $subject): ?string
    {
        return match (true) {
            $subject instanceof User => $subject->email,
            $subject instanceof Workspace => $subject->name,
            $subject instanceof Post => 'Post #'.$subject->getKey().' (workspace '.$subject->workspace_id.')',
            default => null,
        };
    }
}
