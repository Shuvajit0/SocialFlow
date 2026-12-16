<?php

namespace App\Services\Ai;

use App\Services\Posts\PostValidator;
use App\Services\Social\Data\ProviderLimits;

/**
 * Makes AI text fit a platform limit, measured exactly like PostValidator
 * (X: twitter-text weighted length, URL = 23, emoji / CJK = 2). Models often
 * overshoot a character budget; this is the guarantee.
 */
class TextFitter
{
    public const ELLIPSIS = '…';

    public static function fits(string $text, ProviderLimits $limits): bool
    {
        return PostValidator::length($text, $limits) <= $limits->maxCharacters;
    }

    /**
     * The text unchanged if it fits; otherwise the longest prefix (cut at a
     * word boundary when one is near) plus "…" that fits.
     */
    public static function fit(string $text, ProviderLimits $limits): string
    {
        $text = trim($text);

        if (self::fits($text, $limits)) {
            return $text;
        }

        // Grapheme clusters, so emoji sequences and conjuncts are never split.
        $graphemes = preg_split('/(\X)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];

        // Longest prefix (in graphemes) whose cut fits: binary search, since
        // the measured length grows with the prefix.
        $lo = 0;
        $hi = count($graphemes);

        while ($lo < $hi) {
            $mid = intdiv($lo + $hi + 1, 2);

            if (self::fits(self::cut($graphemes, $mid), $limits)) {
                $lo = $mid;
            } else {
                $hi = $mid - 1;
            }
        }

        $prefix = implode('', array_slice($graphemes, 0, $lo));

        // Back off to the last whitespace if it keeps most of the text.
        $space = self::lastWhitespace($prefix);

        if ($space !== null && $space >= (int) (mb_strlen($prefix) * 0.6)) {
            $candidate = self::withEllipsis(mb_substr($prefix, 0, $space));

            if (self::fits($candidate, $limits)) {
                return $candidate;
            }
        }

        $result = self::cut($graphemes, $lo);

        return self::fits($result, $limits) ? $result : '';
    }

    /**
     * @param  array<int, string>  $graphemes
     */
    protected static function cut(array $graphemes, int $count): string
    {
        return self::withEllipsis(implode('', array_slice($graphemes, 0, $count)));
    }

    protected static function withEllipsis(string $prefix): string
    {
        // Regex, not rtrim(): rtrim's character list is bytes and would cut
        // multibyte characters (the dashes) apart.
        $prefix = (string) preg_replace('/[\s,;:\-–—]+$/u', '', $prefix);

        return $prefix === '' ? '' : $prefix.self::ELLIPSIS;
    }

    protected static function lastWhitespace(string $text): ?int
    {
        if (! preg_match_all('/\s/u', $text, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $byteOffset = end($m[0])[1];

        return mb_strlen(substr($text, 0, $byteOffset));
    }
}
