import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';
import { ANALYST, ANALYTICS_CLIENT, SCREENSHOTS, login } from './helpers';

/**
 * Insights (best time to post, content types) and "Suggest slots from best
 * times", on the backfilled analytics workspace (E2eSeeder::seedAnalytics).
 * Asserts structure and behaviour, never specific numbers.
 */
test.use({ storageState: { cookies: [], origins: [] } });

const DAYS = [
    'Sunday',
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
];

const coloured = (page: Page): Locator =>
    page.locator('[data-testid^="heatmap-cell-"][data-enough="true"]');

/** Cells with a post or two: hatched "not enough data", no colour. */
const hatched = (page: Page): Locator =>
    page.locator(
        '[data-testid^="heatmap-cell-"][data-enough="false"]:not([data-posts="0"])',
    );

function formatTime(hhmm: string): string {
    const [h, m] = hhmm.split(':').map(Number);

    return `${h % 12 === 0 ? 12 : h % 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
}

test('insights show the best-time heatmap, best times and content types', async ({
    page,
}) => {
    await login(page, ANALYST);

    const insights = page.getByTestId('insights');
    await expect(
        insights.getByRole('heading', { name: 'Insights (last 90 days)' }),
    ).toBeVisible();
    await expect(page.getByTestId('insights-note')).toContainText(
        '7-day snapshot',
    );

    await expect(page.getByTestId('heatmap')).toBeVisible();
    await expect(page.locator('[data-testid^="heatmap-cell-"]')).toHaveCount(
        7 * 24,
    );
    expect(await coloured(page).count()).toBeGreaterThan(10);
    expect(await hatched(page).count()).toBeGreaterThan(0);

    // A coloured cell has a fill; a hatched one has no fill colour of the ramp.
    const fill = await coloured(page)
        .first()
        .evaluate((el) => (el as HTMLElement).style.backgroundColor);
    expect(fill).toMatch(/var\(--viz-heat-[1-5]\)/);
    const hatch = await hatched(page)
        .first()
        .evaluate((el) => (el as HTMLElement).style.backgroundImage);
    expect(hatch).toContain('repeating-linear-gradient');

    // Hover: the detail line describes the cell.
    await coloured(page).first().hover();
    await expect(page.getByTestId('heatmap-detail')).toContainText(
        /engagement rate · \d+ posts/,
    );
    await hatched(page).first().hover();
    await expect(page.getByTestId('heatmap-detail')).toContainText(
        'not enough data',
    );

    const best = page.getByTestId('best-times').locator('li');
    await expect(best).toHaveCount(3);
    await expect(best.first()).toContainText(
        /(Sunday|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday) \d{1,2} (AM|PM)/,
    );

    await expect(
        page.getByTestId('content-types').locator('tbody tr'),
    ).toHaveCount(4);
    await expect(
        page
            .getByTestId('chart-content-types')
            .locator('svg.recharts-surface')
            .first(),
    ).toBeVisible();

    await page.mouse.move(0, 0);
    await insights.scrollIntoViewIfNeeded();
    await insights.screenshot({ path: `${SCREENSHOTS}/insights-heatmap.png` });

    // Platform filter: reloads with the param, and covers fewer posts.
    const allPosts = Number(
        (
            (await page.getByTestId('insights-posts').textContent()) ?? ''
        ).replace(/,/g, ''),
    );
    await page.getByRole('combobox', { name: 'Insights platform' }).click();
    await page.getByRole('option', { name: 'X', exact: true }).click();
    await expect(page).toHaveURL(/[?&]platform=x(&|$)/);
    await expect
        .poll(async () =>
            Number(
                (
                    (await page.getByTestId('insights-posts').textContent()) ??
                    ''
                ).replace(/,/g, ''),
            ),
        )
        .toBeLessThan(allPosts);
    await expect(page.getByTestId('heatmap')).toBeVisible();
});

test('a client sees the insights too', async ({ page }) => {
    await login(page, ANALYTICS_CLIENT);

    await expect(page.getByTestId('heatmap')).toBeVisible();
    await expect(page.getByTestId('best-times').locator('li')).toHaveCount(3);
    await expect(
        page.getByTestId('content-types').locator('tbody tr'),
    ).toHaveCount(4);
});

test('suggest slots from best times adds the confirmed slots once', async ({
    page,
}) => {
    await login(page, ANALYST);
    await page.goto('/channels');
    await page
        .getByRole('listitem')
        .filter({ hasText: 'Dhaka Analytics Ltd' })
        .getByRole('link')
        .first()
        .click();
    await expect(page).toHaveURL(/\/channels\/\d+\/settings$/);

    await page.getByTestId('suggest-slots').click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();

    // Which level the suggestions come from depends on the data; the label
    // must match it.
    const source = page.getByTestId('suggest-source');
    const level = await source.getAttribute('data-source');
    expect(['channel', 'platform', 'workspace']).toContain(level);
    await expect(source).toContainText(
        level === 'channel'
            ? 'Based on this channel'
            : level === 'platform'
              ? /Based on all \w+ channels/
              : 'Based on all your channels',
    );

    const items = dialog.getByTestId('suggested-slot');
    const count = await items.count();
    expect(count).toBeGreaterThan(0);
    expect(count).toBeLessThanOrEqual(3);

    const shown: { day: number; time: string }[] = [];
    for (let i = 0; i < count; i++) {
        shown.push({
            day: Number(await items.nth(i).getAttribute('data-day')),
            time: (await items.nth(i).getAttribute('data-time')) ?? '',
        });
    }

    await page.getByTestId('confirm-suggested-slots').click();
    await expect(dialog).toBeHidden();
    await expect(page.getByRole('status')).toContainText(
        `Added ${count} suggested`,
    );

    const list = page.getByTestId('slot-list');
    for (const slot of shown) {
        await expect(
            list.locator('li').filter({ hasText: DAYS[slot.day] }),
        ).toContainText(formatTime(slot.time));
    }

    await page.screenshot({
        path: `${SCREENSHOTS}/suggested-slots-added.png`,
        fullPage: true,
    });

    // Again: every suggestion is already a slot, nothing more to add.
    const slotCount = await list.locator('li span.rounded-full').count();
    await page.getByTestId('suggest-slots').click();
    await expect(dialog.getByTestId('suggested-slot')).toHaveCount(count);
    await expect(
        dialog.locator('[data-testid="suggested-slot"][data-exists="false"]'),
    ).toHaveCount(0);
    await expect(page.getByTestId('confirm-suggested-slots')).toBeDisabled();
    await page.keyboard.press('Escape');
    await expect(list.locator('li span.rounded-full')).toHaveCount(slotCount);
});
