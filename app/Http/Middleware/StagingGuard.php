<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staging only (docs/DEPLOY.md, "Staging"): an X-Robots-Tag noindex header
 * (APP_NOINDEX) and, when STAGING_BASIC_AUTH_USER / _PASSWORD are set, HTTP
 * basic auth in front of everything except the machine endpoints in
 * security.basic_auth_except.
 */
class StagingGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->needsPassword($request) && ! $this->authorized($request)) {
            $response = response('Authentication required.', 401, [
                'WWW-Authenticate' => 'Basic realm="Staging", charset="UTF-8"',
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        } else {
            $response = $next($request);
        }

        if (config('security.noindex')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    protected function needsPassword(Request $request): bool
    {
        if (blank(config('security.basic_auth.user')) || blank(config('security.basic_auth.password'))) {
            return false;
        }

        return ! $request->is(...(array) config('security.basic_auth_except', []));
    }

    protected function authorized(Request $request): bool
    {
        $user = (string) $request->getUser();
        $password = (string) $request->getPassword();

        // Both compared every time (constant time, no early exit on the user).
        $userOk = hash_equals((string) config('security.basic_auth.user'), $user);
        $passwordOk = hash_equals((string) config('security.basic_auth.password'), $password);

        return $userOk && $passwordOk;
    }
}
