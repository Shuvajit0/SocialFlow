<?php

/*
|--------------------------------------------------------------------------
| Privacy: data export, account / workspace deletion, platform callbacks
|--------------------------------------------------------------------------
|
| docs/PLAN.md, "Deploy, privacy and data deletion".
|
*/

return [

    // "Download your data" links (and the zip) last this many days.
    'export_days' => 7,

    // Meta's data deletion callback (POST /meta/data-deletion): the Meta app
    // secret signs `signed_request` (HMAC-SHA256).
    'meta' => [
        'app_secret' => env('META_APP_SECRET'),
    ],
];
