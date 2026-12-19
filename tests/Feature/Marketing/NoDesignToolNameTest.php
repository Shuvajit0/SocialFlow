<?php

use Illuminate\Support\Facades\File;
use Tests\Support\ForbiddenCopy;

/**
 * The design mockup's product name stays out of the code: no token, class,
 * file name or comment carries it. Only the word list itself
 * (tests/Support/ForbiddenCopy.php) and this test are skipped.
 */
function codeFilesToScan(): array
{
    $skip = [
        realpath(base_path('tests/Support/ForbiddenCopy.php')),
        realpath(__FILE__),
    ];
    $text = ['php', 'ts', 'tsx', 'js', 'cjs', 'mjs', 'css', 'json', 'html', 'svg', 'md', 'txt', 'xml', 'yml', 'yaml', 'neon'];
    $files = [base_path('package.json')];

    foreach (['resources', 'app', 'config', 'scripts', 'tests', 'public'] as $dir) {
        foreach (File::allFiles(base_path($dir)) as $file) {
            if (in_array(strtolower($file->getExtension()), $text, true)) {
                $files[] = $file->getPathname();
            }
        }
    }

    return array_values(array_filter($files, fn (string $path) => ! in_array(realpath($path), $skip, true)));
}

it('keeps the design mockup name out of file contents and file names', function () {
    $files = codeFilesToScan();
    expect(count($files))->toBeGreaterThan(100);

    $hits = [];

    foreach ($files as $path) {
        $relative = str_replace(base_path().'/', '', $path);

        if (ForbiddenCopy::inCode($relative) !== [] || ForbiddenCopy::inCode((string) file_get_contents($path)) !== []) {
            $hits[] = $relative;
        }
    }

    expect($hits)->toBe([]);
});

it('finds the word in any case', function () {
    foreach (ForbiddenCopy::CODE_WORDS as $word) {
        expect(ForbiddenCopy::inCode('--color-'.strtoupper($word)))->toBe([$word])
            ->and(ForbiddenCopy::inCode('/* '.ucfirst($word).' palette */'))->toBe([$word]);
    }

    expect(ForbiddenCopy::inCode('--color-navy --color-sky'))->toBe([]);
});
