<?php

namespace App\Services\Social\Text;

use Normalizer;

/**
 * X (Twitter) weighted text length, following twitter-text v3 (the same rules
 * the composer uses through the `twitter-text` npm package):
 *
 * - text is NFC normalized;
 * - every URL counts as 23, however long it is;
 * - an emoji (including ZWJ sequences, skin tones, flags, keycaps) counts as 2;
 * - code points in U+0000–U+10FF, U+2000–U+200D, U+2010–U+201F and
 *   U+2032–U+2037 count as 1 (Latin, Cyrillic, Greek, Arabic, Hebrew, Indic
 *   scripts such as Bangla, ...);
 * - everything else (CJK, other astral characters, ...) counts as 2.
 *
 * tests/Fixtures/x-text-length.json is checked against both implementations.
 */
class XTextLength
{
    public const URL_LENGTH = 23;

    private const SCALE = 100;

    private const DEFAULT_WEIGHT = 200;

    /** @var array<int, array{0: int, 1: int, 2: int}> [start, end, weight] */
    private const RANGES = [
        [0, 4351, 100],
        [8192, 8205, 100],
        [8208, 8223, 100],
        [8242, 8247, 100],
    ];

    /**
     * One emoji as twemoji-parser sees it: a flag, a keycap, or a pictograph
     * (text-style ones such as © only with VS16 or a skin tone) with optional
     * modifiers and ZWJ-joined parts.
     */
    private const EMOJI = '/('
        .'\p{Regional_Indicator}{2}'
        .'|[#*0-9]\x{FE0F}?\x{20E3}'
        .'|(?:\p{Extended_Pictographic}(?:\x{FE0F}|[\x{1F3FB}-\x{1F3FF}])|\p{Emoji_Presentation}[\x{1F3FB}-\x{1F3FF}]?)'
        .'\x{FE0F}?(?:\x{200D}\p{Extended_Pictographic}[\x{FE0F}\x{1F3FB}-\x{1F3FF}]*)*'
        .')/u';

    private static ?string $urlPattern = null;

    public static function weightedLength(string $text): int
    {
        $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;

        $weighted = 0;
        $offset = 0;

        foreach (self::urlSpans($text) as [$start, $length]) {
            $weighted += self::weighTextSegment(substr($text, $offset, $start - $offset));
            $weighted += self::URL_LENGTH * self::SCALE;
            $offset = $start + $length;
        }

        $weighted += self::weighTextSegment(substr($text, $offset));

        return intdiv($weighted, self::SCALE);
    }

    /**
     * Byte offsets and lengths of the URLs twitter-text would extract.
     *
     * @return array<int, array{0: int, 1: int}>
     */
    public static function urlSpans(string $text): array
    {
        if (! preg_match_all(self::urlPattern(), $text, $matches, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $spans = [];

        foreach ($matches[0] as [$url, $start]) {
            // Trailing punctuation is not part of the URL ("see example.com.").
            $trimmed = preg_replace('/[.,!?:;\'")\]]+$/u', '', $url);

            if ($trimmed !== '') {
                $spans[] = [$start, strlen($trimmed)];
            }
        }

        return $spans;
    }

    private static function weighTextSegment(string $segment): int
    {
        if ($segment === '') {
            return 0;
        }

        $weight = 0;

        // Odd items are emoji (captured delimiters), even items plain text.
        // Not \X: PCRE2 < 10.43 glues adjacent pictographs into one cluster.
        $parts = preg_split(self::EMOJI, $segment, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];

        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                $weight += self::DEFAULT_WEIGHT;

                continue;
            }

            foreach (mb_str_split($part) as $char) {
                $weight += self::characterWeight(mb_ord($char));
            }
        }

        return $weight;
    }

    private static function characterWeight(int $codePoint): int
    {
        foreach (self::RANGES as [$start, $end, $weight]) {
            if ($codePoint >= $start && $codePoint <= $end) {
                return $weight;
            }
        }

        return self::DEFAULT_WEIGHT;
    }

    private static function urlPattern(): string
    {
        if (self::$urlPattern !== null) {
            return self::$urlPattern;
        }

        /** @var array<int, string> $tlds */
        $tlds = require __DIR__.'/x-tlds.php';
        $tld = implode('|', array_map(fn (string $t) => preg_quote($t, '~'), $tlds));

        return self::$urlPattern = '~'
            // Not glued to a word, an @mention, a $cashtag or another URL.
            .'(?<![\p{L}\p{N}@#$/._\-])'
            .'(?:https?://)?'
            .'(?:[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?\.)+'
            ."(?:{$tld})"
            .'(?![a-z0-9@+\-])'
            .'(?::[0-9]+)?'
            .'(?:[/?#][^\s]*)?'
            .'~iu';
    }
}
