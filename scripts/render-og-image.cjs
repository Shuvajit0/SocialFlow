/**
 * Renders public/og-image.png (1200x630, the Open Graph / Twitter card
 * image) from scripts/og-image.html. Run after changing the template:
 *
 *   node scripts/render-og-image.cjs
 */
const path = require('node:path');
const { chromium } = require('@playwright/test');

void (async () => {
    const browser = await chromium.launch(
        process.env.PW_CHROMIUM_PATH
            ? { executablePath: process.env.PW_CHROMIUM_PATH }
            : {},
    );
    const page = await browser.newPage({
        viewport: { width: 1200, height: 630 },
        deviceScaleFactor: 1,
    });
    await page.goto(`file://${path.join(__dirname, 'og-image.html')}`);
    await page.screenshot({
        path: path.join(__dirname, '..', 'public', 'og-image.png'),
    });
    await browser.close();
})();
