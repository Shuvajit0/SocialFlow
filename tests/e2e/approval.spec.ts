import { expect, test } from '@playwright/test';
import type { Browser } from '@playwright/test';
import {
    APPROVER,
    EDITOR,
    SCREENSHOTS,
    addDays,
    login,
    todayInTz,
} from './helpers';

const CONTENT = 'E2E needs approval: Eid special cakes, pre-order now!';

/**
 * Turn approval off again as the owner, in its own context, whatever happened
 * in the test: the specs after this one (calendar, team) expect it off.
 */
async function setApproval(
    browser: Browser,
    baseURL: string | undefined,
    storageState: string,
    on: boolean,
): Promise<void> {
    const context = await browser.newContext({ baseURL, storageState });
    const page = await context.newPage();

    try {
        await page.goto('/workspace/settings');
        await page.getByLabel('Require approval').setChecked(on);
        await page.getByRole('button', { name: 'Save settings' }).click();
        await expect(page.getByText('Workspace settings saved.')).toBeVisible();
    } finally {
        await context.close();
    }
}

test.afterAll(async ({ browser }, testInfo) => {
    await setApproval(
        browser,
        testInfo.project.use.baseURL,
        testInfo.project.use.storageState as string,
        false,
    );
});

test('editor submits a post, the approver approves it, the calendar shows it scheduled', async ({
    page,
    browser,
    baseURL,
}) => {
    const day = addDays(todayInTz(), 10);

    // 1. The owner turns on approval (owners/admins bypass stays on).
    await page.goto('/workspace/settings');
    await page.getByLabel('Require approval').check();
    await expect(
        page.getByLabel('Owners/admins bypass approval'),
    ).toBeChecked();
    await page.getByRole('button', { name: 'Save settings' }).click();
    await expect(page.getByText('Workspace settings saved.')).toBeVisible();
    await page.screenshot({
        path: `${SCREENSHOTS}/approval-settings.png`,
        fullPage: true,
    });

    // 2. The editor writes and schedules a post: it goes for approval.
    const editorContext = await browser.newContext({
        baseURL,
        storageState: { cookies: [], origins: [] },
    });
    const editor = await editorContext.newPage();
    await login(editor, EDITOR);
    await editor.goto('/posts/create');
    await editor.getByRole('button', { name: /Dhaka Bakes Ltd/ }).click();
    await editor.locator('textarea').first().fill(CONTENT);
    await editor.locator('#scheduled_at').fill(`${day}T15:00`);
    await expect(editor.getByTestId('approval-notice')).toBeVisible();
    await editor.getByRole('button', { name: 'Schedule', exact: true }).click();

    await expect(editor).toHaveURL(/tab=pending_approval/);
    await expect(editor.getByText(/Sent for approval/)).toBeVisible();
    const row = editor.locator('li', { hasText: CONTENT });
    await expect(row).toContainText('Pending approval');
    await editor.screenshot({
        path: `${SCREENSHOTS}/approval-submitted.png`,
        fullPage: true,
    });
    await editorContext.close();

    // 3. The approver sees the badge, opens Needs approval and approves.
    const approverContext = await browser.newContext({
        baseURL,
        storageState: { cookies: [], origins: [] },
    });
    const approver = await approverContext.newPage();
    await login(approver, APPROVER);
    await expect(approver.getByTestId('nav-approvals-badge')).toHaveText('1');
    await approver.getByTestId('nav-approvals').click();
    await expect(approver).toHaveURL(/\/approvals/);

    const card = approver.getByTestId('approval-card').filter({
        hasText: CONTENT,
    });
    await expect(card).toBeVisible();
    await expect(card).toContainText('E2E Editor');
    await expect(card).toContainText('3:00 PM');
    await approver.screenshot({
        path: `${SCREENSHOTS}/approval-needs-approval.png`,
        fullPage: true,
    });

    await card.getByRole('button', { name: 'Approve', exact: true }).click();
    await expect(approver.getByTestId('approvals-empty')).toBeVisible();
    await expect(approver.getByTestId('nav-approvals-badge')).toHaveCount(0);

    // 4. The calendar shows the post as scheduled at 3 PM.
    await approver.goto(`/calendar?view=week&date=${day}`);
    const chip = approver
        .getByTestId('week-grid')
        .locator(`[data-drop-id="slot:${day}T15:00"] [data-post-id]`, {
            hasText: 'E2E needs approval',
        });
    await expect(chip).toBeVisible();
    await expect(chip).toHaveAttribute('data-status', 'scheduled');
    await expect(chip).toContainText('3:00 PM');
    await chip.scrollIntoViewIfNeeded();
    await approver.screenshot({
        path: `${SCREENSHOTS}/approval-calendar.png`,
        fullPage: true,
    });

    // The post page shows the history.
    await chip.click();
    await expect(approver.getByTestId('post-status')).toHaveText('Scheduled');
    await expect(
        approver.getByTestId('thread-approval').filter({ hasText: 'approved' }),
    ).toContainText('E2E Approver');
    await approverContext.close();
});
