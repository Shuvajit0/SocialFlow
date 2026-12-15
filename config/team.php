<?php

return [
    /*
    | Anti-spam limits on invitation emails (separate from plan seats).
    */
    'invites' => [
        'per_workspace_per_hour' => (int) env('TEAM_INVITES_PER_WORKSPACE_PER_HOUR', 20),
        'per_user_per_day' => (int) env('TEAM_INVITES_PER_USER_PER_DAY', 50),
    ],
];
