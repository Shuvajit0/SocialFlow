<?php

namespace App\Http\Presenters;

use App\Enums\AgentRunStatus;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\Post;
use App\Models\PostTarget;
use App\Services\Agent\AgentAnomalyDetector;
use Illuminate\Support\Str;

/**
 * Agent runs for the Agent page and the progress endpoint. The step log
 * shows tool input / output, trimmed (already bounded when stored).
 */
class AgentRunPresenter
{
    public const TOOL_LABELS = [
        'get_brand_profile' => 'Read the brand profile',
        'get_analytics' => 'Read recent analytics',
        'get_best_times' => 'Looked up the best times',
        'list_scheduled_posts' => 'Checked the calendar',
        'generate_caption' => 'Wrote caption ideas',
        'create_draft_post' => 'Saved a draft',
        'request_approval' => 'Asked for approval',
    ];

    /**
     * @return array<string, mixed>
     */
    public function summary(AgentRun $run): array
    {
        return [
            'id' => $run->id,
            'goal' => $run->goal,
            'requested_posts' => $run->requested_posts,
            'status' => $run->status->value,
            'status_label' => $run->status->label(),
            'active' => $run->isActive(),
            'stop_reason' => $run->stop_reason,
            'stop_message' => $this->stopMessage($run),
            'drafts_count' => (int) ($run->posts_count ?? $run->posts()->count()),
            'steps_count' => $run->steps_count,
            'credits_used' => $run->credits_used,
            'reserved_credits' => $run->reserved_credits,
            'tokens' => $run->totalTokens(),
            'token_budget' => $run->token_budget,
            'user' => $run->user?->name,
            'created_at' => $run->created_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            'url' => route('agent.runs.show', $run, absolute: false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(AgentRun $run): array
    {
        $posts = Post::query()
            ->where('agent_run_id', $run->id)
            ->with('targets.channel:id,name,provider')
            ->orderBy('id')
            ->get();

        return [
            ...$this->summary($run),
            'drafts_count' => $posts->count(),
            'steps' => $run->steps()->get()->map(fn (AgentStep $step) => [
                'id' => $step->id,
                'sequence' => $step->sequence,
                'tool' => $step->tool,
                'label' => self::TOOL_LABELS[$step->tool] ?? $step->tool,
                'status' => $step->status,
                'input' => $step->input,
                'output' => $step->output,
                'pruned' => $step->input === null && $step->output === null,
                'duration_ms' => $step->duration_ms,
                'created_at' => $step->created_at?->toIso8601String(),
            ])->values()->all(),
            'drafts' => $posts->map(fn (Post $post) => [
                'id' => $post->id,
                'excerpt' => Str::limit(trim($post->content), 160),
                'status' => $post->status->value,
                'scheduled_at' => $post->scheduled_at?->toIso8601String(),
                'channels' => $post->targets->map(fn (PostTarget $t) => [
                    'id' => $t->channel_id,
                    'name' => $t->channel?->name,
                    'provider' => $t->channel?->provider->value,
                ])->values()->all(),
                'url' => route('posts.show', $post, absolute: false),
            ])->values()->all(),
        ];
    }

    public function stopMessage(AgentRun $run): ?string
    {
        if ($run->status === AgentRunStatus::Completed && $run->stop_reason === null) {
            return null;
        }

        return match ($run->stop_reason) {
            AgentRun::STOP_MAX_STEPS => 'The run reached its step limit.',
            AgentRun::STOP_TOKEN_BUDGET => 'The run used its whole token budget.',
            AgentRun::STOP_INSUFFICIENT_CREDITS => 'The AI credits for this run ran out; unused credits were returned.',
            AgentRun::STOP_ANOMALY => 'Paused for safety: '.AgentAnomalyDetector::describe((string) (($run->plan ?? [])['anomaly'] ?? '')).' Admins were alerted.',
            AgentRun::STOP_KILL_SWITCH => 'Stopped: the AI agent was paused.',
            AgentRun::STOP_GLOBAL_DISABLE => 'Stopped: Agent mode is turned off for everyone right now.',
            AgentRun::STOP_SUSPENDED => 'Stopped: this workspace is suspended.',
            AgentRun::STOP_ERROR => 'The run failed. Unused credits were returned.',
            default => null,
        };
    }
}
