<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every response (docs/DEPLOY.md, "Security").
 *
 * CSP: scripts only from our origin or with this request's nonce (Vite's tags
 * and the inline appearance script in app.blade.php carry it). Images and
 * video come from our origin (channel avatars are stored and served by us,
 * never hot-linked from a social CDN) and the media disk (R2 temporary URLs).
 * Skipped while the Vite dev server runs (local only).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $csp = config('security.csp.enabled') && ! Vite::isRunningHot();

        if ($csp) {
            Vite::useCspNonce();
        }

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (config('security.hsts.enabled') && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age='.(int) config('security.hsts.max_age')
                .(config('security.hsts.include_subdomains') ? '; includeSubDomains' : ''));
        }

        if ($csp && ! $headers->has('Content-Security-Policy')) {
            $name = config('security.csp.report_only') ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
            $headers->set($name, $this->policy((string) Vite::cspNonce()));
        }

        return $response;
    }

    public function policy(string $nonce): string
    {
        $media = implode(' ', array_filter(['\'self\'', 'data:', 'blob:', ...$this->mediaHosts()]));

        $directives = [
            'default-src' => "'self'",
            'base-uri' => "'self'",
            'object-src' => "'none'",
            'frame-ancestors' => "'none'",
            'script-src' => "'self' 'nonce-{$nonce}'",
            // React / Recharts set inline style attributes.
            'style-src' => "'self' 'unsafe-inline'",
            'img-src' => $media,
            'media-src' => $media,
            'font-src' => "'self' data:",
            'connect-src' => implode(' ', array_filter(["'self'", ...$this->websocketHosts()])),
            // Stripe Checkout / Customer Portal are full page redirects.
            'form-action' => "'self' https://checkout.stripe.com https://billing.stripe.com",
            'frame-src' => "'none'",
            'worker-src' => "'self' blob:",
            'manifest-src' => "'self'",
        ];

        if (config('security.force_https')) {
            $directives['upgrade-insecure-requests'] = '';
        }

        return implode('; ', array_map(
            fn (string $name, string $value) => trim("{$name} {$value}"),
            array_keys($directives),
            $directives,
        ));
    }

    /**
     * Origins of the media disk's URLs (R2: the S3 endpoint for temporary
     * URLs, plus the public / custom domain if set). Local disks: none.
     *
     * @return list<string>
     */
    protected function mediaHosts(): array
    {
        $disk = (array) config('filesystems.disks.'.config('media.disk'), []);

        if (($disk['driver'] ?? null) !== 's3') {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($url) => self::origin($url),
            [$disk['endpoint'] ?? null, $disk['url'] ?? null],
        ))));
    }

    /**
     * The Reverb websocket the browser connects to (VITE_REVERB_*), when
     * Reverb is the broadcaster.
     *
     * @return list<string>
     */
    protected function websocketHosts(): array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return [];
        }

        $options = (array) config('broadcasting.connections.reverb.options', []);
        $host = $options['host'] ?? null;

        if (blank($host)) {
            return [];
        }

        $scheme = ($options['scheme'] ?? 'https') === 'https' ? 'wss' : 'ws';
        $port = (int) ($options['port'] ?? 443);
        $default = $scheme === 'wss' ? 443 : 80;

        return [$scheme.'://'.$host.($port !== $default ? ':'.$port : '')];
    }

    protected static function origin(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $parts = parse_url($url);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
