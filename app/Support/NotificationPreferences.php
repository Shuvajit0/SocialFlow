<?php

namespace App\Support;

use App\Enums\NotificationType;
use App\Models\User;

/**
 * Per-user email preferences, stored in `users.notification_preferences` as
 * {"email": {"post_commented": true, ...}}. Missing keys use the type's default.
 */
final class NotificationPreferences
{
    public static function wantsEmail(User $user, NotificationType $type): bool
    {
        // Not on the preferences page (e.g. billing): always the default.
        if (! $type->configurable()) {
            return $type->defaultEmail();
        }

        $email = (array) (($user->notification_preferences ?? [])['email'] ?? []);

        return array_key_exists($type->value, $email) ? (bool) $email[$type->value] : $type->defaultEmail();
    }

    /**
     * @return array<string, bool>
     */
    public static function emailFor(User $user): array
    {
        $result = [];

        foreach (NotificationType::cases() as $type) {
            $result[$type->value] = self::wantsEmail($user, $type);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $email
     */
    public static function saveEmail(User $user, array $email): void
    {
        $clean = [];

        foreach (NotificationType::configurableCases() as $type) {
            $clean[$type->value] = (bool) ($email[$type->value] ?? false);
        }

        $user->forceFill([
            'notification_preferences' => [...($user->notification_preferences ?? []), 'email' => $clean],
        ])->save();
    }
}
