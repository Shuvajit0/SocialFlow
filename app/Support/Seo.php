<?php

namespace App\Support;

/**
 * Search and social meta for a public page. Rendered on the server by
 * resources/views/app.blade.php (there is no Inertia SSR, so crawlers and
 * link previews would not see tags added in the browser).
 *
 * The title follows the browser's title format (resources/js/app.tsx):
 * "{title} - {app name}". Structured data (JSON-LD) goes to the view only
 * (Inertia's withViewData('jsonLd', ...)), not into the page props.
 */
final class Seo
{
    /**
     * @return array<string, mixed>
     */
    public static function for(string $title, string $description, string $path, bool $index = true): array
    {
        $app = (string) config('app.name');
        $canonical = self::url($path);
        $fullTitle = $title === '' ? $app : "{$title} - {$app}";

        return [
            'title' => $title,
            'full_title' => $fullTitle,
            'description' => $description,
            'canonical' => $canonical,
            'index' => $index,
            'og' => [
                'type' => 'website',
                'site_name' => $app,
                'url' => $canonical,
                'title' => $fullTitle,
                'description' => $description,
                'image' => self::url('/og-image.png'),
                'image_width' => 1200,
                'image_height' => 630,
            ],
            'twitter' => [
                'card' => 'summary_large_image',
                'title' => $fullTitle,
                'description' => $description,
                'image' => self::url('/og-image.png'),
            ],
        ];
    }

    /**
     * Absolute URL on APP_URL (not the request host), without a query string.
     */
    public static function url(string $path): string
    {
        $base = rtrim((string) config('app.url'), '/');
        $path = '/'.ltrim((string) parse_url($path, PHP_URL_PATH), '/');

        return $path === '/' ? $base.'/' : $base.$path;
    }
}
