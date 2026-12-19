<?php

namespace App\Support;

use Illuminate\Support\Facades\Vite;
use Throwable;

/**
 * The two Latin font files every page paints with first (display and body),
 * so app.blade.php can preload them next to the JavaScript instead of after
 * the stylesheet asks for them. Without a build manifest (tests, a fresh
 * checkout) there is nothing to preload.
 */
final class FontPreloads
{
    public const FILES = [
        'node_modules/@fontsource-variable/bricolage-grotesque/files/bricolage-grotesque-latin-opsz-normal.woff2',
        'node_modules/@fontsource-variable/instrument-sans/files/instrument-sans-latin-wght-normal.woff2',
    ];

    /**
     * @return array<int, string>
     */
    public static function urls(): array
    {
        try {
            return array_map(fn (string $file) => Vite::asset($file), self::FILES);
        } catch (Throwable) {
            return [];
        }
    }
}
