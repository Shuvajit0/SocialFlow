/**
 * Renders every brand image from the "SF" lettermark in
 * resources/js/lib/brand.ts (the single source of its path data):
 *
 *   public/favicon.svg         navy tile, white S, coral F; sky tile, navy S,
 *                              blue F in dark mode
 *   public/favicon.ico         16 and 32 px (ImageMagick `convert`)
 *   public/apple-touch-icon.png 180 px
 *   public/og-image.png        1200x630 card, from scripts/og-image.html
 *
 *   node scripts/render-brand-assets.cjs
 */
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { chromium } = require('@playwright/test');

const root = path.join(__dirname, '..');
const pub = (file) => path.join(root, 'public', file);

const brand = fs.readFileSync(
    path.join(root, 'resources/js/lib/brand.ts'),
    'utf8',
);
const constant = (name) => {
    const match =
        brand.match(new RegExp(`${name}\\s*=\\s*'([^']+)'`)) ??
        brand.match(new RegExp(`${name}\\s*=\\s*([0-9.]+)`));

    if (!match) {
        throw new Error(`${name} not found in brand.ts`);
    }

    return match[1];
};
const S = constant('MARK_S');
const F = constant('MARK_F');
const STROKE = constant('MARK_STROKE');

// Brand colours (resources/css/app.css).
const NAVY = '#0e1b3d';
const SKY = '#ddeaf6';
const BLUE = '#2348d6';
const CORAL = '#ff7f61';
const WHITE = '#ffffff';

const letters = (s, f) =>
    `<g fill="none" stroke-width="${STROKE}" stroke-linecap="round" stroke-linejoin="round"><path stroke="${s}" d="${S}"/><path stroke="${f}" d="${F}"/></g>`;

/** Tile + letters; all three are colours. */
const mark = (tile, s, f) =>
    `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" rx="7" fill="${tile}"/>${letters(s, f)}</svg>`;

const faviconSvg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">
<style>
.tile { fill: ${NAVY}; } .s { stroke: ${WHITE}; } .f { stroke: ${CORAL}; }
@media (prefers-color-scheme: dark) { .tile { fill: ${SKY}; } .s { stroke: ${NAVY}; } .f { stroke: ${BLUE}; } }
</style>
<rect class="tile" width="32" height="32" rx="7"/>
<g fill="none" stroke-width="${STROKE}" stroke-linecap="round" stroke-linejoin="round"><path class="s" d="${S}"/><path class="f" d="${F}"/></g>
</svg>
`;

void (async () => {
    fs.writeFileSync(pub('favicon.svg'), faviconSvg);

    const browser = await chromium.launch(
        process.env.PW_CHROMIUM_PATH
            ? { executablePath: process.env.PW_CHROMIUM_PATH }
            : {},
    );

    // Square PNGs of the mark (transparent outside the rounded tile).
    const png = async (size, file) => {
        const page = await browser.newPage({
            viewport: { width: size, height: size },
            deviceScaleFactor: 1,
        });
        await page.setContent(
            `<html><body style="margin:0;background:transparent">${mark(NAVY, WHITE, CORAL).replace('<svg ', `<svg width="${size}" height="${size}" `)}</body></html>`,
        );
        await page.screenshot({ path: file, omitBackground: true });
        await page.close();
    };

    // apple-touch-icon: iOS adds its own rounded corners; a full square avoids
    // a transparent edge showing as black.
    const apple = await browser.newPage({
        viewport: { width: 180, height: 180 },
        deviceScaleFactor: 1,
    });
    await apple.setContent(
        `<html><body style="margin:0;background:${NAVY}"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" width="180" height="180">${letters(WHITE, CORAL)}</svg></body></html>`,
    );
    await apple.screenshot({ path: pub('apple-touch-icon.png') });
    await apple.close();

    const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'brand-'));
    await png(16, path.join(tmp, '16.png'));
    await png(32, path.join(tmp, '32.png'));
    await png(48, path.join(tmp, '48.png'));
    execFileSync('convert', [
        path.join(tmp, '16.png'),
        path.join(tmp, '32.png'),
        path.join(tmp, '48.png'),
        pub('favicon.ico'),
    ]);
    fs.rmSync(tmp, { recursive: true, force: true });

    // Open Graph card (navy): the template's [data-mark] gets the sky tile.
    const og = await browser.newPage({
        viewport: { width: 1200, height: 630 },
        deviceScaleFactor: 1,
    });
    await og.goto(`file://${path.join(__dirname, 'og-image.html')}`);
    await og.evaluate(
        (svg) => {
            document.querySelector('[data-mark]').innerHTML = svg;
        },
        mark(SKY, NAVY, BLUE),
    );
    await og.screenshot({ path: pub('og-image.png') });
    await og.close();

    await browser.close();
})();
