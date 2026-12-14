<?php

namespace App\Http\Controllers;

use App\Enums\MediaType;
use App\Enums\PostStatus;
use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Http\Requests\Posts\SavePostRequest;
use App\Models\Channel;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostTarget;
use App\Services\Posts\PostComposer;
use App\Services\Posts\PostValidator;
use App\Services\Posts\PostWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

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
        'scheduled' => [PostStatus::Scheduled, PostStatus::Publishing, PostStatus::PendingApproval, PostStatus::Approved],
        'published' => [PostStatus::Published],
        'failed' => [PostStatus::Failed],
        'partially_published' => [PostStatus::PartiallyPublished],
    ];

    public function index(Request $request): Response
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'all';
        $channelId = $request->integer('channel') ?: null;

        $base = Post::query()
            ->when($channelId, fn (Builder $q) => $q->whereHas('targets', fn (Builder $t) => $t->where('channel_id', $channelId)));

        $counts = (clone $base)->toBase()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $posts = (clone $base)
            ->when(self::TABS[$tab], fn (Builder $q, array $statuses) => $q->whereIn('status', $statuses))
            ->with(['targets.channel:id,provider,name,avatar,status', 'media'])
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
                'scheduled_at' => $post->scheduled_at?->toIso8601String(),
                'scheduled_local' => $post->scheduledAtLocal()?->format('M j, Y g:i A'),
                'timezone' => $post->timezone,
                'editable' => $post->isEditable(),
                'media_count' => $post->media->count(),
                'thumb_url' => $post->media->first() ? $this->thumbUrl($post->media->first()) : null,
                'targets' => $post->targets->map(fn (PostTarget $t) => [
                    'channel_id' => $t->channel_id,
                    'provider' => $t->channel->provider->value,
                    'name' => $t->channel->name,
                    'status' => $t->status->value,
                    'error' => $t->error,
                    'url' => $t->url,
                ])->values(),
            ]),
            'tab' => $tab,
            'tabs' => collect(self::TABS)->map(fn (?array $statuses, string $key) => [
                'key' => $key,
                'count' => $statuses === null
                    ? (int) $counts->sum()
                    : (int) collect($statuses)->sum(fn (PostStatus $s) => $counts[$s->value] ?? 0),
            ])->values(),
            'channels' => Channel::query()->orderBy('name')->get(['id', 'provider', 'name']),
            'channel' => $channelId,
            'canEdit' => $this->canEditContent($request),
            'status' => $request->session()->get('status'),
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

    protected function save(SavePostRequest $request, PostComposer $composer, ?Post $post): RedirectResponse
    {
        $data = $request->validated();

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
                'media' => $post->media->map(fn (Media $m) => $this->mediaPayload($m))->values(),
            ],
            'channels' => Channel::query()->orderBy('name')->get()->map(fn (Channel $c) => [
                'id' => $c->id,
                'provider' => $c->provider->value,
                'platform' => $c->provider->name,
                'name' => $c->name,
                'avatar' => $c->avatar,
                'status' => $c->status->value,
                'limits' => $validator->limitsFor($c)->toArray(),
            ])->values(),
            'library' => Media::query()->latest()->limit(60)->get()
                ->map(fn (Media $m) => $this->mediaPayload($m))->values(),
            'timezone' => $post?->timezone ?? ($request->user()->timezone ?: 'UTC'),
            'uploadedMediaId' => $request->session()->get('uploaded_media_id'),
            'accept' => collect(config('media.types'))->pluck('mimes')->flatten()->implode(','),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function mediaPayload(Media $m): array
    {
        $removed = $m->trashed();

        return [
            'id' => $m->id,
            'name' => $m->original_name,
            'type' => $m->type->value,
            'size' => $m->size,
            'width' => $m->width,
            'height' => $m->height,
            'duration' => $m->duration,
            'status' => $m->status->value,
            'url' => $removed ? null : $m->url(),
            'thumb_url' => $removed ? null : $this->thumbUrl($m),
            'expires_at' => $m->expires_at?->toIso8601String(),
            'removed' => $removed,
        ];
    }

    protected function thumbUrl(Media $m): ?string
    {
        return $m->url($m->type === MediaType::Image ? 'thumb' : 'thumbnail') ?? ($m->type === MediaType::Image ? $m->url() : null);
    }
}
