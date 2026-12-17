<?php

use App\Http\Middleware\SecurityHeaders;
use App\Models\User;

it('sends the security headers on every page', function () {
    $response = $this->get('/');

    $response->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy');

    expect($response->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'");
});

it('gives the inline script the CSP nonce', function () {
    $response = $this->get('/');

    preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $m);

    expect($m[1] ?? null)->not->toBeEmpty()
        ->and($response->getContent())->toContain('<script nonce="'.$m[1].'"');

    // A new nonce per response.
    preg_match("/'nonce-([^']+)'/", (string) $this->get('/')->headers->get('Content-Security-Policy'), $again);
    expect($again[1])->not->toBe($m[1]);
});

it('allows images only from our origin and the media disk, never a social CDN', function () {
    config([
        'media.disk' => 'r2',
        'filesystems.disks.r2.endpoint' => 'https://acc123.r2.cloudflarestorage.com',
        'filesystems.disks.r2.url' => 'https://media.socialflow.app',
    ]);

    $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

    preg_match('/img-src ([^;]+)/', $csp, $img);

    expect($img[1])->toBe("'self' data: blob: https://acc123.r2.cloudflarestorage.com https://media.socialflow.app");

    foreach (['fbcdn', 'twimg', 'licdn', 'cdninstagram', 'pinimg', 'ytimg', 'tiktokcdn', 'googleusercontent'] as $cdn) {
        expect($csp)->not->toContain($cdn);
    }
});

it('lets the browser reach Reverb when it is the broadcaster', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.options' => ['host' => 'app.socialflow.app', 'port' => 443, 'scheme' => 'https'],
    ]);

    expect((string) $this->get('/')->headers->get('Content-Security-Policy'))
        ->toContain("connect-src 'self' wss://app.socialflow.app;");
});

it('can send the policy report-only, or not at all', function () {
    config(['security.csp.report_only' => true]);
    $response = $this->get('/');
    expect($response->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and($response->headers->get('Content-Security-Policy-Report-Only'))->toContain("default-src 'self'");

    config(['security.csp.enabled' => false]);
    expect($this->get('/')->headers->has('Content-Security-Policy-Report-Only'))->toBeFalse();
});

it('sends HSTS only over https when enabled', function () {
    config(['security.hsts.enabled' => true]);

    expect($this->get('/')->headers->has('Strict-Transport-Security'))->toBeFalse();

    $this->get('https://localhost/')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

    config(['security.hsts.enabled' => false]);
    expect($this->get('https://localhost/')->headers->has('Strict-Transport-Security'))->toBeFalse();
});

it('redirects http to https when forced, except the health check', function () {
    config(['security.force_https' => true]);

    $this->get('http://localhost/login?x=1')->assertRedirect('https://localhost/login?x=1')->assertStatus(301);
    $this->post('http://localhost/login')->assertForbidden();
    $this->get('https://localhost/login')->assertOk();
});

it('uses a secure, http-only, lax session cookie on deployed environments', function () {
    $config = fn (string $env) => (function () use ($env) {
        $previous = [$_SERVER['APP_ENV'] ?? null, $_ENV['APP_ENV'] ?? null, getenv('APP_ENV')];
        $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = $env;
        putenv("APP_ENV={$env}");

        try {
            return require config_path('session.php');
        } finally {
            [$_SERVER['APP_ENV'], $_ENV['APP_ENV']] = [$previous[0], $previous[1]];
            putenv('APP_ENV='.($previous[2] === false ? '' : $previous[2]));
        }
    })();

    expect($config('production')['secure'])->toBeTrue()
        ->and($config('staging')['secure'])->toBeTrue()
        ->and($config('production')['http_only'])->toBeTrue()
        ->and($config('production')['same_site'])->toBe('lax')
        ->and($config('local')['secure'])->toBeNull();
});

it('logs in over https with the hardened cookie', function () {
    config(['session.secure' => true]);
    $user = User::factory()->create();

    $response = $this->post('https://localhost/login', ['email' => $user->email, 'password' => 'password']);

    $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === config('session.cookie'));

    expect($cookie?->isSecure())->toBeTrue()
        ->and($cookie?->isHttpOnly())->toBeTrue()
        ->and($cookie?->getSameSite())->toBe('lax');
});

it('builds the policy without a media host for a local disk', function () {
    config(['media.disk' => 'local']);

    expect(app(SecurityHeaders::class)->policy('abc'))
        ->toContain("img-src 'self' data: blob:;")
        ->toContain("script-src 'self' 'nonce-abc'");
});
