<?php

/*
|--------------------------------------------------------------------------
| Agent mode (Assistant)
|--------------------------------------------------------------------------
|
| docs/PLAN.md, "AI captions and Agent mode". The agent runs on the queue
| (App\Jobs\RunAgent), never in an HTTP request. It only creates drafts
| waiting for approval: there is no publish or schedule tool.
|
| The hard daily cap (10 agent posts per workspace) is a code constant,
| App\Services\Agent\AgentLimits::MAX_POSTS_PER_DAY; a workspace can only
| lower it (agent_daily_cap). Whether a plan has the agent and its token
| budget per run are in config/plans.php (`agent`).
|
| driver: "fake" = App\Services\Agent\FakeAgentDriver (deterministic, no
| network; tests, e2e, local); "sdk" = laravel/ai with tool calling.
|
*/

return [
    'driver' => env('AGENT_DRIVER', env('AI_DRIVER', 'fake')),

    // Kill switch for the whole system: no new runs, running runs stop at
    // their next tool call, agent posts are not approved or dispatched.
    'global_disable' => (bool) env('AGENT_GLOBAL_DISABLE', false),

    // Tool calls per run; the run ends (completed) when reached. 10 posts
    // need about 25 (caption + draft each, plus the reads).
    'max_steps' => (int) env('AGENT_MAX_STEPS', 30),

    // Fallback token budget per run when the plan doesn't set one.
    'token_budget' => 40000,

    // The job's timeout; stale credit reservations of runs are refunded
    // only after this (plus 5 minutes).
    'max_run_minutes' => (int) env('AGENT_MAX_RUN_MINUTES', 15),

    // Agent posts per channel per day (the platform's own 24h limit applies
    // too; the smaller one wins).
    'per_channel_daily_cap' => 3,

    // Anomaly guard: the run is paused and admins alerted when it tries to
    // make more than requested_posts + extra_posts drafts, the same content
    // (similarity >= similarity) more than max_similar times, or two drafts
    // for one channel at the same suggested time.
    'anomaly' => [
        'extra_posts' => 2,
        'similarity' => 0.9,
        'max_similar' => 2,
    ],

    // Answer size per model step (sdk driver).
    'max_output_tokens' => 1500,

    // agent_steps input / output older than this are cleared by agent:prune.
    'prune_days' => 90,

    // How often the run page polls for progress.
    'poll_seconds' => 3,

    'limits' => [
        'goal' => 500,
    ],
];
