<?php

namespace App\Http\Middleware;

use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Channels, media and team pages are closed to clients
 * (WorkspacePolicy::viewWorkspaceTools). Runs after `workspace`.
 */
class EnsureWorkspaceTools
{
    public function __construct(protected CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $this->current->get();

        abort_unless($workspace !== null && Gate::forUser($request->user())->allows('viewWorkspaceTools', $workspace), 403);

        return $next($request);
    }
}
