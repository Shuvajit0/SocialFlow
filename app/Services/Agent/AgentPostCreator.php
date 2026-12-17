<?php

namespace App\Services\Agent;

use App\Enums\AgentRunStatus;
use App\Enums\ApprovalAction;
use App\Enums\PostSource;
use App\Enums\PostStatus;
use App\Models\AgentRun;
use App\Models\Approval;
use App\Models\Channel;
use App\Models\Post;
use App\Models\Workspace;
use App\Services\Agent\Exceptions\AgentStop;
use App\Services\Agent\Exceptions\ToolRefused;
use App\Services\Plans\PlanLimits;
use App\Services\Posts\PostTargets;
use App\Services\Posts\PostValidator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The only way the agent creates a post, and its guardrail core
 * (docs/PLAN.md, "Kill switch ar hard limit").
 *
 * In one transaction that first locks the workspace row (a no-op write),
 * so concurrent tool calls are counted one after another:
 * kill switches → anomaly guard → daily cap → per-channel cap → create.
 *
 * The post is always pending_approval with source=agent, whatever the
 * workspace's approval settings: it never goes through PostWorkflow, and
 * nothing here can schedule or publish. The "submitted" history row has
 * no user (the Agent submitted it), so whoever started the run may approve.
 */
class AgentPostCreator
{
    public function __construct(
        protected AgentKillSwitch $killSwitch,
        protected AgentAnomalyDetector $anomalies,
        protected PostValidator $validator,
        protected PlanLimits $plans,
    ) {}

    /**
     * @param  array<int, int>  $channelIds
     * @param  array<int, string|null>  $overrides  channel id => text
     *
     * @throws ToolRefused|AgentStop
     */
    public function create(AgentRun $run, string $content, array $channelIds, array $overrides = [], ?CarbonImmutable $suggestedAt = null): Post
    {
        $content = trim($content);
        $channels = $this->channels($channelIds);
        $overrides = $this->overrides($overrides, $channels);

        if ($content === '') {
            throw new ToolRefused('The post text is empty.');
        }

        $this->checkLengths($content, $channels, $overrides);

        if ($suggestedAt !== null && ! $suggestedAt->isFuture()) {
            throw new ToolRefused('suggested_at must be in the future.');
        }

        return DB::transaction(function () use ($run, $content, $channels, $overrides, $suggestedAt): Post {
            // Serialises every agent draft of this workspace: a no-op write on
            // the workspace row takes its row lock on Postgres and the write
            // lock on SQLite before anything is counted, so concurrent tool
            // calls (other workers, other runs) count one after another.
            DB::table('workspaces')->where('id', $run->workspace_id)->update(['updated_at' => DB::raw('updated_at')]);

            if (($reason = $this->killSwitch->reason($run->workspace_id)) !== null) {
                throw new AgentStop($reason, $this->killSwitch->message($reason));
            }

            if (AgentRun::statusOf($run->id) !== AgentRunStatus::Running) {
                throw new AgentStop(AgentRun::STOP_KILL_SWITCH, 'The run is no longer running.');
            }

            $channelIds = $channels->pluck('id')->all();

            if (($rule = $this->anomalies->check($run, $content, $channelIds, $suggestedAt)) !== null) {
                throw new AgentStop(AgentRun::STOP_ANOMALY, $rule);
            }

            $this->checkDailyCap($run);
            $this->checkChannelCaps($channels);

            $post = new Post([
                'author_id' => $run->user_id,
                'content' => $content,
                'source' => PostSource::Agent,
                'agent_run_id' => $run->id,
                'timezone' => $run->user?->timezone ?: 'UTC',
            ]);
            $post->status = PostStatus::PendingApproval;
            $post->scheduled_at = $suggestedAt;
            $post->save();

            PostTargets::rebuild($post, $channels, $overrides);

            Approval::create([
                'post_id' => $post->id,
                'user_id' => null,
                'action' => ApprovalAction::Submitted,
                'comment' => "Drafted by the AI agent (run #{$run->id}).",
            ]);

            return $post;
        });
    }

