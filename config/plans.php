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
| metrics: how often analytics are read from the platforms (docs/PLAN.md,
| "Analytics dashboard"). post_checkpoints are the snapshots taken after a
| post is published (1h, 24h, 7d); channel_sync_every_days is how often
| followers are read (null = never). The platform_* keys override them per
| platform: X charges for API reads, so smaller plans read it less often.
|
| reports: scheduled = the weekly / monthly report email (CSV and PDF export
| are on every plan); powered_by = a small "Made with SocialFlow" link in the
| PDF footer.
|
*/

return [
    'default' => 'free',

    'plans' => [
        'free' => [
            'max_members' => 1,
            'max_clients' => 1,
            'metrics' => [
                'post_checkpoints' => ['24h', '7d'],
                'platform_post_checkpoints' => ['x' => ['7d']],
                'channel_sync_every_days' => 1,
                'platform_channel_sync_every_days' => ['x' => 7],
            ],
            'reports' => [
                'scheduled' => false,
                'powered_by' => true,
            ],
        ],
        'starter' => [
            'max_members' => 5,
            'max_clients' => 3,
            'metrics' => [
                'post_checkpoints' => ['1h', '24h', '7d'],
                'platform_post_checkpoints' => ['x' => ['7d']],
                'channel_sync_every_days' => 1,
                'platform_channel_sync_every_days' => ['x' => 7],
            ],
            'reports' => [
                'scheduled' => false,
                'powered_by' => false,
            ],
        ],
        'pro' => [
            'max_members' => 15,
            'max_clients' => 10,
            'metrics' => [
                'post_checkpoints' => ['1h', '24h', '7d'],
                'platform_post_checkpoints' => ['x' => ['24h', '7d']],
                'channel_sync_every_days' => 1,
                'platform_channel_sync_every_days' => ['x' => 3],
            ],
            'reports' => [
                'scheduled' => true,
                'powered_by' => false,
            ],
        ],
        'agency' => [
            'max_members' => null,
            'max_clients' => null,
            'metrics' => [
                'post_checkpoints' => ['1h', '24h', '7d'],
                'platform_post_checkpoints' => ['x' => ['24h', '7d']],
                'channel_sync_every_days' => 1,
                'platform_channel_sync_every_days' => ['x' => 1],
            ],
            'reports' => [
                'scheduled' => true,
                'powered_by' => false,
            ],
        ],
    ],
];
