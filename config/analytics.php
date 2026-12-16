<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Insights: best time to post + content type comparison
    |--------------------------------------------------------------------------
    |
    | App\Services\Analytics\PostInsights. Always the last `days` local days,
    | and only each post's 7d snapshot, so every post is compared at the same
    | age (independent of the dashboard's KPI range).
    |
    */

    'insights' => [
        'days' => 90,

        // A heatmap cell with fewer posts shows "not enough data" (no colour).
        'min_posts' => (int) env('ANALYTICS_MIN_POSTS', 3),

        // A cell needs at least this many posts to be listed as a best time.
        'best_min_posts' => (int) env('ANALYTICS_BEST_MIN_POSTS', 5),

        // k of the shrinkage score that ranks best times: a cell's rate is
        // pulled toward the overall rate as if it had k extra average posts.
        'prior_posts' => (int) env('ANALYTICS_PRIOR_POSTS', 15),

        // How many best times to list (and to suggest as queue slots).
        'best_times' => 3,
    ],

];
