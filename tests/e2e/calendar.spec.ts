import { expect, test } from '@playwright/test';
import { SCREENSHOTS, addDays, dragTo, listFormat, todayInTz } from './helpers';

const DRAG_ME = 'E2E drag me';
const BANGLA = 'আজকের অফার';

test('month and week views show posts with avatars and status', async ({
    page,
}) => {
    const tomorrow = addDays(todayInTz(), 1);

    await page.goto(`/calendar?view=month&date=${tomorrow}`);
    const month = page.getByTestId('month-grid');
    await expect(month).toBeVisible();

    const chip = month.locator('[data-post-id]', { hasText: DRAG_ME });
    await expect(chip).toBeVisible();
    await expect(chip).toContainText('10:00 AM');
    await expect(
        month.locator(`[data-drop-id="day:${tomorrow}"]`),
    ).toContainText(DRAG_ME);
    await page.screenshot({
        path: `${SCREENSHOTS}/calendar-month.png`,
        fullPage: true,
    });

    await page.getByRole('radio', { name: 'Week' }).click();
    const week = page.getByTestId('week-grid');
    await expect(week).toBeVisible();
    await expect(
        week.locator(`[data-drop-id="slot:${tomorrow}T10:00"]`),
    ).toContainText('10:00 AM');
    await page.screenshot({
        path: `${SCREENSHOTS}/calendar-week.png`,
        fullPage: true,
    });
});

test('dragging a scheduled post moves it, and the list shows the new time', async ({
    page,
}) => {
    const tomorrow = addDays(todayInTz(), 1);

    await page.goto(`/calendar?view=week&date=${tomorrow}`);
    const week = page.getByTestId('week-grid');
    const days = await week
        .locator('[data-drop-id$="T12:00"]')
        .evaluateAll((cells) =>
            cells.map((c) => c.getAttribute('data-drop-id')!.slice(5, 15)),
        );
    // Another day of the same week, still in the future.
    const dropDay = days.includes(addDays(tomorrow, 2))
        ? addDays(tomorrow, 2)
        : tomorrow;

    const source = week
        .locator(
            `[data-drop-id="slot:${tomorrow}T10:00"] [data-draggable="true"]`,
        )
        .first();
    const cell = week.locator(`[data-drop-id="slot:${dropDay}T12:00"]`);
    await source.scrollIntoViewIfNeeded();
    await expect(source).toBeVisible();
    await expect(cell).toBeInViewport();

    const patched = page.waitForResponse(
        (r) =>
            r.url().includes('/schedule') && r.request().method() === 'PATCH',
    );
    // Hold the server's answer back, so the checks below prove the chip moves
    // optimistically (not because the page already reloaded).
    await page.route(/\/posts\/\d+\/schedule$/, async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 1500));
        await route.continue();
    });
    await dragTo(page, source, cell);

    // Optimistic: right after the drop the chip is in the new cell and gone
    // from the old one (no animation back to where it came from).
    await expect(
        week.locator(`[data-drop-id="slot:${tomorrow}T10:00"] [data-post-id]`),
    ).toHaveCount(0, { timeout: 300 });
    await expect(
        week.locator(`[data-drop-id="slot:${dropDay}T12:00"] [data-post-id]`, {
            hasText: DRAG_ME,
        }),
    ).toBeVisible({ timeout: 300 });

    await patched;

    await expect(
        page.getByRole('status').filter({ hasText: 'Moved to' }),
    ).toBeVisible();
    await expect(
        week.locator(`[data-drop-id="slot:${dropDay}T12:00"]`),
    ).toContainText('12:00 PM');
    await expect(
        week.locator(`[data-drop-id="slot:${tomorrow}T10:00"] [data-post-id]`),
    ).toHaveCount(0);
    await page.screenshot({
        path: `${SCREENSHOTS}/calendar-after-drag.png`,
        fullPage: true,
    });

    await page.goto('/posts?tab=scheduled');
    const row = page.locator('li', { hasText: DRAG_ME });
    await expect(row).toContainText(listFormat(dropDay, '12:00'));
    await expect(row).toContainText('Asia/Dhaka');
});

test('a publishing post is locked and cannot be dragged', async ({ page }) => {
    await page.goto('/calendar?view=week');
    const week = page.getByTestId('week-grid');
    const locked = week
        .locator('[data-post-id][data-draggable="false"]')
        .first();
    await locked.scrollIntoViewIfNeeded();
    await expect(locked).toBeVisible();
    await expect(locked.getByLabel('Cannot be moved')).toBeVisible();

    // Try anyway: no request may be sent.
    let patched = false;
    page.on('request', (r) => {
        if (r.method() === 'PATCH') {
            patched = true;
        }
    });

    const anyCell = week.locator('[data-drop-id^="slot:"]').nth(30);
    await dragTo(page, locked, anyCell);
    await page.waitForTimeout(500);
    expect(patched).toBe(false);
});

test('Bangla text renders with the Bangla font', async ({ page }) => {
    const inTwoDays = addDays(todayInTz(), 2);

    await page.goto(`/calendar?view=month&date=${inTwoDays}`);
    const chip = page.locator('[data-post-id]', { hasText: BANGLA });
    await expect(chip).toBeVisible();

    await page.goto('/posts?tab=scheduled');
    const row = page.locator('li', { hasText: BANGLA });
    await expect(row).toBeVisible();

    await page.evaluate(() => document.fonts.ready);
    const fontFamily = await row.evaluate(
        (el) => getComputedStyle(el).fontFamily,
    );
    expect(fontFamily).toContain('Hind Siliguri');
    expect(
        await page.evaluate(() =>
            document.fonts.check('16px "Hind Siliguri"', 'আ'),
        ),
    ).toBe(true);

    await row.scrollIntoViewIfNeeded();
    await page.screenshot({
        path: `${SCREENSHOTS}/posts-bangla.png`,
        fullPage: true,
    });
});

test('X preview shortens links like X', async ({ page }) => {
    await page.goto('/posts/create');
    await page.getByRole('button', { name: /Dhaka Bakes \(X\)/ }).click();
    await page
        .locator('textarea')
        .first()
        .fill(
            'নতুন মেনু দেখুন: https://www.example.com/menu/weekend-special-offers-2026 #DhakaBakes',
        );

    const link = page.locator('[data-x-url]');
    await expect(link).toHaveText('example.com/menu/weeken…');
    await expect(link).toHaveAttribute(
        'title',
        'https://www.example.com/menu/weekend-special-offers-2026',
    );

    await page
        .getByLabel('Previews')
        .screenshot({ path: `${SCREENSHOTS}/x-preview.png` });
});
