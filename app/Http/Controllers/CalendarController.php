<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Models\Channel;
use App\Models\Post;
use App\Models\PostTarget;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Month / week calendar of posts, in the user's timezone. Positions are sent
 * as local date and time strings so the browser's own zone never matters.
 */
class CalendarController extends Controller
{
    use ChecksWorkspaceRole;

    public function index(Request $request): Response
    {
        $timezone = $request->user()->timezone ?: 'UTC';
        $view = $request->query('view') === 'week' ? 'week' : 'month';

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->query('date'), $timezone);
        } catch (Throwable) {
            $date = null;
        }

        $date = $date ?: CarbonImmutable::now($timezone)->startOfDay();

        [$start, $end] = $view === 'week'
            ? [$date->startOfWeek(CarbonImmutable::MONDAY), $date->endOfWeek(CarbonImmutable::SUNDAY)]
            : [
                $date->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY),
                $date->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY),
            ];

        $canEdit = $this->canEditContent($request);

        $posts = Post::query()
            ->visibleTo($this->role($request))
            ->whereNotNull('scheduled_at')
            ->whereBetween('scheduled_at', [$start->utc()->format('Y-m-d H:i:s'), $end->utc()->format('Y-m-d H:i:s')])
            ->with('targets.channel:id,provider,name,avatar_path')
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get()
            ->map(function (Post $post) use ($timezone, $canEdit) {
                $local = $post->scheduled_at->setTimezone($timezone);

                return [
                    'id' => $post->id,
                    'excerpt' => str($post->content)->squish()->limit(80)->toString(),
                    'status' => $post->status->value,
                    'local_date' => $local->format('Y-m-d'),
                    'local_time' => $local->format('H:i'),
                    'draggable' => $canEdit && $post->isEditable(),
                    'group_uuid' => $post->group_uuid,
                    'channels' => $post->targets->map(fn (PostTarget $t) => [
                        'id' => $t->channel->id,
                        'provider' => $t->channel->provider->value,
                        'name' => $t->channel->name,
                        'avatar_url' => $t->channel->avatarUrl(),
                    ])->values(),
                ];
            });

        return Inertia::render('calendar/index', [
            'view' => $view,
            'date' => $date->format('Y-m-d'),
            'today' => CarbonImmutable::now($timezone)->format('Y-m-d'),
            'range' => ['start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d')],
            'timezone' => $timezone,
            'posts' => $posts,
            // Empty state: nothing scheduled anywhere yet, and whether a channel exists.
            'hasScheduled' => $posts->isNotEmpty() || Post::query()->visibleTo($this->role($request))->whereNotNull('scheduled_at')->exists(),
            'hasChannels' => Channel::query()->exists(),
            'canEdit' => $canEdit,
            'status' => $request->session()->get('status'),
        ]);
    }
}
