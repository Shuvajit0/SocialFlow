<?php

namespace App\Http\Controllers\Team;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Policies\WorkspacePolicy;
use App\Services\Privacy\OwnershipTransfer;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * POST /workspace/transfer: the billing owner hands the current workspace to
 * another owner / admin (OwnershipTransfer), with their password.
 */
class OwnershipTransferController extends Controller
{
    public function store(Request $request, OwnershipTransfer $transfer): RedirectResponse
    {
        $workspace = app(CurrentWorkspace::class)->get() ?? abort(404);

        abort_unless(app(WorkspacePolicy::class)->deleteWorkspace($request->user(), $workspace), 403);

        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'password' => ['required', 'string', 'current_password'],
        ]);

        $to = User::query()->find($data['user_id']);

        if ($to === null || ! $workspace->hasMember($to)) {
            return back()->withErrors(['user_id' => 'Ownership can only go to an owner or admin of this workspace.']);
        }

        $transfer->transfer($workspace, $to);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$to->name} is now the billing owner."]);

        return to_route('workspace-settings.edit');
    }
}
