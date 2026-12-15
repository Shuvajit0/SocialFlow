import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { ANALYST, ANALYTICS_CLIENT, SCREENSHOTS, login } from './helpers';

/**
 * The analytics dashboard on 180 days of `metrics:backfill-fake` data, in a
 * workspace of its own (E2eSeeder::seedAnalytics). Fresh contexts: the saved
 * session belongs to the main e2e owner.
 */
test.use({ storageState: { cookies: [], origins: [] } });

const reach = (page: Page) => page.getByTestId('kpi-reach-value');

/**
 * Both trend charts end with a tick for the last day of the range, fully
 * inside the chart (not clipped at the right edge).
 */
async function lastDayLabelled(page: Page): Promise<void> {
    const label = (await page.getByTestId('range-label').textContent()) ?? '';
    const lastDay = label.split('–')[1].trim().split(' (')[0]; // "Dec 15"

    for (const id of ['chart-reach', 'chart-engagement']) {
        const chart = page.getByTestId(id);
        const ticks = chart.locator('.recharts-xAxis-tick-labels text');
        await expect(ticks.last()).toHaveText(lastDay);

        const tick = await ticks.last().boundingBox();
        const svg = await chart
            .locator('svg.recharts-surface')
            .first()
            .boundingBox();
        expect(tick && svg).toBeTruthy();
        expect(tick!.x + tick!.width).toBeLessThanOrEqual(svg!.x + svg!.width);
    }
}

async function chartsRendered(page: Page): Promise<void> {
    // Lazy chunk loaded and drawn.
    for (const id of ['chart-reach', 'chart-engagement', 'chart-platforms']) {
        await expect(
            page.getByTestId(id).locator('svg.recharts-surface').first(),
        ).toBeVisible();
    }
}

test('dashboard shows backfilled analytics and the numbers follow the range and channel', async ({
    page,
}) => {
    await login(page, ANALYST);
    await expect(page).toHaveURL(/\/dashboard$/);

    // Default: 30 days.
    await expect(page.getByRole('radio', { name: '30 days' })).toHaveAttribute(
        'data-state',
        'on',
    );
    await expect(reach(page)).not.toHaveText('—');
    for (const id of [
        'kpi-impressions-value',
        'kpi-engagement-value',
        'kpi-followers-value',
    ]) {
        await expect(page.getByTestId(id)).not.toHaveText('—');
    }
    await expect(page.getByTestId('kpi-engagement-value')).toHaveText(
        /^\d+\.\d{2}%$/,
    );
    // The rate's change is in percentage points; the others are relative %.
    await expect(page.getByTestId('kpi-engagement-change')).toHaveText(
        /^[+−]?\d+\.\d{2} pp/,
    );
    await expect(page.getByTestId('kpi-reach-change')).toHaveText(
        /^[+−]?\d+\.\d%/,
    );
    await expect(page.getByTestId('kpi-followers-change')).not.toHaveText(
        /^0\.0%/,
    );
    await expect(page.getByTestId('comparison-note')).toContainText(
        'as it looked 30 days ago',
    );
    await expect(page.getByTestId('top-posts').locator('li')).toHaveCount(5);
    await expect(
        page.getByTestId('platform-table').locator('tbody tr'),
    ).toHaveCount(3);
    await chartsRendered(page);
    await lastDayLabelled(page);

    await page.screenshot({
        path: `${SCREENSHOTS}/analytics-dashboard-30d.png`,
        fullPage: true,
    });

    const reach30 = await reach(page).textContent();

    // 7 days: URL, toggle and numbers change.
    await page.getByRole('radio', { name: '7 days' }).click();
    await expect(page).toHaveURL(/[?&]range=7(&|$)/);
    await expect(page.getByTestId('comparison-note')).toContainText(
        'as it looked 7 days ago',
    );
    await expect(reach(page)).not.toHaveText(reach30 ?? '');
    await chartsRendered(page);
    await lastDayLabelled(page);
    await expect(page.getByTestId('kpi-followers-change')).not.toHaveText(
        /^0\.0%/,
    );
    const reach7 = await reach(page).textContent();

    await page.screenshot({
        path: `${SCREENSHOTS}/analytics-dashboard-7d.png`,
        fullPage: true,
    });

    // 90 days: more reach than 7 days.
    await page.getByRole('radio', { name: '90 days' }).click();
    await expect(page).toHaveURL(/[?&]range=90(&|$)/);
    await expect(reach(page)).not.toHaveText(reach7 ?? '');
    await lastDayLabelled(page);
    await page.screenshot({
        path: `${SCREENSHOTS}/analytics-dashboard-90d.png`,
        fullPage: true,
    });
    const toNumber = (s: string | null) => Number((s ?? '').replace(/,/g, ''));
    expect(toNumber(await reach(page).textContent())).toBeGreaterThan(
        toNumber(reach7),
    );

    // One channel: fewer platforms, smaller reach, range kept.
    const reachAll = await reach(page).textContent();
    await page.getByRole('combobox', { name: 'Channel' }).click();
    await page.getByRole('option', { name: 'Dhaka Analytics (X) · X' }).click();
    await expect(page).toHaveURL(/[?&]channel=\d+/);
    await expect(page).toHaveURL(/[?&]range=90(&|$)/);
    await expect(reach(page)).not.toHaveText(reachAll ?? '');
    await expect(
        page.getByTestId('platform-table').locator('tbody tr'),
    ).toHaveCount(1);
    await expect(page.getByTestId('platform-table')).toContainText('X');
});

test('a client sees the same analytics', async ({ page }) => {
    await login(page, ANALYTICS_CLIENT);
    await expect(page).toHaveURL(/\/dashboard$/);

    await expect(reach(page)).not.toHaveText('—');
    await expect(page.getByTestId('top-posts').locator('li')).toHaveCount(5);
    await chartsRendered(page);

    await page.screenshot({
        path: `${SCREENSHOTS}/analytics-dashboard-client.png`,
        fullPage: true,
    });
});
