<?php

namespace App\Services\Reports;

use RuntimeException;

/**
 * Fonts of the PDF report. The stack (also the app's UI stack, see
 * resources/css/app.css) covers Latin, Bangla, Arabic, Hebrew, Devanagari,
 * Thai, Japanese, Chinese and Korean.
 *
 * cssFor() emits @font-face rules (base64 data: URIs, so neither Chrome nor
 * Gotenberg loads any file or URL) only for the font subsets the report's
 * text needs: for every code point, the first family in the stack that
 * covers it, like the browser's own fallback. A Latin-only report embeds no
 * CJK font; Chrome then subsets the used fonts again when printing.
 */
class ReportFonts
{
    /** Hangul Jamo, Compatibility Jamo, Jamo Extended-A/B, Syllables. */
    public const HANGUL = [[0x1100, 0x11FF], [0x3130, 0x318F], [0xA960, 0xA97F], [0xAC00, 0xD7AF], [0xD7B0, 0xD7FF]];

    /**
     * In stack order (script-specific Noto fonts before the generic Noto
     * Sans, which would otherwise take Devanagari). CJK only in 400 (each
     * weight is several MB); bold CJK is synthesised. `exclude`: ranges
     * dropped from a family's subsets, so Hangul always uses Noto Sans KR
     * (Noto Sans JP / SC also carry some Hangul).
     */
    public const FAMILIES = [
        ['name' => 'Instrument Sans', 'package' => 'instrument-sans', 'weights' => [400, 600]],
        ['name' => 'Hind Siliguri', 'package' => 'hind-siliguri', 'weights' => [400, 600]],
        ['name' => 'Noto Sans Arabic', 'package' => 'noto-sans-arabic', 'weights' => [400, 600]],
        ['name' => 'Noto Sans Hebrew', 'package' => 'noto-sans-hebrew', 'weights' => [400, 600]],
        ['name' => 'Noto Sans Devanagari', 'package' => 'noto-sans-devanagari', 'weights' => [400, 600]],
        ['name' => 'Noto Sans Thai', 'package' => 'noto-sans-thai', 'weights' => [400, 600]],
        ['name' => 'Noto Sans', 'package' => 'noto-sans', 'weights' => [400, 600]],
        ['name' => 'Noto Sans JP', 'package' => 'noto-sans-jp', 'weights' => [400], 'exclude' => self::HANGUL],
        ['name' => 'Noto Sans SC', 'package' => 'noto-sans-sc', 'weights' => [400], 'exclude' => self::HANGUL],
        ['name' => 'Noto Sans KR', 'package' => 'noto-sans-kr', 'weights' => [400]],
    ];

    /** @var array<int, array{family: string, weight: int, file: string, ranges: array<int, array{0: int, 1: int}>}>|null */
    protected ?array $manifest = null;

    /** @var array<int, array<int, array<string, mixed>>>|null */
    protected ?array $index = null;

    public static function directory(): string
    {
        return resource_path('fonts/report');
    }

    public static function stack(): string
    {
        return implode(', ', array_map(fn (array $f) => "'{$f['name']}'", self::FAMILIES)).', sans-serif';
    }

    /**
     * @return array<int, array{family: string, weight: int, file: string, ranges: array<int, array{0: int, 1: int}>}>
     */
    public function manifest(): array
    {
        if ($this->manifest === null) {
            $path = self::directory().'/manifest.json';

            if (! is_file($path)) {
                throw new RuntimeException('Report fonts are missing: run `php artisan reports:fonts`.');
            }

            $this->manifest = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        }

        return $this->manifest;
    }

    /**
     * The manifest entries (every weight) needed to draw `$text`.
     *
     * @return array<int, array{family: string, weight: int, file: string, ranges: array<int, array{0: int, 1: int}>}>
     */
    public function facesFor(string $text): array
    {
        $codepoints = array_unique(array_map('mb_ord', mb_str_split(preg_replace('/\s+/u', '', $text) ?? '')));
        $index = $this->blockIndex();
        $chosen = [];

        foreach ($codepoints as $cp) {
            $family = null;

            // Candidates of this 256-code-point block, in stack order.
            foreach ($index[$cp >> 8] ?? [] as $face) {
                if ($family !== null && $face['family'] !== $family) {
                    break;
                }

                if ($this->covers($face['ranges'], $cp)) {
                    // Every weight of the family's subset that covers it.
                    $family = $face['family'];
                    $chosen[$face['file']] = $face;
                }
            }
        }

        return array_values($chosen);
    }

    /**
     * Faces grouped by the 256-code-point blocks their ranges touch, each
     * group in stack order, so a lookup checks a handful of faces.
     *
     * @return array<int, array<int, array{family: string, weight: int, file: string, ranges: array<int, array{0: int, 1: int}>}>>
     */
    protected function blockIndex(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $order = array_flip(array_column(self::FAMILIES, 'name'));
        $faces = array_values(array_filter($this->manifest(), fn (array $f) => isset($order[$f['family']])));
        usort($faces, fn (array $a, array $b) => $order[$a['family']] <=> $order[$b['family']]);

        $index = [];

        foreach ($faces as $face) {
            $blocks = [];

            foreach ($face['ranges'] as [$lo, $hi]) {
                for ($block = $lo >> 8; $block <= $hi >> 8; $block++) {
                    $blocks[$block] = true;
                }
            }

            foreach (array_keys($blocks) as $block) {
                $index[$block][] = $face;
            }
        }

        return $this->index = $index;
    }

    public function cssFor(string $text): string
    {
        $css = '';

        foreach ($this->facesFor($text) as $face) {
            $data = base64_encode((string) file_get_contents(self::directory().'/'.$face['file']));
            $ranges = implode(',', array_map(
                fn (array $r) => $r[0] === $r[1] ? sprintf('U+%X', $r[0]) : sprintf('U+%X-%X', $r[0], $r[1]),
                $face['ranges'],
            ));

            $css .= "@font-face{font-family:'{$face['family']}';font-style:normal;font-weight:{$face['weight']};"
                ."src:url(data:font/woff2;base64,{$data}) format('woff2');"
                .($ranges === '' ? '' : "unicode-range:{$ranges};")
                ."}\n";
        }

        return $css;
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $ranges
     */
    protected function covers(array $ranges, int $cp): bool
    {
        foreach ($ranges as [$lo, $hi]) {
            if ($cp >= $lo && $cp <= $hi) {
                return true;
            }
        }

        return false;
    }
}
