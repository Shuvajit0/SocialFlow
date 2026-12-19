<?php

/**
 * The theme's text and control colours (resources/css/app.css) meet WCAG AA
 * in light and dark mode: 4.5:1 for text, 3:1 for focus rings and input
 * borders. Read from the stylesheet, so a token change is checked here.
 *
 * @return array<string, string> token name (without --) => #rrggbb
 */
function themeTokens(string $selector): array
{
    $css = (string) file_get_contents(resource_path('css/app.css'));
    preg_match('/^'.preg_quote($selector, '/').'\s*\{(.*?)^\}/ms', $css, $block);
    preg_match_all('/--([a-z0-9-]+):\s*(#[0-9a-f]{6})\s*;/i', $block[1] ?? '', $pairs, PREG_SET_ORDER);

    $tokens = [];

    foreach ($pairs as [, $name, $hex]) {
        $tokens[$name] = strtolower($hex);
    }

    return $tokens;
}

function luminance(string $hex): float
{
    $channel = function (int $value): float {
        $c = $value / 255;

        return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    };

    [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

    return 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);
}

function contrast(string $a, string $b): float
{
    [$hi, $lo] = [max(luminance($a), luminance($b)), min(luminance($a), luminance($b))];

    return ($hi + 0.05) / ($lo + 0.05);
}

const TEXT_PAIRS = [
    ['foreground', 'background'],
    ['foreground', 'card'],
    ['card-foreground', 'card'],
    ['popover-foreground', 'popover'],
    ['muted-foreground', 'background'],
    ['muted-foreground', 'card'],
    ['muted-foreground', 'muted'],
    ['primary-foreground', 'primary'],
    ['secondary-foreground', 'secondary'],
    ['accent-foreground', 'accent'],
    ['destructive-foreground', 'card'],
    ['destructive-foreground', 'background'],
    ['on-destructive', 'destructive'],
    ['ink-soft', 'card'],
    ['ink-faint', 'card'],
    ['link-hover', 'background'],
    ['sidebar-foreground', 'sidebar'],
    ['sidebar-primary-foreground', 'sidebar-primary'],
    ['sidebar-accent-foreground', 'sidebar-accent'],
];

const UI_PAIRS = [
    ['ring', 'background'],
    ['ring', 'card'],
    ['input', 'card'],
    ['sidebar-ring', 'sidebar'],
];

it('reads every token from the stylesheet', function (string $selector) {
    $tokens = themeTokens($selector);

    foreach ([...TEXT_PAIRS, ...UI_PAIRS] as [$fg, $bg]) {
        expect($tokens)->toHaveKey($fg)->toHaveKey($bg);
    }
})->with([':root', '.dark']);

it('meets AA for text', function (string $selector) {
    $tokens = themeTokens($selector);

    foreach (TEXT_PAIRS as [$fg, $bg]) {
        expect(contrast($tokens[$fg], $tokens[$bg]))
            ->toBeGreaterThanOrEqual(4.5, "{$selector} --{$fg} on --{$bg}");
    }
})->with([':root', '.dark']);

it('meets 3:1 for focus rings and input borders', function (string $selector) {
    $tokens = themeTokens($selector);

    foreach (UI_PAIRS as [$fg, $bg]) {
        expect(contrast($tokens[$fg], $tokens[$bg]))
            ->toBeGreaterThanOrEqual(3.0, "{$selector} --{$fg} on --{$bg}");
    }
})->with([':root', '.dark']);

it('meets AA for the fixed brand pairs the public pages use', function (string $fg, string $bg) {
    expect(contrast($fg, $bg))->toBeGreaterThanOrEqual(4.5, "{$fg} on {$bg}");
})->with([
    'white on blue (band, buttons)' => ['#ffffff', '#2348d6'],
    'navy on coral (closing band)' => ['#0e1b3d', '#ff7f61'],
    'navy on yellow (highlight, plan column)' => ['#0e1b3d', '#ffd64a'],
    '"Not included" on the yellow column' => ['#4a5b7c', '#ffd64a'],
    'white on navy (status bar, footer)' => ['#ffffff', '#0e1b3d'],
    'footer headings' => ['#a9bedd', '#0e1b3d'],
    'footer text' => ['#ddeaf6', '#0e1b3d'],
    'footer text, dark mode' => ['#ddeaf6', '#060d22'],
    'navy on coral-soft (highlight)' => ['#0e1b3d', '#ff9a81'],
    'navy on sky (highlight)' => ['#0e1b3d', '#ddeaf6'],
]);

it('keeps the design grey off the yellow column, where it fails AA', function () {
    expect(contrast('#5a6a86', '#ffd64a'))->toBeLessThan(4.5);

    $table = (string) file_get_contents(resource_path('js/components/marketing/plan-table.tsx'));
    expect($table)->toContain("highlight ? 'text-slate-soft' : 'text-ink-faint'");
});
