<?php

namespace App\Services\Notifications;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * What the bell shows: unread count and the latest few notifications, from
 * every workspace the user belongs to.
 *
 * Notifications belong to a user, not a workspace, so these queries are
 * scoped by notifiable (the user), not by the current workspace: the bell
 * deliberately lists all workspaces. Rows for workspaces the user left are
 * deleted on removal (NotificationCleanup).
 */
class NotificationSummary
{
    public const RECENT = 8;

    /**
     * @return array{unread: int, recent: array<int, array<string, mixed>>}
     */
    public function for(User $user): array
    {
        return [
            'unread' => $user->unreadNotifications()->count(),
            'recent' => $user->notifications()
                ->latest()
                ->limit(self::RECENT)
                ->get()
                ->map(fn (DatabaseNotification $n) => self::present($n))
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(DatabaseNotification $n): array
    {
        $data = $n->data;

        return [
            'id' => $n->id,
            'type' => $data['type'] ?? null,
            'title' => $data['title'] ?? '',
            'body' => $data['body'] ?? '',
            'workspace_id' => $data['workspace_id'] ?? null,
            'workspace_name' => $data['workspace_name'] ?? '',
            'read' => $n->read_at !== null,
            'created_at' => $n->created_at?->toIso8601String(),
        ];
    }
}
