<?php

namespace App\Services\Ai;

use App\Services\Ai\Data\AiPrompt;
use App\Services\Ai\Data\AiRequest;
use App\Services\Ai\Data\AiResult;
use RuntimeException;

/**
 * AI_DRIVER=fake: deterministic answers, no network (tests, e2e, local dev
 * without keys). Token usage is estimated from the text so credits move.
 * Shorten and variants return the text unshortened on purpose: the assistant's
 * fitting step must bring it inside the platform limit.
 */
class FakeAiWriter implements AiWriter
{
    public const MODEL = 'fake-writer-1';

    public function write(AiPrompt $prompt): AiResult
    {
        if (config('assistant.fake.fail')) {
            throw new RuntimeException('Fake AI provider is unavailable.');
        }

        $request = $prompt->request;
        $text = trim($request->text);
        $brief = trim($request->brief);

        $suggestions = match ($request->action) {
            AiRequest::CAPTION => [
                "{$brief} ✨",
                "Big news: {$brief}! 🎉",
                "{$brief}. Tell us what you think below 👇",
            ],
            AiRequest::REWRITE => $this->rewrite($text, (string) $request->tone),
            AiRequest::SHORTEN => [$text],
            AiRequest::HASHTAGS => $this->hashtags($text !== '' ? $text : $brief),
            AiRequest::TRANSLATE => ["[{$request->language}] {$text}"],
            default => [],
        };

        $variants = [];

        if ($request->action === AiRequest::VARIANTS) {
            foreach ($request->channels as $channel) {
                $variants[$channel->id] = "{$text} #{$channel->provider}";
            }
        }

        $output = (string) json_encode([$suggestions, $variants], JSON_UNESCAPED_UNICODE);

        return new AiResult(
            suggestions: $suggestions,
            variants: $variants,
            inputTokens: (int) ceil(strlen($prompt->instructions.$prompt->prompt) / 4),
            outputTokens: (int) ceil(strlen($output) / 4),
            provider: 'fake',
            model: self::MODEL,
        );
    }

    /**
     * @return array<int, string>
     */
    protected function rewrite(string $text, string $tone): array
    {
        return match ($tone) {
            'professional' => ["We are pleased to share: {$text}", "Announcement: {$text}"],
            'casual' => ["So, {$text}", "Quick one: {$text}"],
            'witty' => ["{$text} (Yes, really.) 😏", "Plot twist: {$text}"],
            default => ["Hey friends! {$text} 😊", "Good news, everyone: {$text}"],
        };
    }

    /**
     * @return array<int, string>
     */
    protected function hashtags(string $text): array
    {
        preg_match_all('/[\p{L}\p{M}][\p{L}\p{M}\p{N}]{3,}/u', $text, $matches);

        $tags = [];

        foreach ($matches[0] as $word) {
            $tag = '#'.mb_convert_case($word, MB_CASE_TITLE);
            $tags[mb_strtolower($tag)] = $tag;
        }

        return array_slice(array_values($tags), 0, 8) ?: ['#SocialFlow'];
    }
}
