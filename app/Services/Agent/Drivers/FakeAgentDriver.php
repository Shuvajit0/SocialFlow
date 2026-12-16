<?php

namespace App\Services\Agent\Drivers;

use App\Models\AgentRun;
use App\Services\Agent\ToolBox;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * AGENT_DRIVER=fake: a deterministic agent with no network (tests, e2e,
 * local dev). It reads the brand, analytics and calendar, then writes
 * exactly run.requested_posts drafts (round-robin over channels that need
 * no media, one per day from tomorrow) and asks for approval. The goal is
 * only passed on as brief text; it is never parsed.
 * Each step reports a fixed token usage, as a model would.
 */
class FakeAgentDriver implements AgentDriver
{
    public const STEP_INPUT_TOKENS = 300;

    public const STEP_OUTPUT_TOKENS = 60;

    /** Distinct angles, so drafts don't look like copies. */
    protected const ANGLES = [
        'Big news for everyone who loves good food: %s',
        'Behind the scenes with our team, getting ready for %s',
        'Quick question for you: what would you pick first from %s?',
        'Three reasons our regulars keep coming back, all about %s',
        'Save the date and bring a friend along to enjoy %s',
        'A small thank-you to our community, inspired by %s',
        'Fresh from the kitchen this morning, a first look at %s',
        'Customer favourite spotlight, as voted by you: %s',
        'Last call this week, do not miss out on %s',
        'Weekend plans sorted, here is our tip for you: %s',
    ];

    public function run(AgentRun $run, ToolBox $box): void
    {
        $call = function (string $tool, array $input = []) use ($box): ?array {
            if ($box->stopped()) {
                return null;
            }

            $box->addUsage(self::STEP_INPUT_TOKENS, self::STEP_OUTPUT_TOKENS);

            return $box->stopped() ? null : $box->call($tool, $input);
        };

        $profile = $call('get_brand_profile') ?? [];
        $channels = array_values(array_filter((array) ($profile['channels'] ?? []), fn ($c) => is_array($c) && empty($c['needs_media'])));

        if ($channels === []) {
            return;
        }

        $call('get_analytics', ['days' => 30]);
        $call('list_scheduled_posts');
        $best = $call('get_best_times', ['channel_id' => $channels[0]['id']]) ?? [];
        $hour = (int) substr((string) ($best['slots'][0]['time'] ?? '10:00'), 0, 2);

        $topic = Str::limit(trim(preg_replace('/\s+/u', ' ', $run->goal) ?? ''), 80, '');
        $timezone = $run->user?->timezone ?: 'UTC';
        $tomorrow = CarbonImmutable::now($timezone)->startOfDay()->addDay();
        $postIds = [];

        for ($i = 0; $i < $run->requested_posts; $i++) {
            $channel = $channels[$i % count($channels)];
            $brief = sprintf(self::ANGLES[$i % count(self::ANGLES)], $topic);

            $caption = $call('generate_caption', ['brief' => $brief, 'channel_id' => $channel['id']]);

            if ($caption === null) {
                break;
            }

            $draft = $call('create_draft_post', [
                'content' => (string) ($caption['suggestions'][0] ?? $brief),
                'channel_ids' => [$channel['id']],
                'suggested_at' => $tomorrow->addDays($i)->setTime($hour, 0)->toIso8601String(),
            ]);

            if (isset($draft['post_id'])) {
                $postIds[] = $draft['post_id'];
            }
        }

        if ($postIds !== []) {
            $call('request_approval', ['post_ids' => $postIds]);
        }
    }
}
