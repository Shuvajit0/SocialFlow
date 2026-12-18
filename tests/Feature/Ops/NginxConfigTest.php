<?php

/**
 * deploy/nginx: compression snippets and the deploy guide that points to
 * them (docs/DEPLOY.md). `nginx -t` itself runs on the server; this keeps
 * the files from losing a content type or their documentation.
 */
const COMPRESSED_TYPES = [
    'text/css',
    'application/javascript',
    'text/javascript',
    'application/json',
    'application/ld+json',
    'image/svg+xml',
    'application/xml',
    'text/xml',
];

/**
 * @return array<int, string> the MIME types listed after `$directive`
 */
function nginxTypes(string $conf, string $directive): array
{
    preg_match('/^\s*'.preg_quote($directive, '/').'\s+([^;]+);/m', $conf, $match);

    return preg_split('/\s+/', trim($match[1] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
}

it('turns gzip on for CSS, JS, JSON, SVG and XML (HTML is implicit)', function () {
    $conf = (string) file_get_contents(base_path('deploy/nginx/compression.conf'));

    expect($conf)->toMatch('/^gzip on;$/m')
        ->toMatch('/^gzip_vary on;$/m')
        ->toMatch('/^gzip_proxied any;$/m');

    $types = nginxTypes($conf, 'gzip_types');
    expect($types)->toContain(...COMPRESSED_TYPES)
        // Listing text/html makes `nginx -t` warn: it is always compressed.
        ->not->toContain('text/html');
});

it('offers brotli for the same types, in its own file', function () {
    $conf = (string) file_get_contents(base_path('deploy/nginx/brotli.conf'));

    expect($conf)->toMatch('/^brotli on;$/m')
        ->and(nginxTypes($conf, 'brotli_types'))
        ->toEqualCanonicalizing(nginxTypes((string) file_get_contents(base_path('deploy/nginx/compression.conf')), 'gzip_types'));

    // gzip must not depend on the brotli module.
    expect((string) file_get_contents(base_path('deploy/nginx/compression.conf')))->not->toContain('brotli');
});

it('documents both snippets and a compression check in the deploy guide', function () {
    $guide = (string) file_get_contents(base_path('docs/DEPLOY.md'));

    expect($guide)
        ->toContain('`deploy/nginx/compression.conf`')
        ->toContain('`deploy/nginx/brotli.conf`')
        ->toContain('**Compression on**')
        ->toContain('Accept-Encoding: br, gzip')
        ->toContain('content-encoding');
});

it('raises the PHP-FPM buffers above the 4 KB default', function () {
    $conf = (string) file_get_contents(base_path('deploy/nginx/fastcgi-buffers.conf'));

    expect($conf)
        ->toMatch('/^fastcgi_buffer_size 16k;$/m')
        ->toMatch('/^fastcgi_buffers 16 16k;$/m')
        // Pasted into Forge's PHP block: it must say where.
        ->toContain('location ~ \\.php$')
        ->toContain('include fastcgi_params;');
});

it('documents where the FastCGI buffers go and the 502 they prevent', function () {
    $guide = (string) file_get_contents(base_path('docs/DEPLOY.md'));

    expect($guide)
        ->toContain('`deploy/nginx/fastcgi-buffers.conf`')
        ->toContain('**FastCGI buffers**')
        ->toContain('fastcgi_buffer_size 16k;')
        ->toContain('fastcgi_buffers 16 16k;')
        ->toContain('location ~ \\.php$');

    // The troubleshooting row names the error and the fix.
    $row = collect(explode("\n", $guide))->first(fn ($line) => str_contains($line, 'upstream sent too big header') && str_starts_with($line, '|'));
    expect($row)->not->toBeNull()
        ->toContain('502')
        ->toContain('fastcgi-buffers.conf');
});

it('keeps response headers well under the Nginx header buffer', function (string $path) {
    // Nginx's default proxy/FastCGI header buffer is 4 KB on most servers;
    // more gives a 502 "upstream sent too big header". The Link preload
    // header is capped in bootstrap/app.php for this reason.
    $response = $this->get($path)->assertOk();
    $size = strlen((string) $response->baseResponse->headers);

    expect($size)->toBeLessThan(3500);
})->with(['/', '/pricing', '/login']);
