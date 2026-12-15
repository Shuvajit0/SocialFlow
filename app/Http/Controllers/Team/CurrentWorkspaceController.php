<?php

namespace App\Http\Controllers\Team;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CurrentWorkspaceController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
        ]);

        $workspace = Workspace::query()->find($data['workspace_id']);

        abort_unless($workspace !== null && $request->user()->switchWorkspace($workspace), 403);

        return to_route('dashboard');
    }
}
