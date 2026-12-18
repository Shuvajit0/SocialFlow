<?php

namespace App\Support;

/**
 * The UI strings of a locale for the browser (lang/{locale}.json, keyed by
 * the English text). The fallback locale is the keys themselves, so it sends
 * nothing and keeps public pages small.
 */
final class Translations
{
    /** @var array<string, array<string, string>> */
    private static array $cache = [];

    /**
     * @return array<string, string>
     */
    public static function for(string $locale): array
    {
        if ($locale === config('app.fallback_locale', 'en') || ! preg_match('/^[A-Za-z_-]{2,10}$/', $locale)) {
            return [];
        }

        return self::$cache[$locale] ??= self::read($locale);
    }

    /**
     * @return array<string, string>
     */
    private static function read(string $locale): array
    {
        $path = lang_path("{$locale}.json");

        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? array_filter($decoded, 'is_string') : [];
    }

    /**
     * @return array<int, string>
     */
    public static function supported(): array
    {
        $locales = array_values(array_filter((array) config('app.locales', ['en']), 'is_string'));

        return $locales === [] ? [(string) config('app.fallback_locale', 'en')] : $locales;
    }
}
