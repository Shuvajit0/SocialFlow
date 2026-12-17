<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Storage disk
    |--------------------------------------------------------------------------
    |
    | Disk (config/filesystems.php) new uploads are written to. Dev/test use
    | "local"; production sets MEDIA_DISK=r2 (Cloudflare R2 via the S3 driver).
    | Every media row stores its own disk, so changing this never breaks old rows.
    |
    */

    'disk' => env('MEDIA_DISK', 'local'),

    'queue' => 'media',

    /*
    |--------------------------------------------------------------------------
    | Unused media retention (docs/PLAN.md, "Unused media cleanup")
    |--------------------------------------------------------------------------
    |
    | Days an unused upload (or one only on drafts) is kept, per workspace plan.
    |
    */

    'retention_days' => [
        'free' => 7,
        'starter' => 30,
        'pro' => 30,
        'agency' => 30,
    ],

    // Used for plans that are not listed above.
    'default_retention_days' => 30,

    // MediaExpiringSoon is dispatched this many days before deletion.
    'warn_before_days' => 2,

    /*
    |--------------------------------------------------------------------------
    | Upload limits
    |--------------------------------------------------------------------------
    */

    'types' => [
        'image' => [
            'mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
            'max_kb' => 10 * 1024,
        ],
        'video' => [
            'mimes' => ['video/mp4', 'video/quicktime', 'video/webm'],
            'max_kb' => 500 * 1024,
        ],
    ],

    // Images larger than this (width * height) are never decoded.
    'max_pixels' => (int) env('MEDIA_MAX_PIXELS', 50_000_000),

    /*
    |--------------------------------------------------------------------------
    | Variants (preview only; publishing always uses the original file)
    |--------------------------------------------------------------------------
    */

    'image_variants' => [
        'thumb' => 400,
        'large' => 2048,
    ],

    'webp_quality' => 80,

    'ffmpeg' => [
        'ffmpeg_binary' => env('FFMPEG_BINARY', 'ffmpeg'),
        'ffprobe_binary' => env('FFPROBE_BINARY', 'ffprobe'),
        'timeout' => (int) env('FFMPEG_TIMEOUT', 60),
        'thumbnail_width' => 400,
    ],

    /*
    | Channel avatars (App\Services\Media\AvatarFetcher): downloaded from
    | the platform once on connect and weekly, re-encoded and served by us, so
    | the CSP never allows a social CDN. Only https, public IPs, images.
    */
    'avatars' => [
        'max_bytes' => 2 * 1024 * 1024,
        'timeout' => 5,
        'max_redirects' => 2,
        'size' => 256,
        'mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
    ],

    // PublishToChannel releases the job for this many seconds while media is still processing.
    'not_ready_release_delay' => 60,

];
