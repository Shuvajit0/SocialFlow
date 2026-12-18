import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

/**
 * Every visible SF mark must be readable in light and dark mode. Checked on
 * pixels, not styles: a white-on-white tile in the dark sidebar once looked
 * fine to every CSS check and rendered blank.
 *
 * Returns, per mark, the spread between its dark and light pixels (5th and
 * 95th luma percentile, 0–1). Letters on a tile give ~0.9; a blank tile ~0.
 */
async function markSpreads(page: Page): Promise<number[]> {
    const marks = page.locator('[data-testid="app-logo"]:visible');
    await expect(marks.first()).toBeVisible();
    const spreads: number[] = [];

    for (const mark of await marks.all()) {
        // The footer mark sits below the fold; the clip below is in
        // viewport coordinates.
        await mark.scrollIntoViewIfNeeded();
        // The centre only, where the letters are: a tile's rounded corners
        // let the page behind show through and fake a spread.
        const box = (await mark.boundingBox())!;
        const png = (
            await page.screenshot({
                clip: {
                    x: box.x + box.width * 0.2,
                    y: box.y + box.height * 0.25,
                    width: box.width * 0.6,
                    height: box.height * 0.5,
                },
            })
        ).toString('base64');
        spreads.push(
            await page.evaluate(async (data) => {
                const img = new Image();
                img.src = `data:image/png;base64,${data}`;
                await img.decode();
                const canvas = document.createElement('canvas');
                canvas.width = img.width;
                canvas.height = img.height;
                const ctx = canvas.getContext('2d')!;
                ctx.drawImage(img, 0, 0);
                const px = ctx.getImageData(0, 0, img.width, img.height).data;
                const luma: number[] = [];

                for (let i = 0; i < px.length; i += 4) {
                    luma.push(
                        (0.2126 * px[i] +
                            0.7152 * px[i + 1] +
                            0.0722 * px[i + 2]) /
                            255,
                    );
                }

                luma.sort((a, b) => a - b);

                return (
                    luma[Math.floor(luma.length * 0.95)] -
                    luma[Math.floor(luma.length * 0.05)]
                );
            }, png),
        );
    }

    return spreads;
}

for (const mode of ['light', 'dark'] as const) {
    test.describe(`${mode} mode`, () => {
        test.beforeEach(async ({ page }) => {
            await page.addInitScript(
                (m) => localStorage.setItem('appearance', m),
                mode,
            );
        });

        test('the SF mark is readable in the app shell', async ({ page }) => {
            await page.goto('/dashboard');

            for (const spread of await markSpreads(page)) {
                expect(spread).toBeGreaterThan(0.6);
            }
        });

        test.describe('signed out', () => {
            test.use({ storageState: { cookies: [], origins: [] } });

            for (const path of ['/', '/login', '/register', '/terms']) {
                test(`the SF mark is readable on ${path}`, async ({ page }) => {
                    await page.goto(path);

                    for (const spread of await markSpreads(page)) {
                        expect(spread).toBeGreaterThan(0.6);
                    }
                });
            }
        });
    });
}
