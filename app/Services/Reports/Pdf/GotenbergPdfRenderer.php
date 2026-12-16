<?php

namespace App\Services\Reports\Pdf;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Gotenberg 8 (Chromium route). The container itself must run with
 * JavaScript off and only data: URIs allowed (docs/PLAN.md, "Reports:
 * production deploy"):
 *
 *   --chromium-disable-javascript=true
 *   --chromium-allow-list='^(data:|file:///tmp/.*index\.html$)'
 *   --chromium-deny-list='^(file|https?|ftp|wss?):'
 *
 * Per request: don't wait for network idle (there is no network), and the
 * page's CSP allows data: only.
 */
class GotenbergPdfRenderer implements PdfRenderer
{
    public const FIELDS = [
        'paperWidth' => '8.27',
        'paperHeight' => '11.7',
        'marginTop' => '0',
        'marginBottom' => '0',
        'marginLeft' => '0',
        'marginRight' => '0',
        'preferCssPageSize' => 'true',
        'printBackground' => 'true',
        'skipNetworkIdleEvent' => 'true',
        'failOnResourceLoadingFailed' => 'false',
    ];

    public function __construct(
        protected string $url,
        protected int $timeout = 90,
    ) {}

    public function render(string $html): string
    {
        try {
            $response = Http::timeout($this->timeout)
                ->attach('files', $html, 'index.html', ['Content-Type' => 'text/html'])
                ->post(rtrim($this->url, '/').'/forms/chromium/convert/html', self::FIELDS);
        } catch (ConnectionException $e) {
            throw new PdfRenderException('Gotenberg is not reachable: '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful() || ! str_starts_with($response->body(), '%PDF')) {
            throw new PdfRenderException("Gotenberg failed ({$response->status()}): ".Str::limit($response->body(), 300));
        }

        return $response->body();
    }
}
