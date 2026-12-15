<?php

/*
|--------------------------------------------------------------------------
| Plan limits
|--------------------------------------------------------------------------
|
| Read through App\Services\Plans\PlanLimits only. A workspace whose `plan`
| is not listed here gets the `default` plan's limits.
|
| max_members: seats besides the workspace owner (workspaces.owner_id),
| counting members of any role plus pending invitations. null = unlimited.
|
*/

return [
    'default' => 'free',

    'plans' => [
        'free' => [
            'max_members' => 1,
        ],
        'starter' => [
            'max_members' => 5,
        ],
        'pro' => [
            'max_members' => 15,
        ],
        'agency' => [
            'max_members' => null,
        ],
    ],
];
