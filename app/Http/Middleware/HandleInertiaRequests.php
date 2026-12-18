<?php

namespace App\Http\Middleware;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\Workspace;
use App\Services\Admin\Impersonation;
use App\Services\Notifications\NotificationSummary;
use App\Support\CurrentWorkspace;
use App\Support\Translations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Public footer contact; null hides the line.
            'supportEmail' => config('app.support_email') ?: null,
            // UI strings (resources/js/lib/i18n.ts): {} for the fallback locale,
            // whose keys are the English text itself.
            'locale' => app()->getLocale(),
            'translations' => fn () => Translations::for(app()->getLocale()) ?: new \ArrayObject,
            'auth' => [
                'user' => $request->user(),
            ],
            'currentWorkspace' => function () use ($request) {
                $workspace = app(CurrentWorkspace::class)->get();

                if ($workspace === null || $request->user() === null) {
                    return null;
                }

                $gate = Gate::forUser($request->user());

                return [
                    ...$workspace->only(['id', 'name', 'slug']),
                    'role' => $request->user()->roleIn($workspace)?->value,
                    'can' => [
                        'editContent' => $gate->allows('editContent', $workspace),
                        'approvePosts' => $gate->allows('approvePosts', $workspace),
                        'manageSettings' => $gate->allows('manageSettings', $workspace),
                        'viewWorkspaceTools' => $gate->allows('viewWorkspaceTools', $workspace),
                        'useAgent' => $gate->allows('useAgent', $workspace),
                        'manageBilling' => $gate->allows('manageBilling', $workspace),
                    ],
                ];
            },
            // Sidebar badge on "Needs approval"; null for people who can't approve.
            'pendingApprovals' => function () use ($request) {
                $workspace = app(CurrentWorkspace::class)->get();

                if ($workspace === null || $request->user() === null || Gate::forUser($request->user())->denies('approvePosts', $workspace)) {
                    return null;
                }

                return Post::query()->where('status', PostStatus::PendingApproval)->count();
            },
            // For the workspace switcher.
            'workspaces' => fn () => $request->user()?->workspaces()
                ->orderBy('workspaces.name')
                ->get(['workspaces.id', 'workspaces.name'])
                ->map(fn (Workspace $w) => ['id' => $w->id, 'name' => $w->name, 'role' => $w->pivot->role->value])
                ->all() ?? [],
            // The bell: initial state; afterwards it fetches /notifications/summary.
            'notifications' => fn () => $request->user() === null ? null : [
                ...app(NotificationSummary::class)->for($request->user()),
                'pollSeconds' => max(1, (int) config('notifications.poll_seconds', 60)),
                'realtime' => config('broadcasting.default') === 'reverb',
            ],
            // "Viewing as X" banner (super-admin impersonation); null otherwise.
            'impersonation' => function () use ($request) {
                $impersonation = app(Impersonation::class);

                if (! $request->hasSession() || ! $impersonation->active() || $request->user() === null) {
                    return null;
                }

                return [
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'endsAt' => $impersonation->endsAt()?->toIso8601String(),
                    'writeMode' => $impersonation->writeMode(),
                ];
            },
            // A super admin suspended the current workspace: a banner, no publishing.
            'workspaceSuspended' => fn () => (bool) app(CurrentWorkspace::class)->get()?->isSuspended(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
