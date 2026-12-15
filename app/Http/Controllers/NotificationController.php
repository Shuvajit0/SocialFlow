<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use App\Services\Notifications\NotificationSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The bell and the notifications page. Every query goes through
 * $request->user()->notifications(), so a user only ever sees their own.
 * Notifications span workspaces (the bell shows all of them); opening one
 * from another workspace switches to it first.
 */
class NotificationController extends Controller
{
    public function __construct(protected NotificationSummary $summary) {}

    public function index(Request $request): Response
    {
        $page = $request->user()->notifications()
            ->latest()
            ->paginate(20)
            ->through(fn (DatabaseNotification $n) => NotificationSummary::present($n));

        return Inertia::render('notifications/index', ['notifications' => $page]);
    }

    /**
     * Lightweight JSON for the bell (polling fallback and Reverb pings).
     */
    public function summary(Request $request): JsonResponse
    {
        return response()->json($this->summary->for($request->user()));
    }

    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $this->find($request, $id);
        $notification->markAsRead();

        $user = $request->user();
        $workspaceId = $notification->data['workspace_id'] ?? null;

        if ($workspaceId !== null && (int) $workspaceId !== $user->current_workspace_id) {
            $workspace = Workspace::find($workspaceId);

            if ($workspace === null || ! $user->switchWorkspace($workspace)) {
                Inertia::flash('toast', ['type' => 'error', 'message' => 'You are no longer a member of that workspace.']);

                return to_route('notifications.index');
            }
        }

        return redirect($this->safePath($notification->data['url'] ?? null));
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $this->find($request, $notification)->markAsRead();

        return $this->summary($request);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $this->summary($request);
    }

    protected function find(Request $request, string $id): DatabaseNotification
    {
        /** @var DatabaseNotification */
        return $request->user()->notifications()->whereKey($id)->firstOrFail();
    }

    /**
     * Only same-site relative paths (never an open redirect).
     */
    protected function safePath(?string $url): string
    {
        return is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//')
            ? $url
            : route('dashboard', absolute: false);
    }
}
