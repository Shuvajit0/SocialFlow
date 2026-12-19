<?php

namespace Tests\Support;

/**
 * Words that must not appear, in one place.
 *
 * PUBLIC_WORDS: copy the public pages must never show. The visual design
 * these pages follow came from a mockup of another product, with its own
 * name and features (automations, blog drafting, evergreen recycling, a
 * shared inbox, spreadsheet import, magic-link sign-in, auto crop, social
 * follow links); SocialFlow has none of them.
 *
 * CODE_WORDS: the mockup's product name, which must not leak into code
 * (tokens, classes, files, comments). This file is the only exception.
 */
final class ForbiddenCopy
{
    public const PUBLIC_WORDS = [
        'weekfold',
        'magic link',
        'automations',
        'evergreen',
        'shared inbox',
        'spreadsheet',
        'auto crop',
        'auto-crop',
        'follow us',
    ];

    public const CODE_WORDS = [
        'weekfold',
    ];

    /**
     * @return array<int, string> the public words found (whole words, any case)
     */
    public static function inPublicCopy(string $text): array
    {
        return self::find(self::PUBLIC_WORDS, $text);
    }

    /**
     * @return array<int, string> the code words found (anywhere, any case)
     */
    public static function inCode(string $text): array
    {
        return array_values(array_filter(
            self::CODE_WORDS,
            fn (string $word) => stripos($text, $word) !== false,
        ));
    }

    /**
     * @param  array<int, string>  $words
     * @return array<int, string>
     */
    private static function find(array $words, string $text): array
    {
        return array_values(array_filter(
            $words,
            fn (string $word) => preg_match('/\b'.preg_quote($word, '/').'\b/iu', $text) === 1,
        ));
    }
}
