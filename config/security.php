<?php

/*
|--------------------------------------------------------------------------
| Production hardening (docs/DEPLOY.md, "Security")
|--------------------------------------------------------------------------
|
| Read by App\Http\Middleware\SecurityHeaders and StagingGuard, and checked by
| `php artisan app:doctor`.
|
*/

$deployed = in_array(env('APP_ENV', 'production'), ['production', 'staging'], true);

return [

    // Redirect http to https and generate https URLs. On by default on
    // production / staging (behind Forge's Nginx + Let's Encrypt).
    'force_https' => (bool) env('APP_FORCE_HTTPS', $deployed),

    // Load balancer / proxy IPs whose X-Forwarded-* headers are trusted:
    // a comma separated list, "*" (every proxy, only when the app is reachable
    // through the proxy alone, e.g. Cloudflare in front of a firewalled
    // server) or empty (none; Forge without a load balancer).
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'hsts' => [
        // Sent only on https responses.
        'enabled' => (bool) env('HSTS_ENABLED', $deployed),
        'max_age' => (int) env('HSTS_MAX_AGE', 31536000),
        'include_subdomains' => (bool) env('HSTS_INCLUDE_SUBDOMAINS', true),
    ],

    'csp' => [
        'enabled' => (bool) env('CSP_ENABLED', true),
        // Report-Only: log violations in the browser console without blocking
        // (use for a first staging deploy, then switch off).
        'report_only' => (bool) env('CSP_REPORT_ONLY', false),
    ],

    // Staging only: keep search engines out and, optionally, everyone without
    // the shared password (App\Http\Middleware\StagingGuard).
    'noindex' => (bool) env('APP_NOINDEX', env('APP_ENV') === 'staging'),

    'basic_auth' => [
        'user' => env('STAGING_BASIC_AUTH_USER'),
        'password' => env('STAGING_BASIC_AUTH_PASSWORD'),
    ],

    // Paths that skip basic auth: machines that can't send the password
    // (uptime checks, Stripe and Meta callbacks). Everything else, links in
    // emails included, stays behind it; staging testers have the password.
    'basic_auth_except' => ['up', 'stripe/webhook', 'meta/data-deletion'],
];
