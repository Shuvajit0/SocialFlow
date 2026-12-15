<?php

namespace App\Services\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Removes notifications that point into a workspace the user can no longer
 * open (uses the indexed notifications.workspace_id column).
 */
final class NotificationCleanup
{
    public static function forMember(int $workspaceId, User $user): int
    {
        return DB::table('notifications')
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->where('workspace_id', $workspaceId)
            ->delete();
    }

    public static function forWorkspace(int $workspaceId): int
    {
        return DB::table('notifications')->where('workspace_id', $workspaceId)->delete();
    }
}
