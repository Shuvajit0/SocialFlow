<?php

namespace App\Http\Middleware;

use App\Support\Translations;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the UI locale: the `locale` cookie, then the browser's
 * Accept-Language, limited to config('app.locales'); otherwise the default.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = Translations::supported();
        $cookie = $request->cookie('locale');

        $locale = is_string($cookie) && in_array($cookie, $supported, true)
            ? $cookie
            : ($request->getPreferredLanguage($supported) ?? $supported[0]);

        app()->setLocale($locale);

        return $next($request);
    }
}
