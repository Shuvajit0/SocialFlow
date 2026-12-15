<?php

namespace App\Http\Controllers\Concerns;

use App\Support\CurrentWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Shortcuts for controllers; the role rules themselves live in
 * App\Policies\WorkspacePolicy.
 */
trait ChecksWorkspaceRole
{
    protected function allowsInWorkspace(Request $request, string $ability): bool
    {
        $workspace = app(CurrentWorkspace::class)->get();

        return $workspace !== null && Gate::forUser($request->user())->allows($ability, $workspace);
    }

    protected function canEditContent(Request $request): bool
    {
        return $this->allowsInWorkspace($request, 'editContent');
    }

    protected function canManageChannels(Request $request): bool
    {
        return $this->allowsInWorkspace($request, 'manageChannels');
    }
}
