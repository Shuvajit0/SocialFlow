<?php

namespace App\Services\Agent;

use App\Models\AgentRun;
use App\Models\Post;
use App\Models\PostTarget;
use Carbon\CarbonImmutable;

/**
 * Signs that a run has gone wrong (docs/PLAN.md, "Kill switch ar hard
 * limit"). Checked before every draft, under the workspace lock; a hit
 * pauses the run and alerts admins:
 *
 * - too_many: more drafts than requested_posts + extra_posts;
 * - duplicate: the same (or nearly the same) text more than max_similar times;
 * - same_slot: a second draft for one channel at the same suggested time.
 */
class AgentAnomalyDetector
{
    public const TOO_MANY = 'too_many';

    public const DUPLICATE = 'duplicate';

    public const SAME_SLOT = 'same_slot';

    /**
     * @param  array<int, int>  $channelIds
     * @return string|null the rule that was hit
     */
    public function check(AgentRun $run, string $content, array $channelIds, ?CarbonImmutable $suggestedAt): ?string
    {
        $drafts = Post::query()->where('agent_run_id', $run->id)->get(['id', 'content', 'scheduled_at']);

        $extra = max(0, (int) config('agent.anomaly.extra_posts', 2));

        if ($drafts->count() >= $run->requested_posts + $extra) {
            return self::TOO_MANY;
        }

        $threshold = (float) config('agent.anomaly.similarity', 0.9);
        $maxSimilar = max(1, (int) config('agent.anomaly.max_similar', 2));
        $normalized = self::normalize($content);
        $similar = $drafts->filter(fn (Post $p) => self::similarity($normalized, self::normalize($p->content)) >= $threshold)->count();

        if ($similar >= $maxSimilar) {
            return self::DUPLICATE;
        }

        if ($suggestedAt !== null) {
            $minute = $suggestedAt->utc()->startOfMinute();
            $sameTime = $drafts->filter(fn (Post $p) => $p->scheduled_at !== null && $p->scheduled_at->utc()->startOfMinute()->equalTo($minute))
                ->pluck('id');

            if ($sameTime->isNotEmpty() && PostTarget::query()->whereIn('post_id', $sameTime)->whereIn('channel_id', $channelIds)->exists()) {
                return self::SAME_SLOT;
            }
        }

        return null;
    }

    public static function describe(string $rule): string
    {
        return match ($rule) {
            self::TOO_MANY => 'The agent tried to create more drafts than were asked for.',
            self::DUPLICATE => 'The agent kept writing the same post.',
            self::SAME_SLOT => 'The agent suggested two posts for the same channel at the same time.',
            default => 'The agent did something unexpected.',
        };
    }

    /**
     * Lowercase letters and digits only (any script): URLs, punctuation,
     * emoji and whitespace removed.
     */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = (string) preg_replace('~https?://\S+|www\.\S+~u', '', $text);

        return (string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', $text);
    }

    /**
     * 0..1, 1 = identical (Levenshtein over code points, first 500).
     */
    public static function similarity(string $a, string $b): float
    {
        if ($a === $b) {
            return 1.0;
        }

        if ($a === '' || $b === '') {
            return 0.0;
        }

        $a = self::codePoints($a);
        $b = self::codePoints($b);
        $max = max(count($a), count($b));

        return 1 - self::levenshtein($a, $b) / $max;
    }

    /**
     * @return array<int, string>
     */
    protected static function codePoints(string $text): array
    {
        return array_slice(mb_str_split($text), 0, 500);
    }

    /**
     * @param  array<int, string>  $a
     * @param  array<int, string>  $b
     */
    protected static function levenshtein(array $a, array $b): int
    {
        $previous = range(0, count($b));

        foreach ($a as $i => $charA) {
            $current = [$i + 1];

            foreach ($b as $j => $charB) {
                $current[$j + 1] = min(
                    $previous[$j + 1] + 1,
                    $current[$j] + 1,
                    $previous[$j] + ($charA === $charB ? 0 : 1),
                );
            }

            $previous = $current;
        }

        return $previous[count($b)];
    }
}
