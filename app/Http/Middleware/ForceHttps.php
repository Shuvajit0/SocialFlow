<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * security.force_https: plain http GET / HEAD requests get a 301 to https;
 * other methods a 403 (a redirect would turn a POST into a GET). /up stays
 * reachable over http for internal health checks.
 */
class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('security.force_https') || $request->isSecure() || $request->is('up')) {
            return $next($request);
        }

        if (! $request->isMethodSafe()) {
            abort(403, 'HTTPS required.');
        }

        return redirect()->to('https://'.$request->getHttpHost().$request->getRequestUri(), 301);
    }
}
