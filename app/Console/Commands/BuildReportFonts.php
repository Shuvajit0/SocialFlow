<?php

namespace App\Console\Commands;

use App\Services\Reports\ReportFonts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Copies the PDF report's fonts from the @fontsource npm packages into
 * resources/fonts/report/ (committed, so production needs no node_modules)
 * with a manifest.json of each file's family, weight and unicode-range.
 * Run after changing ReportFonts::FAMILIES or upgrading the packages.
 */
#[Signature('reports:fonts {--source= : node_modules/@fontsource directory}')]
#[Description('Copy the PDF report fonts from @fontsource into resources/fonts/report')]
class BuildReportFonts extends Command
{
    public function handle(): int
    {
        $source = rtrim((string) ($this->option('source') ?: base_path('node_modules/@fontsource')), '/');
        $target = ReportFonts::directory();

        File::ensureDirectoryExists($target);
        File::delete(File::glob($target.'/*.woff2'));

        $manifest = [];

        foreach (ReportFonts::FAMILIES as $family) {
            foreach ($family['weights'] as $weight) {
                $css = "{$source}/{$family['package']}/{$weight}.css";

                if (! is_file($css)) {
                    $this->error("Missing {$css}: run npm install first.");

                    return self::FAILURE;
                }

                foreach ($this->faces((string) file_get_contents($css)) as $face) {
                    $face['ranges'] = $this->without($face['ranges'], $family['exclude'] ?? []);

                    if ($face['ranges'] === []) {
                        continue;
                    }

                    File::copy(dirname($css).'/'.$face['src'], $target.'/'.basename($face['src']));

                    $manifest[] = [
                        'family' => $family['name'],
                        'weight' => $weight,
                        'file' => basename($face['src']),
                        'ranges' => $face['ranges'],
                    ];
                }
            }
        }

        File::put($target.'/manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES));

        foreach (File::glob($source.'/*/LICENSE') as $licence) {
            File::copy($licence, $target.'/LICENSE-'.basename(dirname($licence)).'.txt');
        }

        $bytes = array_sum(array_map('filesize', File::glob($target.'/*.woff2')));
        $this->components->info(sprintf('Wrote %d font files (%.1f MB) and manifest.json to %s.', count($manifest), $bytes / 1048576, $target));

        return self::SUCCESS;
    }

    /**
     * `$ranges` minus every range in `$exclude`.
     *
     * @param  array<int, array{0: int, 1: int}>  $ranges
     * @param  array<int, array{0: int, 1: int}>  $exclude
     * @return array<int, array{0: int, 1: int}>
     */
    protected function without(array $ranges, array $exclude): array
    {
        foreach ($exclude as [$xLo, $xHi]) {
            $kept = [];

            foreach ($ranges as [$lo, $hi]) {
                if ($hi < $xLo || $lo > $xHi) {
                    $kept[] = [$lo, $hi];

                    continue;
                }

                if ($lo < $xLo) {
                    $kept[] = [$lo, $xLo - 1];
                }

                if ($hi > $xHi) {
                    $kept[] = [$xHi + 1, $hi];
                }
            }

            $ranges = $kept;
        }

        return $ranges;
    }

    /**
     * @return array<int, array{src: string, ranges: array<int, array{0: int, 1: int}>}>
     */
    protected function faces(string $css): array
    {
        preg_match_all('/@font-face\s*\{(.*?)\}/s', $css, $blocks);
        $faces = [];

        foreach ($blocks[1] as $block) {
            if (! preg_match('/url\(\.?\/?([^)]+?\.woff2)\)/', $block, $src)) {
                continue;
            }

            $ranges = [];

            if (preg_match('/unicode-range:\s*([^;]+);/', $block, $range)) {
                foreach (explode(',', $range[1]) as $part) {
                    $part = strtoupper(trim(str_replace('U+', '', strtoupper(trim($part)))));

                    if (str_contains($part, '?')) {
                        $ranges[] = [hexdec(str_replace('?', '0', $part)), hexdec(str_replace('?', 'F', $part))];
                    } elseif (str_contains($part, '-')) {
                        [$lo, $hi] = explode('-', $part, 2);
                        $ranges[] = [hexdec($lo), hexdec($hi)];
                    } elseif ($part !== '') {
                        $ranges[] = [hexdec($part), hexdec($part)];
                    }
                }
            }

            $faces[] = ['src' => ltrim($src[1], './'), 'ranges' => $ranges];
        }

        return $faces;
    }
}
