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
| ai: monthly AI credits (docs/PLAN.md, "Monthly AI credits"). 1 text credit
| = about 1,000 tokens (config/assistant.php); image credits are only in the
| data model until image generation ships. Unused credits don't carry over.
|
| agent: Agent mode (docs/PLAN.md, "Agent mode"). enabled = the plan has
| it; token_budget = tokens one run may use (model steps plus captions); the
| run reserves that many credits up front and gets the unused part back.
|
| max_channels: connected channels (any status). Connecting one more is
| refused at the limit. After a downgrade, channels beyond the limit are
| locked (computed, nothing is deleted): the owner's picks on the billing
| page (channels.keep_active) stay active first, then the oldest. Locked
| channels get no new posts, queue slots, agent drafts or metrics syncs;
| their scheduled posts fail with "Channel locked by plan", and the owner
| gets one Billing digest a day (channel_lock_digest_delay_minutes after the
| first failure). An upgrade unlocks them at once. null = unlimited.
|
| upgrade_url: where "Upgrade" links point: the billing page (only the
| billing owner can open it; others are asked to contact them). Prices and
| Stripe live in config/billing.php; a workspace's plan is set by
| App\Services\Billing\BillingSync.
|
*/

return [
    'default' => 'free',

    'upgrade_url' => env('PLANS_UPGRADE_URL', '/billing'),

    'channel_lock_digest_delay_minutes' => 60,

    'plans' => [
        'free' => [
            'max_channels' => 3,
            'agent' => [
                'enabled' => false,
                'token_budget' => 0,
            ],
            'ai' => [
                'text_credits' => 50,
                'image_credits' => 5,
            ],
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
            'max_channels' => 10,
            'agent' => [
                'enabled' => true,
                'token_budget' => 20000,
            ],
            'ai' => [
                'text_credits' => 500,
                'image_credits' => 30,
            ],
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
            'max_channels' => 25,
            'agent' => [
                'enabled' => true,
                'token_budget' => 40000,
            ],
            'ai' => [
                'text_credits' => 2000,
                'image_credits' => 150,
            ],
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
            'max_channels' => null,
            'agent' => [
                'enabled' => true,
                'token_budget' => 80000,
            ],
            'ai' => [
                'text_credits' => 10000,
                'image_credits' => 500,
            ],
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
