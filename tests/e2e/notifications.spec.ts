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

const CONTENT = 'E2E bell: Pohela Boishakh combo, order today!';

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

test('editor submits, the approver bell counts it without a reload, the click opens approvals', async ({
    browser,
    baseURL,
}, testInfo) => {
    await setApproval(
        browser,
        baseURL,
        testInfo.project.use.storageState as string,
        true,
    );

    // 1. The approver is on the dashboard with nothing unread (earlier specs
    //    may have left notifications: clear them).
    const approverContext = await browser.newContext({
        baseURL,
        storageState: { cookies: [], origins: [] },
    });
    const approver = await approverContext.newPage();
    await login(approver, APPROVER);

    const bell = approver.getByTestId('notification-bell');
    const count = approver.getByTestId('notification-count');

    if (await count.isVisible()) {
        await bell.click();
        await approver.getByRole('button', { name: 'Mark all read' }).click();
        await expect(count).toHaveCount(0);
        await approver.keyboard.press('Escape');
    }
    await expect(count).toHaveCount(0);

    // 2. The editor sends a post for approval, in another browser.
    const editorContext = await browser.newContext({
        baseURL,
        storageState: { cookies: [], origins: [] },
    });
    const editor = await editorContext.newPage();
    await login(editor, EDITOR);
    await editor.goto('/posts/create');
    await editor.getByRole('button', { name: /Dhaka Bakes Ltd/ }).click();
    await editor.locator('textarea').first().fill(CONTENT);
    await editor
        .locator('#scheduled_at')
        .fill(`${addDays(todayInTz(), 12)}T15:00`);
    await editor.getByRole('button', { name: 'Schedule', exact: true }).click();
    await expect(editor.getByText(/Sent for approval/)).toBeVisible();
    await editorContext.close();

    // 3. No reload on the approver's page: the polling fallback picks it up.
    await expect(approver).toHaveURL(/\/dashboard/);
    await expect(count).toHaveText('1', { timeout: 15_000 });

    await bell.click();
    const item = approver
        .getByTestId('notification-item')
        .filter({ hasText: 'A post needs your approval' })
        .first();
    await expect(item).toContainText('E2E Editor sent a post for approval');
    await expect(item).toContainText('Dhaka Bakes HQ');
    await approver.screenshot({
        path: `${SCREENSHOTS}/notifications-bell.png`,
    });

    // 4. Clicking opens the approvals page, and the notification is read.
    await item.click();
    await expect(approver).toHaveURL(/\/approvals$/);
    await expect(
        approver.getByTestId('approval-card').filter({ hasText: CONTENT }),
    ).toBeVisible();
    await expect(count).toHaveCount(0);

    // Clean up for the specs after this one: send the post back to draft.
    const card = approver
        .getByTestId('approval-card')
        .filter({ hasText: CONTENT });
    await card.getByRole('button', { name: 'Reject', exact: true }).click();
    await card.locator('textarea').fill('E2E cleanup');
    await card
        .getByRole('button', { name: 'Reject and send back to draft' })
        .click();
    await expect(card).toHaveCount(0);

    await approverContext.close();
});
