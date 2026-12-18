<?php

use App\Models\User;
use App\Notifications\WelcomeNotification;
use Illuminate\Support\Facades\File;

/**
 * The "SF" lettermark's path data, read from its single source.
 *
 * @return array{s: string, f: string}
 */
function brandMark(): array
{
    $brand = (string) file_get_contents(resource_path('js/lib/brand.ts'));
    preg_match("/MARK_S\s*=\s*'([^']+)'/", $brand, $s);
    preg_match("/MARK_F\s*=\s*'([^']+)'/", $brand, $f);

    return ['s' => $s[1] ?? '', 'f' => $f[1] ?? ''];
}

/**
 * Every text file under the given paths (relative to the project root).
 *
 * @return array<string, string> path => contents
 */
function brandFiles(array $paths): array
{
    $files = [];

    foreach ($paths as $path) {
        $full = base_path($path);
        $list = is_dir($full) ? File::allFiles($full) : [new SplFileInfo($full)];

        foreach ($list as $file) {
            if (in_array($file->getExtension(), ['tsx', 'ts', 'php', 'svg', 'html', 'cjs', 'mjs', 'css', 'json'], true)) {
                $files[$file->getPathname()] = (string) file_get_contents($file->getPathname());
            }
        }
    }

    return $files;
}

it('ships no Laravel logo anywhere', function () {
    $files = brandFiles(['resources', 'scripts', 'public/favicon.svg', 'app']);

    expect($files)->not->toBeEmpty();

    foreach ($files as $path => $contents) {
        expect($contents)
            ->not->toContain('M17.2 5.63325', "Laravel logo path in {$path}")
            ->not->toContain('laravel.com/img', "Laravel logo image in {$path}")
            ->not->toContain('Laravel Logo', "Laravel logo alt text in {$path}");
    }
});

it('draws the app logo and the favicon from the same SF mark', function () {
    ['s' => $s, 'f' => $f] = brandMark();

    expect($s)->not->toBe('')->and($f)->not->toBe('');

    // The component imports the paths; favicon.svg has them inline.
    expect((string) file_get_contents(resource_path('js/components/app-logo-icon.tsx')))
        ->toContain("from '@/lib/brand'")
        ->toContain('d={MARK_S}')
        ->toContain('d={MARK_F}');
    expect((string) file_get_contents(public_path('favicon.svg')))
        ->toContain('d="'.$s.'"')
        ->toContain('d="'.$f.'"')
        ->toContain('prefers-color-scheme: dark');
});

it('has every favicon and card image at its size', function () {
    expect(array_slice(getimagesize(public_path('apple-touch-icon.png')), 0, 2))->toBe([180, 180])
        ->and(array_slice(getimagesize(public_path('og-image.png')), 0, 2))->toBe([1200, 630]);

    // favicon.ico: an ICO header with 16 and 32 px images.
    $ico = (string) file_get_contents(public_path('favicon.ico'));
    $count = unpack('v', substr($ico, 4, 2))[1];
    $sizes = [];

    for ($i = 0; $i < $count; $i++) {
        $sizes[] = ord($ico[6 + 16 * $i]) ?: 256;
    }

    expect(substr($ico, 0, 4))->toBe("\0\0\1\0")
        ->and($sizes)->toContain(16, 32);
});

it('puts the SF mark in the email header instead of the Laravel logo', function () {
    $user = User::factory()->create(['name' => 'Rina Das']);

    $html = (string) (new WelcomeNotification('pro', 14))->toMail($user)->render();

    expect($html)
        ->toContain('data-brand-mark')
        ->toContain('>SF</td>')
        ->toContain(config('app.name'))
        ->not->toContain('laravel.com/img')
        ->not->toContain('Laravel Logo');
});

it('names the app SocialFlow by default', function (string $file) {
    $env = (string) file_get_contents(base_path($file));

    expect($env)->toMatch('/^APP_NAME=SocialFlow$/m')
        ->not->toContain('APP_NAME=Laravel');
})->with(['.env.example', '.env.e2e.example', 'deploy/env.staging.example']);

it('falls back to SocialFlow, not Laravel, without APP_NAME', function () {
    expect((string) file_get_contents(config_path('app.php')))->toContain("env('APP_NAME', 'SocialFlow')")
        ->and((string) file_get_contents(resource_path('views/app.blade.php')))->not->toContain("'Laravel'")
        ->and((string) file_get_contents(resource_path('js/app.tsx')))->not->toContain("'Laravel'");
});
