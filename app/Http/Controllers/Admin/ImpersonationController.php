<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminActionRequest;
use App\Models\User;
use App\Services\Admin\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Leaving an impersonation and turning on write mode. These run as the
 * impersonated user, so they sit outside the `super-admin` middleware and
 * only need an active impersonation (404 otherwise).
 */
class ImpersonationController extends Controller
{
    public function __construct(protected Impersonation $impersonation) {}

    public function writeMode(AdminActionRequest $request): RedirectResponse
    {
        $this->ensureActive();

        $admin = User::findOrFail($this->impersonation->adminId());
        $this->impersonation->enableWrite($admin, $request->user(), $request->reason());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Write mode is on. Every change is recorded in the audit log.']);

        return back();
    }

    public function destroy(Request $request): Response
    {
        $this->ensureActive();

        $admin = $this->impersonation->stop();

        $target = $admin === null ? route('login') : route('admin.dashboard');

        return $request->header('X-Inertia') ? Inertia::location($target) : redirect()->to($target);
    }

    protected function ensureActive(): void
    {
        abort_unless($this->impersonation->active(), 404);
    }
}
