<?php

namespace Tests\Support;

use App\Models\AgentRun;
use App\Services\Agent\Drivers\AgentDriver;
use App\Services\Agent\ToolBox;
use Closure;

/**
 * Test agent: plays a fixed list of tool calls through the run's ToolBox,
 * as a model would. A step is [tool, input] or a Closure(ToolBox, AgentRun).
 * Each tool step reports $inputTokens / $outputTokens of model usage first.
 * With $ignoreStop the script keeps calling after the box has stopped
 * (to prove the box refuses).
 */
class ScriptedAgentDriver implements AgentDriver
{
    /** @var array<int, array<string, mixed>> */
    public array $results = [];

    public ?ToolBox $box = null;

    /**
     * @param  array<int, array{0: string, 1?: array<string, mixed>}|Closure>  $script
     */
    public function __construct(
        public array $script,
        public int $inputTokens = 100,
        public int $outputTokens = 20,
        public bool $ignoreStop = false,
        public ?Closure $throw = null,
    ) {}

    public function run(AgentRun $run, ToolBox $box): void
    {
        $this->box = $box;

        foreach ($this->script as $step) {
            if ($box->stopped() && ! $this->ignoreStop) {
                break;
            }

            if ($step instanceof Closure) {
                $step($box, $run);

                continue;
            }

            $box->addUsage($this->inputTokens, $this->outputTokens);
            $this->results[] = $box->call($step[0], $step[1] ?? []);
        }

        if ($this->throw !== null) {
            ($this->throw)();
        }
    }

    /**
     * create_draft_post steps for the given texts on one channel, one day apart.
     *
     * @param  array<int, string>  $texts
     * @return array<int, array{0: string, 1: array<string, mixed>}>
     */
    public static function drafts(array $texts, int|array $channelIds, int $startDays = 1): array
    {
        $ids = (array) $channelIds;
        $steps = [];

        foreach (array_values($texts) as $i => $text) {
            $steps[] = ['create_draft_post', [
                'content' => $text,
                'channel_ids' => [$ids[$i % count($ids)]],
                'suggested_at' => now()->addDays($startDays + $i)->setTime(10, 0)->toIso8601String(),
            ]];
        }

        return $steps;
    }

    /**
     * Clearly different post texts.
     *
     * @return array<int, string>
     */
    public static function distinctTexts(int $count): array
    {
        $topics = [
            'Our new pumpkin soup is here, warm and creamy for cold evenings.',
            'Meet Rafi, the chef behind every winter special on the menu.',
            'Which dessert should we add next: gingerbread or hot chocolate cake?',
            'Saturday brunch now starts at nine, bring the whole family along.',
            'Thank you for 10,000 followers! Free tea for everyone on Friday.',
            'Behind the scenes: how we bake our sourdough bread every morning.',
            'Rainy day? Order online and get delivery in thirty minutes or less.',
            'Our winter salad bowl uses beets, oranges and roasted walnuts.',
            'Live music every Thursday night from eight, starting this week.',
            'Gift cards are back for the holidays, in three beautiful designs.',
            'Kids eat free on Sundays all through December with any main dish.',
            'Try the spicy ramen challenge and win a free meal for two people.',
        ];

        return array_slice($topics, 0, $count);
    }
}
