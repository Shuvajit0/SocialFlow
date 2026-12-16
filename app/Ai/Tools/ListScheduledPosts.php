<?php

namespace App\Ai\Tools;

use App\Enums\PostStatus;
use App\Models\AgentRun;
use App\Models\Post;
use App\Models\PostTarget;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Throwable;

/**
 * What is already on the calendar, so the agent avoids duplicates and
 * crowded slots.
 */
class ListScheduledPosts extends AgentTool
{
    public function name(): string
    {
        return 'list_scheduled_posts';
    }

    public function description(): string
    {
        return 'Posts already scheduled or waiting for approval between two dates (ISO 8601; default: the next 14 days). Use it to avoid duplicates and crowded times.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->description('ISO 8601 date or time'),
            'to' => $schema->string()->description('ISO 8601 date or time'),
        ];
    }

    public function execute(array $input, AgentRun $run): array
    {
        $from = $this->date($input['from'] ?? null) ?? CarbonImmutable::now();
        $to = $this->date($input['to'] ?? null) ?? $from->addDays(14);

        if ($to->lessThan($from) || $from->diffInDays($to) > 62) {
            $to = $from->addDays(14);
        }

        $posts = Post::query()
            ->with('targets:id,post_id,channel_id')
            ->whereIn('status', [PostStatus::Scheduled, PostStatus::PendingApproval, PostStatus::Approved])
            ->whereBetween('scheduled_at', [$from->utc(), $to->utc()])
            ->orderBy('scheduled_at')
            ->limit(50)
            ->get();

        return [
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'posts' => $posts->map(fn (Post $p) => [
                'id' => $p->id,
                'status' => $p->status->value,
                'scheduled_at' => $p->scheduled_at?->toIso8601String(),
                'channel_ids' => $p->targets->map(fn (PostTarget $t) => $t->channel_id)->values()->all(),
                'excerpt' => Str::limit(trim($p->content), 120),
                'by_agent' => $p->agent_run_id !== null,
            ])->values()->all(),
        ];
    }

    protected function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
