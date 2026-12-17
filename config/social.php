<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Social provider driver
    |--------------------------------------------------------------------------
    |
    | "fake": every platform is served by App\Services\Social\FakeProvider
    | (no network calls). "live": each platform uses the class registered in
    | `providers` below. Real providers are added at the very end (docs/PLAN.md).
    |
    */

    'driver' => env('SOCIAL_DRIVER', 'fake'),

    // Platform (App\Enums\SocialProvider value) => provider class, for the "live" driver.
    'providers' => [
        // 'facebook' => App\Services\Social\Providers\FacebookProvider::class,
    ],

    'fake' => [
        // Probability (0..1) of each failure on publish(). Rolled once per call,
        // cumulatively in this order. `token_expired` also applies to refreshToken().
        'failure_rates' => [
            'rate_limit' => (float) env('SOCIAL_FAKE_RATE_LIMIT_RATE', 0),
            'token_expired' => (float) env('SOCIAL_FAKE_TOKEN_EXPIRED_RATE', 0),
            'error' => (float) env('SOCIAL_FAKE_ERROR_RATE', 0),
            'timeout' => (float) env('SOCIAL_FAKE_TIMEOUT_RATE', 0),
        ],
        'rate_limit_retry_after' => 120,
        'token_ttl_days' => 60,
        'base_url' => env('SOCIAL_FAKE_BASE_URL', 'https://fake.socialflow.test'),
        // Fake engagement follows this audience's local time (evenings best),
        // and metrics:backfill-fake picks publish hours in it.
        'audience_timezone' => env('SOCIAL_FAKE_AUDIENCE_TIMEZONE', 'Asia/Dhaka'),
        // Avatar URL the fake platform returns on connect (null: initials).
        'avatar_url' => env('SOCIAL_FAKE_AVATAR_URL'),
    ],

    'publish' => [
        // A lock older than this is considered stale (worker crashed / timed out).
        'lock_timeout_minutes' => 10,
        // Must stay well below lock_timeout_minutes.
        'job_timeout' => 120,
        // Retries after the first attempt for errors where the post was certainly not published.
        'max_retries' => 3,
        // Backoff in seconds before retry 1, 2, 3.
        'backoff' => [60, 300, 1800],
        // Refresh tokens that expire within this many seconds before publishing.
        'token_refresh_margin' => 300,
        // Lock (seconds) around a channel's token refresh.
        'refresh_lock_seconds' => 30,
    ],

    'metrics' => [
        // Checkpoints due longer ago than this are skipped instead of synced
        // (so a config change or long outage doesn't mass-sync old posts).
        'grace_hours' => 48,
        // Backoff in seconds for errors other than rate limit / token expired.
        'backoff' => [60, 300, 1800],
        'max_retries' => 3,
    ],

];
