<?php

namespace App\Http\Controllers;

use App\Enums\PostStatus;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Http\Presenters\AiPresenter;
use App\Http\Presenters\PostPresenter;
use App\Http\Requests\Posts\ReschedulePostRequest;
use App\Http\Requests\Posts\SavePostRequest;
use App\Models\Channel;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostTarget;
use App\Services\Plans\PlanLimits;
use App\Services\Posts\PostComposer;
use App\Services\Posts\PostValidator;
use App\Services\Posts\PostWorkflow;
use App\Support\ApprovalSettings;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Posts list and composer. Saving goes through PostComposer; nothing here
 * talks to a social platform ("Publish now" only queues PublishToChannel jobs).
 */
class PostController extends Controller
{
    use ChecksWorkspaceRole;

    /** List tab => statuses it shows. */
    public const TABS = [
        'all' => null,
        'draft' => [PostStatus::Draft],
        'pending_approval' => [PostStatus::PendingApproval],
        'scheduled' => [PostStatus::Scheduled, PostStatus::Publishing, PostStatus::Approved],
        'published' => [PostStatus::Published],
        'failed' => [PostStatus::Failed],
        'partially_published' => [PostStatus::PartiallyPublished],
    ];

    public function __construct(protected PostPresenter $presenter) {}

