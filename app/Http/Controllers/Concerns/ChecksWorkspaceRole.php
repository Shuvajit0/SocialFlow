<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\WorkspaceRole;
use App\Support\CurrentWorkspace;
use Illuminate\Http\Request;

trait ChecksWorkspaceRole
{
    /**
     * @param  array<int, WorkspaceRole>  $roles
     */
    protected function hasRole(Request $request, array $roles): bool
    {
        $workspace = app(CurrentWorkspace::class)->get();
        $role = $workspace === null ? null : $request->user()->roleIn($workspace);

        return in_array($role, $roles, true);
    }

    protected function canEditContent(Request $request): bool
    {
        return $this->hasRole($request, [WorkspaceRole::Owner, WorkspaceRole::Admin, WorkspaceRole::Editor]);
    }

    protected function canManageChannels(Request $request): bool
    {
        return $this->hasRole($request, [WorkspaceRole::Owner, WorkspaceRole::Admin]);
    }
}
