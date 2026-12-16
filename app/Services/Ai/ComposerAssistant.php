<?php

namespace App\Services\Ai;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Ai\Data\AiPrompt;
use App\Services\Ai\Data\AiRequest;
use App\Services\Ai\Data\AiResult;
use App\Services\Ai\Exceptions\AiUnavailable;
use App\Services\Ai\Exceptions\InsufficientAiCredits;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs one composer AI action: build the prompt, reserve credits, call the
 * model, clean up and fit the answer to the platform limits, then charge the
 * real token cost. Any failure refunds the reservation.
 *
 * Returns suggestions only: nothing is written to posts. Prompts and answers
 * are never logged or stored (the log line on failure carries ids and the
 * exception class only).
 */
class ComposerAssistant
{
    public const MAX_SUGGESTIONS = 5;

    public const MAX_HASHTAGS = 15;

    public function __construct(
        protected AiCredits $credits,
        protected AiWriterManager $writers,
        protected PromptBuilder $prompts,
    ) {}

    /**
     * @return array{suggestions: array<int, string>, variants: array<int, array{channel_id: int, text: string}>}
     *
     * @throws InsufficientAiCredits
     * @throws AiUnavailable
     */
    public function run(Workspace $workspace, User $user, AiRequest $request): array
    {
        $prompt = $this->prompts->build($request);
        $model = config('assistant.driver') === 'sdk' ? (config('assistant.model') ?: null) : null;

        $entry = $this->credits->reserve(
            $workspace,
            $user,
            $request->action,
            $this->credits->estimate($prompt->instructions."\n".$prompt->prompt, $prompt->maxOutputTokens, $model),
        );

        try {
            [$output, $result] = $this->generatePrompt($prompt);
        } catch (Throwable $e) {
            $this->credits->refund($entry, class_basename($e));

            Log::warning('AI composer call failed', [
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'action' => $request->action,
                'exception' => $e::class,
            ]);

            throw new AiUnavailable;
        }

        $this->credits->charge($entry, $result->inputTokens, $result->outputTokens, $result->provider, $result->model);

        return $output;
    }

    /**
     * The model call and clean-up without credits: the agent's
     * generate_caption tool uses it (the run's reservation covers it).
     * Throws on provider failure or an empty answer.
     *
     * @return array{0: array{suggestions: array<int, string>, variants: array<int, array{channel_id: int, text: string}>}, 1: AiResult}
     */
    public function generate(AiRequest $request): array
    {
        return $this->generatePrompt($this->prompts->build($request));
    }

    /**
     * @return array{0: array{suggestions: array<int, string>, variants: array<int, array{channel_id: int, text: string}>}, 1: AiResult}
     */
    protected function generatePrompt(AiPrompt $prompt): array
    {
        $result = $this->writers->writer()->write($prompt);
        $output = $this->clean($prompt, $result);

        if ($output['suggestions'] === [] && $output['variants'] === []) {
            throw new \UnexpectedValueException('Empty AI answer.');
        }

        return [$output, $result];
    }

    /**
     * @return array{suggestions: array<int, string>, variants: array<int, array{channel_id: int, text: string}>}
     */
    protected function clean(AiPrompt $prompt, AiResult $result): array
    {
        $request = $prompt->request;
        $channel = $request->channel();
        $maxText = (int) config('assistant.limits.text', 5000);

        if ($request->action === AiRequest::VARIANTS) {
            $variants = [];

            foreach ($request->channels as $target) {
                $text = $this->tidy((string) ($result->variants[$target->id] ?? ''), $maxText);
                $text = $text === '' ? '' : TextFitter::fit($text, $target->limits);

                if ($text !== '') {
                    $variants[] = ['channel_id' => $target->id, 'text' => $text];
                }
            }

            return ['suggestions' => [], 'variants' => $variants];
        }

        if ($request->action === AiRequest::HASHTAGS) {
            return ['suggestions' => $this->hashtags($result->suggestions), 'variants' => []];
        }

        $suggestions = [];

        foreach ($result->suggestions as $suggestion) {
            $text = $this->tidy((string) $suggestion, $maxText);

            // Fitting applies where a target channel is known (shorten always
            // has one; captions / rewrites on a channel tab too).
            if ($text !== '' && $channel !== null) {
                $text = TextFitter::fit($text, $channel->limits);
            }

            if ($text !== '' && ! in_array($text, $suggestions, true)) {
                $suggestions[] = $text;
            }
        }

        return ['suggestions' => array_slice($suggestions, 0, self::MAX_SUGGESTIONS), 'variants' => []];
    }

    /**
     * @param  array<int, mixed>  $raw
     * @return array<int, string>
     */
    protected function hashtags(array $raw): array
    {
        $tags = [];

        foreach ($raw as $item) {
            // A model may put several tags in one item.
            foreach (preg_split('/[\s,]+/u', (string) $item, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                $word = preg_replace('/[^\p{L}\p{M}\p{N}_]/u', '', $word) ?? '';

                if ($word !== '' && mb_strlen($word) <= 60) {
                    $tags[mb_strtolower($word)] ??= '#'.$word;
                }
            }
        }

        return array_slice(array_values($tags), 0, self::MAX_HASHTAGS);
    }

    protected function tidy(string $text, int $max): string
    {
        $text = trim($text);

        // Strip one pair of wrapping quotes the model may add.
        if (preg_match('/^(["“«\'])(.*)(["”»\'])$/us', $text, $m) === 1) {
            $text = trim($m[2]);
        }

        return mb_substr($text, 0, $max);
    }
}
