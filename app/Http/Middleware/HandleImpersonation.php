<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * While a super admin views the app as a customer (Impersonation):
 *
 * - after config('admin.impersonation_minutes') it ends on its own;
 * - billing, password / 2FA / passkeys, data export, account and workspace
 *   deletion and ownership transfer are always 403, write mode or not;
 * - read-only by default: every other non-GET request is 403, except leaving
 *   (exit, logout) and turning on write mode;
 * - in write mode every successful write gets an audit row (route name and
 *   ids only, never the request body).
 */
class HandleImpersonation
{
    /** Always blocked while impersonating (route names). */
    public const BLOCKED = [
        'billing.*',
        'workspace.destroy',
        'workspace.transfer',
        'profile.destroy',
        'user-password.update',
        'password.confirm*',
        'security.edit',
        'two-factor.*',
        'passkey.*',
        'passkeys.*',
        'data-export.*',
        'profile.update',
    ];

    /** Writes that work in read-only mode. */
    public const ALWAYS_ALLOWED = ['admin.impersonate.exit', 'admin.impersonate.write-mode', 'logout'];

    public function __construct(protected Impersonation $impersonation, protected AdminAudit $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $this->impersonation->active()) {
            return $next($request);
        }

        $targetId = (int) $request->session()->get(Impersonation::SESSION_KEY.'.target_id');

        // Logged out (or switched) some other way: drop the stale state.
        if (Auth::id() !== $targetId) {
            $request->session()->forget(Impersonation::SESSION_KEY);

            return $next($request);
        }

        if ($this->impersonation->expired()) {
            $this->impersonation->stop('user.impersonate.timeout');

            return $this->toAdmin($request, 'Your 30-minute view-as session ended.');
        }

        // Logging out ends the impersonation instead of the admin's session.
        if ($request->routeIs('logout')) {
            $this->impersonation->stop();

            return $this->toAdmin($request, 'Stopped viewing as the user.');
        }

        // The panel itself is closed while impersonating (404, like EnsureSuperAdmin).
        if ($request->routeIs('admin.*') && ! $request->routeIs(...self::ALWAYS_ALLOWED)) {
            abort(404);
        }

        if ($request->routeIs(...self::BLOCKED)) {
            abort(403, 'Not available while viewing as a user.');
        }

        $write = ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);

        if (! $write || $request->routeIs(...self::ALWAYS_ALLOWED)) {
            return $next($request);
        }

        if (! $this->impersonation->writeMode()) {
            abort(403, 'Read-only: turn on write mode in the banner to make changes as this user.');
        }

        $adminId = $this->impersonation->adminId();
        $route = $request->route();
        $response = $next($request);

        if ($response->getStatusCode() < 400 && ($admin = User::find($adminId)) !== null) {
            $this->audit->record($admin, 'user.impersonate.request', User::find($targetId), (string) $request->session()->get(Impersonation::SESSION_KEY.'.reason', 'Write mode'), [
                'method' => $request->method(),
                'route' => $route?->getName(),
                'parameters' => collect($route?->parameters() ?? [])
                    ->map(fn ($value) => is_object($value) && method_exists($value, 'getKey') ? $value->getKey() : (is_scalar($value) ? $value : null))
                    ->all(),
                'status' => $response->getStatusCode(),
            ]);
        }

        return $response;
    }

    protected function toAdmin(Request $request, string $message): Response
    {
        $url = route('admin.dashboard');

        if ($request->header('X-Inertia')) {
            return response('', 409, ['X-Inertia-Location' => $url]);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'redirect' => $url], 409);
        }

        return redirect()->to($url)->with('status', $message);
    }
}
