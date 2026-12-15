<?php

namespace App\Http\Controllers\Team;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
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
}
