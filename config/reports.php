<?php

/*
|--------------------------------------------------------------------------
| Reports (docs/PLAN.md, "Analytics dashboard → Reports")
|--------------------------------------------------------------------------
|
| CSV export, the PDF report and the scheduled report email.
|
*/

return [

    // Queue of GenerateReportPdf and SendScheduledReport (Horizon supervisor).
    'queue' => env('REPORTS_QUEUE', 'reports'),

    // Signed download links (in-app notification, email) stay valid this long.
    'link_days' => 7,

    // reports:prune deletes report files and rows older than this.
    'keep_days' => 8,

    'pdf' => [
        /*
        | chrome:    the local headless Chrome / Chromium binary (dev, CI, tests,
        |            or a worker image with Chromium installed).
        | gotenberg: a Gotenberg 8 container (recommended in production), run
        |            with JavaScript off and only data: URIs allowed; see the
        |            flags in docs/PLAN.md, "Reports: production deploy".
        | fake:      tests only (returns a tiny PDF wrapping the HTML).
        */
        'driver' => env('REPORTS_PDF_DRIVER', 'chrome'),

        // Empty: the first of google-chrome, chromium, chromium-browser on PATH.
        'chrome_path' => env('REPORTS_CHROME_PATH'),

        'timeout' => (int) env('REPORTS_PDF_TIMEOUT', 90),

        'gotenberg_url' => env('GOTENBERG_URL', 'http://gotenberg:3000'),
    ],

    'schedule' => [
        // Local time (workspace owner's timezone) the scheduled report is sent.
        'send_hour' => 9,

        // A period whose send time is older than this is not sent any more
        // (turning the schedule on mid-week doesn't mail last week's report).
        'grace_hours' => 24,
    ],

    /*
    | Default first day of the week for weekly reports, from the workspace
    | owner's timezone (users have no locale). Exact zones first, then the
    | longest matching prefix, then `default`. Admins can change it.
    */
    'week_start' => [
        'default' => 'monday',

        'timezones' => [
            'Asia/Dhaka' => 'sunday',
            'Asia/Riyadh' => 'sunday',
            'Asia/Dubai' => 'monday',
            'Asia/Qatar' => 'sunday',
            'Asia/Kuwait' => 'sunday',
            'Asia/Bahrain' => 'sunday',
            'Asia/Muscat' => 'sunday',
            'Asia/Amman' => 'sunday',
            'Asia/Baghdad' => 'sunday',
            'Africa/Cairo' => 'sunday',
            'Asia/Jerusalem' => 'sunday',
            'Asia/Tehran' => 'saturday',
            'Asia/Kabul' => 'saturday',
            'Asia/Tokyo' => 'sunday',
            'Asia/Manila' => 'sunday',
            'Asia/Kolkata' => 'sunday',
            'Asia/Calcutta' => 'sunday',
            'Asia/Taipei' => 'sunday',
            'Asia/Hong_Kong' => 'sunday',
            'Asia/Jakarta' => 'sunday',
            'Asia/Bangkok' => 'sunday',
            'Asia/Seoul' => 'sunday',
            'Asia/Karachi' => 'monday',
            'America/' => 'sunday',
            'Europe/' => 'monday',
            'Africa/' => 'monday',
            'Asia/' => 'monday',
            'Australia/' => 'monday',
            'Pacific/' => 'monday',
        ],
    ],
];
