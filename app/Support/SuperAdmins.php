<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Who may open the super-admin panel (config/admin.php). Not a workspace
 * role: a verified user whose email is in SUPER_ADMIN_EMAILS and who has
 * confirmed two-factor authentication, from an allowed IP.
 */
class SuperAdmins
{
    public static function listed(?User $user): bool
    {
        return $user !== null
            && is_string($user->email)
            && in_array(mb_strtolower($user->email), (array) config('admin.emails', []), true);
    }

    /**
     * Listed, verified, 2FA confirmed and not suspended.
     */
    public static function is(?User $user): bool
    {
        return self::listed($user)
            && $user->email_verified_at !== null
            && $user->two_factor_confirmed_at !== null
            && $user->two_factor_secret !== null
            && ! $user->isSuspended();
    }

    public static function ipAllowed(Request $request): bool
    {
        $allow = (array) config('admin.ip_allowlist', []);

        return $allow === [] || IpUtils::checkIp((string) $request->ip(), $allow);
    }
}
