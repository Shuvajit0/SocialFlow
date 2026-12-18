<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Support\Seo;
use Illuminate\Http\Response;

/**
 * sitemap.xml: the public pages only, on APP_URL.
 */
class SitemapController extends Controller
{
    /** @var array<int, string> */
    public const PATHS = ['/', '/pricing', '/register', '/privacy', '/terms', '/data-deletion', '/cookies'];

    public function __invoke(): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach (self::PATHS as $path) {
            $xml .= '  <url><loc>'.e(Seo::url($path)).'</loc></url>'."\n";
        }

        $xml .= '</urlset>'."\n";

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
