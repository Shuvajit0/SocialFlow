<?php

use Illuminate\Support\Facades\File;

/**
 * Every font file committed to the repository ships with its licence next
 * to it (SIL Open Font License): OFL.txt or LICENSE.txt in the folder, or
 * LICENSE-<family>.txt for files named <family>-….
 */
it('keeps a licence next to every committed font file', function () {
    $fonts = array_filter(
        File::allFiles(resource_path('fonts')),
        fn (SplFileInfo $file) => in_array(strtolower($file->getExtension()), ['woff2', 'woff', 'ttf', 'otf'], true),
    );

    expect($fonts)->not->toBeEmpty();

    $missing = [];

    foreach ($fonts as $font) {
        $dir = $font->getPath();

        if (is_file("{$dir}/OFL.txt") || is_file("{$dir}/LICENSE.txt")) {
            continue;
        }

        $covered = false;

        foreach (glob("{$dir}/LICENSE-*.txt") as $license) {
            $family = substr(basename($license, '.txt'), strlen('LICENSE-'));

            if (str_starts_with($font->getFilename(), $family.'-')) {
                $covered = true;
                break;
            }
        }

        if (! $covered) {
            $missing[] = str_replace(base_path().'/', '', $font->getPathname());
        }
    }

    expect($missing)->toBe([]);
});

it('ships only open-licence texts', function () {
    foreach (glob(resource_path('fonts/*/{OFL,LICENSE}*.txt'), GLOB_BRACE) as $license) {
        expect((string) file_get_contents($license))->toContain('SIL Open Font License');
    }
});