    public static function startOfDay(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->startOfDay();
    }

    /**
     * Agent posts of the current workspace created today (UTC).
     */
    public static function postsToday(): int
    {
        return Post::query()
            ->where('source', PostSource::Agent)
            ->where('created_at', '>=', self::startOfDay())
            ->count();
    }

    protected function checkDailyCap(AgentRun $run): void
    {
        $workspace = Workspace::query()->findOrFail($run->workspace_id);
        $cap = AgentLimits::dailyCap($workspace);

        if (self::postsToday() >= $cap) {
            throw new ToolRefused("The daily limit of {$cap} agent posts for this workspace is reached. Stop creating drafts.");
        }
    }

    /**
     * @param  Collection<int, Channel>  $channels
     */
    protected function checkChannelCaps(Collection $channels): void
    {
        $counts = DB::table('post_targets')
            ->join('posts', 'posts.id', '=', 'post_targets.post_id')
            ->where('posts.workspace_id', $channels->first()->workspace_id)
            ->where('posts.source', PostSource::Agent->value)
            ->where('posts.created_at', '>=', self::startOfDay())
            ->whereIn('post_targets.channel_id', $channels->pluck('id'))
            ->groupBy('post_targets.channel_id')
            ->selectRaw('post_targets.channel_id as channel_id, count(*) as aggregate')
            ->pluck('aggregate', 'channel_id');

        foreach ($channels as $channel) {
            $cap = AgentLimits::channelCap($this->validator->limitsFor($channel));

            if ((int) ($counts[$channel->id] ?? 0) >= $cap) {
                throw new ToolRefused("Channel {$channel->id} already has {$cap} agent posts today. Use another channel or stop.");
            }
        }
    }

    /**
     * Current workspace's channels only (scoped query); unknown ids refuse.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Channel>
     */
    protected function channels(array $ids): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === [] || count($ids) > 10) {
            throw new ToolRefused('Give between 1 and 10 channel_ids.');
        }

        $channels = Channel::query()->whereKey($ids)->get();

        if ($channels->count() !== count($ids)) {
            throw new ToolRefused('Unknown channel id. Use the ids from get_brand_profile.');
        }

        $workspace = Workspace::find($channels->first()->workspace_id);
        $locked = $workspace === null ? [] : $this->plans->lockedChannelIds($workspace);

        foreach ($channels as $channel) {
            if (in_array((int) $channel->id, $locked, true)) {
                throw new ToolRefused("Channel {$channel->id} is locked by the workspace's plan. Use another channel.");
            }

            if ($this->validator->limitsFor($channel)->requiresMedia) {
                throw new ToolRefused("Channel {$channel->id} needs an image or video; the agent can't add media. Use another channel.");
            }
        }

        return $channels;
    }

    /**
     * @param  array<int|string, mixed>  $overrides
     * @param  Collection<int, Channel>  $channels
     * @return array<int, string>
     */
    protected function overrides(array $overrides, Collection $channels): array
    {
        $clean = [];

        foreach ($overrides as $channelId => $text) {
            if (! is_string($text) || trim($text) === '') {
                continue;
            }

            if (! $channels->contains('id', (int) $channelId)) {
                throw new ToolRefused('overrides may only use channels of this post.');
            }

            $clean[(int) $channelId] = trim($text);
        }

        return $clean;
    }

    /**
     * @param  Collection<int, Channel>  $channels
     * @param  array<int, string>  $overrides
     */
    protected function checkLengths(string $content, Collection $channels, array $overrides): void
    {
        foreach ($channels as $channel) {
            $limits = $this->validator->limitsFor($channel);
            $text = $overrides[$channel->id] ?? $content;

            if (PostValidator::length($text, $limits) > $limits->maxCharacters) {
                throw new ToolRefused("The text is too long for channel {$channel->id} (max {$limits->maxCharacters} characters). Shorten it or add an override.");
            }
        }
    }
}
