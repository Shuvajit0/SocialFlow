<?php

return [

    /*
    | How often the bell polls /notifications/summary when Reverb is not
    | configured (BROADCAST_CONNECTION != reverb).
    */
    'poll_seconds' => (int) env('NOTIFICATIONS_POLL_SECONDS', 60),

    /*
    | Comments on one post within this window are grouped into one email.
    */
    'comment_mail_window_minutes' => (int) env('NOTIFICATIONS_COMMENT_WINDOW', 10),

];
