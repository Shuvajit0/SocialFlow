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
| counting members of any role except client, plus pending invitations of
| those roles. null = unlimited.
|
| max_clients: client (guest) members plus pending client invitations. Clients
| never use a seat. null = unlimited.
|
*/

return [
    'default' => 'free',

    'plans' => [
        'free' => [
            'max_members' => 1,
            'max_clients' => 1,
        ],
        'starter' => [
            'max_members' => 5,
            'max_clients' => 3,
        ],
        'pro' => [
            'max_members' => 15,
            'max_clients' => 10,
        ],
        'agency' => [
            'max_members' => null,
            'max_clients' => null,
        ],
    ],
];
