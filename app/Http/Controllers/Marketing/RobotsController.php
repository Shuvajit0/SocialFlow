<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Support\Seo;
use Illuminate\Http\Response;

/**
 * robots.txt. Staging (security.noindex) disallows everything. Otherwise
 * only the signed-in app is disallowed; /admin is deliberately not listed,
 * it answers 404 to everyone but super admins and is not advertised here.
 */
class RobotsController extends Controller
{
    /** @var array<int, string> */
    public const DISALLOW = [
        '/dashboard', '/settings', '/posts', '/calendar', '/media', '/channels', '/members',
        '/agent', '/approvals', '/notifications', '/billing', '/workspace', '/workspaces',
        '/onboarding', '/reports', '/invitations',
    ];

    public function __invoke(): Response
    {
        $lines = ['User-agent: *'];

        if (config('security.noindex')) {
            $lines[] = 'Disallow: /';
        } else {
            foreach (self::DISALLOW as $path) {
                $lines[] = "Disallow: {$path}";
            }

            $lines[] = '';
            $lines[] = 'Sitemap: '.Seo::url('/sitemap.xml');
        }

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
