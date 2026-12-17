<?php

/*
|--------------------------------------------------------------------------
| Super-admin panel (docs/PLAN.md, "Super-admin panel")
|--------------------------------------------------------------------------
|
| The internal /admin panel for the SocialFlow team, not for customers. A
| super admin is not a workspace role: only the verified users whose email
| is in SUPER_ADMIN_EMAILS (comma separated, case-insensitive) and who have
| confirmed two-factor authentication may open it, optionally only from the
| IPs / CIDR ranges in ADMIN_IP_ALLOWLIST. Everyone else gets a 404.
|
*/

return [

    'emails' => array_values(array_filter(array_map(
        fn (string $email) => mb_strtolower(trim($email)),
        explode(',', (string) env('SUPER_ADMIN_EMAILS', '')),
    ))),

    // Empty = any address.
    'ip_allowlist' => array_values(array_filter(array_map(
        fn (string $ip) => trim($ip),
        explode(',', (string) env('ADMIN_IP_ALLOWLIST', '')),
    ))),

    // Impersonation ends on its own after this many minutes.
    'impersonation_minutes' => (int) env('ADMIN_IMPERSONATION_MINUTES', 30),

    // On unsuspend, scheduled posts overdue by more than this go back to
    // draft instead of publishing late.
    'stale_after_hours' => (int) env('ADMIN_STALE_AFTER_HOURS', 6),

    // A reason is required for every admin action.
    'reason_min' => 5,
    'reason_max' => 1000,

];