    public function index(Request $request): Response
    {
        $role = $this->role($request);
        $tabs = collect(self::TABS)->when($role === WorkspaceRole::Client, fn ($t) => $t->except('draft'));
        $tab = $tabs->has((string) $request->query('tab')) ? (string) $request->query('tab') : 'all';
        $channelId = $request->integer('channel') ?: null;

        $base = Post::query()
            ->visibleTo($role)
            ->when($channelId, fn (Builder $q) => $q->whereHas('targets', fn (Builder $t) => $t->where('channel_id', $channelId)));

        $counts = (clone $base)->toBase()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $posts = (clone $base)
            ->when($tabs[$tab], fn (Builder $q, array $statuses) => $q->whereIn('status', $statuses))
            ->with(['targets.channel:id,provider,name,avatar_path,status', 'media'])
            ->orderByRaw('case when scheduled_at is null then 1 else 0 end')
            ->orderByDesc('scheduled_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('posts/index', [
            'posts' => $posts->through(fn (Post $post) => [
                'id' => $post->id,
                'excerpt' => str($post->content)->squish()->limit(180)->toString(),
                'status' => $post->status->value,
                'group_uuid' => $post->group_uuid,
                'scheduled_at' => $post->scheduled_at?->toIso8601String(),
                'scheduled_local' => $post->scheduledAtLocal()?->format('M j, Y g:i A'),
                'timezone' => $post->timezone,
                'editable' => $post->isEditable(),
                'media_count' => $post->media->count(),
                'thumb_url' => $post->media->first() ? $this->presenter->thumbUrl($post->media->first()) : null,
                'targets' => $post->targets->map(fn (PostTarget $t) => [
                    'channel_id' => $t->channel_id,
                    'provider' => $t->channel->provider->value,
                    'name' => $t->channel->name,
                    'avatar_url' => $t->channel->avatarUrl(),
                    'status' => $t->status->value,
                    'error' => $t->error,
                    'url' => $t->url,
                ])->values(),
            ]),
            'tab' => $tab,
            'tabs' => $tabs->map(fn (?array $statuses, string $key) => [
                'key' => $key,
                'count' => $statuses === null
                    ? (int) $counts->sum()
                    : (int) collect($statuses)->sum(fn (PostStatus $s) => $counts[$s->value] ?? 0),
            ])->values(),
            'channels' => Channel::query()->orderBy('name')->get(['id', 'provider', 'name']),
            'channel' => $channelId,
            // Empty state: "write your first post" vs. "nothing matches".
            'hasAnyPosts' => Post::query()->visibleTo($role)->exists(),
            'canEdit' => $this->canEditContent($request),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Read-only post page: preview, schedule, comment thread, and approve /
     * reject for reviewers. Open to every member; clients never see drafts.
     */
    public function show(Request $request, Post $post): Response
    {
        $role = $this->role($request);
        abort_unless($post->isVisibleTo($role), 404);

        $workspace = app(CurrentWorkspace::class)->get();
        $post->load(['targets.channel', 'author:id,name', 'media' => fn ($q) => $q->withTrashed()]);

        return Inertia::render('posts/show', [
            'post' => [
                ...$this->presenter->review($post, $request->user(), $workspace),
                'editable' => $post->isEditable(),
            ],
            'thread' => $this->presenter->thread($post, $role),
            'canEdit' => $this->canEditContent($request),
            'canComment' => $role !== null,
            'canMarkInternal' => $role !== null && $role !== WorkspaceRole::Client,
            'userTimezone' => $request->user()->timezone ?: 'UTC',
        ]);
    }

    public function create(Request $request, PostValidator $validator): Response
    {
        abort_unless($this->canEditContent($request), 403);

        return $this->composer($request, $validator, null);
    }

    public function edit(Request $request, Post $post, PostValidator $validator): Response
    {
        abort_unless($this->canEditContent($request), 403);

        return $this->composer($request, $validator, $post);
    }

    public function store(SavePostRequest $request, PostComposer $composer): RedirectResponse
    {
        abort_unless($this->canEditContent($request), 403);

        return $this->save($request, $composer, null);
    }

    public function update(SavePostRequest $request, Post $post, PostComposer $composer): RedirectResponse
    {
        abort_unless($this->canEditContent($request), 403);

        return $this->save($request, $composer, $post);
    }

    public function reschedule(ReschedulePostRequest $request, Post $post, PostComposer $composer): RedirectResponse
    {
        abort_unless($this->canEditContent($request), 403);

        $post = $composer->reschedule($post, $request->user(), $request->string('scheduled_at')->toString(), $request->string('timezone')->toString());

        $message = 'Moved to '.$post->scheduledAtLocal()?->format('M j, Y g:i A').' ('.$post->timezone.').';

        if ($post->status === PostStatus::PendingApproval) {
            $message .= ' Sent for approval.';
        }

        return back()->with('status', $message);
    }

    protected function save(SavePostRequest $request, PostComposer $composer, ?Post $post): RedirectResponse
    {
        $data = $request->validated();

        if ($request->action() === PostWorkflow::ACTION_QUEUE) {
            $posts = $composer->queue(
                post: $post,
                author: $request->user(),
                content: $data['content'],
                channels: $request->channels(),
                overrides: $request->overrides(),
                mediaIds: array_map('intval', $data['media_ids'] ?? []),
            );

            $channels = $request->channels()->keyBy('id');
            $summary = $posts->map(function (Post $p) use ($channels) {
                $name = $channels->get($p->targets()->value('channel_id'))?->name;

                return $name.' at '.$p->scheduledAtLocal()?->format('M j g:i A').' ('.$p->timezone.')';
            })->implode('; ');

            $pending = $posts->contains(fn (Post $p) => $p->status === PostStatus::PendingApproval);

            return redirect()->route('posts.index', ['tab' => $pending ? 'pending_approval' : 'scheduled'])
                ->with('status', 'Queued '.$posts->count().' '.str('post')->plural($posts->count()).': '.$summary.'.'
                    .($pending ? ' Sent for approval.' : ''));
        }

        $post = $composer->save(
            post: $post,
            author: $request->user(),
            action: $request->action(),
            content: $data['content'],
            channels: $request->channels(),
            overrides: $request->overrides(),
            mediaIds: array_map('intval', $data['media_ids'] ?? []),
            scheduledAtLocal: $data['scheduled_at'] ?? null,
            timezone: $data['timezone'],
        );

        if ($post->status === PostStatus::PendingApproval) {
            return redirect()->route('posts.index', ['tab' => 'pending_approval'])
                ->with('status', 'Sent for approval'.($post->scheduledAtLocal() && $request->action() === PostWorkflow::ACTION_SCHEDULE
                    ? ' (scheduled for '.$post->scheduledAtLocal()->format('M j, Y g:i A').' '.$post->timezone.').'
                    : '.'));
        }

        return match ($request->action()) {
            PostWorkflow::ACTION_DRAFT => redirect()->route('posts.edit', $post)->with('status', 'Draft saved.'),
            PostWorkflow::ACTION_SCHEDULE => redirect()->route('posts.index', ['tab' => 'scheduled'])
                ->with('status', 'Post scheduled for '.$post->scheduledAtLocal()?->format('M j, Y g:i A').' ('.$post->timezone.').'),
            default => redirect()->route('posts.index')->with('status', 'Publishing now.'),
        };
    }

    protected function composer(Request $request, PostValidator $validator, ?Post $post): Response
    {
        $post?->load(['targets', 'media' => fn ($q) => $q->withTrashed()]);
        $workspace = app(CurrentWorkspace::class)->get();
        $locked = $workspace === null ? [] : app(PlanLimits::class)->lockedChannelIds($workspace);

        return Inertia::render('posts/composer', [
            'post' => $post === null ? null : [
                'id' => $post->id,
                'content' => $post->content,
                'status' => $post->status->value,
                'scheduled_local' => $post->scheduledAtLocal()?->format('Y-m-d\TH:i'),
                'timezone' => $post->timezone,
                'editable' => $post->isEditable(),
                'channel_ids' => $post->targets->pluck('channel_id')->values(),
                'overrides' => $post->targets
                    ->filter(fn (PostTarget $t) => $t->override_content !== null)
                    ->mapWithKeys(fn (PostTarget $t) => [(string) $t->channel_id => $t->override_content]),
                'targets' => $post->targets->map(fn (PostTarget $t) => [
                    'channel_id' => $t->channel_id,
                    'status' => $t->status->value,
                    'error' => $t->error,
                    'url' => $t->url,
                ])->values(),
                'media' => $post->media->map(fn (Media $m) => $this->presenter->media($m))->values(),
            ],
            'thread' => $post === null ? [] : $this->presenter->thread($post, $this->role($request)),
            // Composer hint: which channel picks send the post for approval.
            'approval' => $this->approvalHint($request),
            'channels' => Channel::query()->orderBy('name')->get()->map(fn (Channel $c) => [
                'id' => $c->id,
                'locked' => in_array($c->id, $locked, true),
                'provider' => $c->provider->value,
                'platform' => $c->provider->name,
                'name' => $c->name,
                'avatar_url' => $c->avatarUrl(),
                'status' => $c->status->value,
                'limits' => $validator->limitsFor($c)->toArray(),
            ])->values(),
            'library' => Media::query()->latest()->limit(60)->get()
                ->map(fn (Media $m) => $this->presenter->media($m))->values(),
            'timezone' => $post?->timezone ?? ($request->user()->timezone ?: 'UTC'),
            'uploadedMediaId' => $request->session()->get('uploaded_media_id'),
            'accept' => collect(config('media.types'))->pluck('mimes')->flatten()->implode(','),
            'prefill' => $post === null ? $this->prefill($request) : null,
            'status' => $request->session()->get('status'),
            // AI helper: on/off, credits left (never negative), upgrade link.
            'ai' => app(AiPresenter::class)->composer($request->user(), app(CurrentWorkspace::class)->get()),
        ]);
    }

    /**
     * @return array{applies: bool, channel_ids: array<int, int>}
     */
    protected function approvalHint(Request $request): array
    {
        $workspace = app(CurrentWorkspace::class)->get();
        $settings = ApprovalSettings::fromWorkspace($workspace);

        return [
            // An empty channel list means every channel.
            'applies' => app(PostWorkflow::class)->appliesToUser($workspace, $request->user()),
            'channel_ids' => $settings->channelIds,
        ];
    }

    /**
     * Calendar "click an empty slot": ?scheduled_at=Y-m-d\TH:i&timezone=...
     * Anything malformed is ignored.
     *
     * @return array{scheduled_at: string, timezone: string|null}|null
     */
    protected function prefill(Request $request): ?array
    {
        $at = $request->query('scheduled_at');

        if (! is_string($at) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $at) !== 1) {
            return null;
        }

        try {
            // Round-trip: rejects overflowing values such as month 13.
            if (Carbon::createFromFormat('!Y-m-d\TH:i', $at)?->format('Y-m-d\TH:i') !== $at) {
                return null;
            }
        } catch (Throwable) {
            return null;
        }

        $timezone = $request->query('timezone');

        return [
            'scheduled_at' => $at,
            'timezone' => is_string($timezone) && in_array($timezone, timezone_identifiers_list(), true) ? $timezone : null,
        ];
    }
}
