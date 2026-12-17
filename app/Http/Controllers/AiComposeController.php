<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Models\BrandProfile;
use App\Models\Channel;
use App\Services\Ai\AiCredits;
use App\Services\Ai\ComposerAssistant;
use App\Services\Ai\Data\AiRequest;
use App\Services\Ai\Data\ChannelTarget;
use App\Services\Ai\Exceptions\AiUnavailable;
use App\Services\Ai\Exceptions\InsufficientAiCredits;
use App\Services\Plans\PlanLimits;
use App\Services\Posts\PostValidator;
use App\Support\AiSettings;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The composer's AI helper (docs/PLAN.md, "AI captions and Agent mode").
 * Answers suggestions only; the composer changes nothing until the user
 * accepts one. People who can edit content only (not approvers or clients),
 * and only while the workspace has AI features on.
 *
 * The model is called synchronously here: the user waits for the answer, and
 * the queue-only rule is for social platform APIs. Credits are reserved
 * before the call and charged / refunded after it (App\Services\Ai\AiCredits).
 */
class AiComposeController extends Controller
{
    use ChecksWorkspaceRole;

    public function store(
        Request $request,
        ComposerAssistant $assistant,
        AiCredits $credits,
        PlanLimits $limits,
        PostValidator $validator,
    ): JsonResponse {
        abort_unless($this->canEditContent($request), 403);

        $workspace = app(CurrentWorkspace::class)->get() ?? abort(404);
        abort_unless(AiSettings::fromWorkspace($workspace)->enabled, 403, 'AI features are turned off for this workspace.');

        $channelExists = Rule::exists('channels', 'id')->where('workspace_id', $workspace->id);
        $action = (string) $request->input('action');

        $data = $request->validate([
            'action' => ['required', 'string', Rule::in(AiRequest::ACTIONS)],
            'brief' => ['nullable', 'string', 'max:'.config('assistant.limits.brief', 2000), Rule::requiredIf($action === AiRequest::CAPTION)],
            'text' => ['nullable', 'string', 'max:'.config('assistant.limits.text', 5000), Rule::requiredIf(in_array($action, [AiRequest::REWRITE, AiRequest::SHORTEN, AiRequest::HASHTAGS, AiRequest::TRANSLATE, AiRequest::VARIANTS], true))],
            'tone' => ['nullable', 'string', Rule::in(AiRequest::TONES), Rule::requiredIf($action === AiRequest::REWRITE)],
            // A language name only (letters, spaces, brackets, hyphen): never free instructions.
            'language' => ['nullable', 'string', 'max:50', 'regex:/^[\pL\pM ()\-]+$/u', Rule::requiredIf($action === AiRequest::TRANSLATE)],
            // Rule::exists bypasses Eloquent scopes: constrain the workspace explicitly.
            'channel_id' => ['nullable', 'integer', $channelExists, Rule::requiredIf($action === AiRequest::SHORTEN)],
            'channel_ids' => ['nullable', 'array', 'max:20', Rule::requiredIf($action === AiRequest::VARIANTS)],
            'channel_ids.*' => ['integer', 'distinct', $channelExists],
        ]);

        $ids = $action === AiRequest::VARIANTS
            ? array_map('intval', $data['channel_ids'] ?? [])
            : array_filter([(int) ($data['channel_id'] ?? 0)]);

        // Scoped query: only the current workspace's channels.
        $channels = Channel::query()->whereKey($ids)->get()->keyBy('id');
        $targets = array_values(array_filter(array_map(
            fn (int $id) => ($c = $channels->get($id)) ? ChannelTarget::from($c, $validator->limitsFor($c)) : null,
            $ids,
        )));

        $brand = BrandProfile::query()->first();

        $aiRequest = new AiRequest(
            action: $data['action'],
            brief: trim((string) ($data['brief'] ?? '')),
            text: trim((string) ($data['text'] ?? '')),
            tone: $data['tone'] ?? null,
            language: isset($data['language']) ? trim($data['language']) : null,
            channels: $targets,
            brand: $brand?->toFormArray(),
        );

        try {
            $output = $assistant->run($workspace, $request->user(), $aiRequest);
        } catch (InsufficientAiCredits) {
            return response()->json([
                'message' => $limits->aiCreditsMessage(),
                'upgrade_url' => $limits->upgradeUrlFor($request->user(), $workspace),
                'credits' => $credits->summary($workspace),
            ], 402);
        } catch (AiUnavailable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'credits' => $credits->summary($workspace),
            ], 503);
        }

        return response()->json([
            ...$output,
            'credits' => $credits->summary($workspace),
        ]);
    }
}
