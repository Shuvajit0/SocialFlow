<?php

namespace App\Http\Middleware;

use App\Services\Admin\Impersonation;
use App\Support\SuperAdmins;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The /admin panel: a 404 (never a 403, so the panel's existence isn't
 * revealed) unless the user is a super admin (listed, verified, 2FA
 * confirmed), the IP is allowed and the session is not impersonating.
 */
class EnsureSuperAdmin
{
    public function __construct(protected Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->impersonation->active() || ! SuperAdmins::ipAllowed($request) || ! SuperAdmins::is($request->user())) {
            abort(404);
        }

        return $next($request);
    }
}
