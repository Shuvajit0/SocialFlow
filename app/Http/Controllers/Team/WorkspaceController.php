<?php

namespace App\Http\Controllers\Team;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Notifications\WorkspaceDeletedNotification;
use App\Policies\WorkspacePolicy;
use App\Services\Privacy\WorkspaceEraser;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('workspaces/create', [
            'hasWorkspace' => $request->user()->workspaces()->exists(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
        ]);

        $workspace = Workspace::createFor($request->user(), trim($data['name']));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Created {$workspace->name}."]);

        return to_route('dashboard');
    }

    /**
     * Delete the current workspace and everything in it (WorkspaceEraser):
     * its billing owner only, with their password and the workspace's name
     * typed exactly. The owner gets a confirmation email.
     */
    public function destroy(Request $request, WorkspaceEraser $eraser): RedirectResponse
    {
        $workspace = app(CurrentWorkspace::class)->get() ?? abort(404);
        $user = $request->user();

        abort_unless(app(WorkspacePolicy::class)->deleteWorkspace($user, $workspace), 403);

        $request->validate([
            'password' => ['required', 'string', 'current_password'],
            'name' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) use ($workspace): void {
                if ($value !== $workspace->name) {
                    $fail('Type the workspace name exactly as shown.');
                }
            }],
        ]);

        $name = $workspace->name;
        $eraser->erase($workspace);

        $user->notify(new WorkspaceDeletedNotification($name));

        $next = $user->workspaces()->orderBy('name')->first();

        if ($next !== null) {
            $user->switchWorkspace($next);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Deleted {$name}."]);

        return $next === null ? to_route('workspaces.create') : to_route('dashboard');
    }
}
