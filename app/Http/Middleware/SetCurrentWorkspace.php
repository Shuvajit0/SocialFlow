<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the authenticated user's current workspace for this request.
 *
 * - If `current_workspace_id` is valid and the user is a member, it is used.
 * - Otherwise the user is switched to their first workspace (and it is saved).
 * - If the user has no workspace at all, they are sent to create one.
 */
class SetCurrentWorkspace
{
    public function __construct(protected CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $workspace = $user->current_workspace_id === null
            ? null
            : $user->workspaces()->whereKey($user->current_workspace_id)->first();

        if ($workspace === null) {
            $workspace = $user->workspaces()->orderBy('workspaces.id')->first();

            if ($workspace === null) {
                return redirect()->route('workspaces.create');
            }

            $user->forceFill(['current_workspace_id' => $workspace->getKey()])->save();
        }

        $user->setRelation('currentWorkspace', $workspace);
        $this->current->set($workspace);

        return $next($request);
    }
}
