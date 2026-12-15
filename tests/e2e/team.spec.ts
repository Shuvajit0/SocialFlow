import { expect, test } from '@playwright/test';
import {
    OWNER_WORKSPACE,
    SCREENSHOTS,
    TEAMMATE,
    TEAMMATE_WORKSPACE,
    login,
} from './helpers';

test('invite a teammate, who accepts and can switch between both workspaces', async ({
    page,
    browser,
    baseURL,
}) => {
    // 1. The owner invites the teammate as an editor (the seeded editor and
    //    approver already use two seats).
    await page.goto('/members');
    await expect(page.getByTestId('seats')).toHaveText('2 / 15 seats used');
    await page.getByLabel('Email').fill(TEAMMATE.email);
    await page.getByLabel('Role', { exact: true }).selectOption('editor');
    await page.getByRole('button', { name: 'Send invite' }).click();

    const banner = page.getByTestId('invite-link');
    await expect(banner).toBeVisible();
    const link = (await banner.locator('code').textContent())!.trim();
    expect(link).toContain('/invitations/');
    expect(link).toContain('signature=');

    await expect(
        page.getByTestId('invitation-list').getByText(TEAMMATE.email),
    ).toBeVisible();
    await expect(page.getByTestId('seats')).toHaveText('3 / 15 seats used');
    await page.screenshot({
        path: `${SCREENSHOTS}/team-invite-sent.png`,
        fullPage: true,
    });

    // 2. The teammate (own session) logs in, opens the link and accepts.
    const context = await browser.newContext({
        baseURL,
        storageState: { cookies: [], origins: [] },
    });
    const mate = await context.newPage();
    await login(mate, TEAMMATE);
    await mate.goto(link);
    await expect(mate.getByTestId('invitation-summary')).toContainText(
        OWNER_WORKSPACE,
    );
    await mate.getByRole('button', { name: 'Accept invitation' }).click();
    await expect(mate).toHaveURL(/\/dashboard/);
    await expect(mate.getByTestId('current-workspace-name')).toHaveText(
        OWNER_WORKSPACE,
    );

    // 3. The switcher lists both workspaces; the invited one is current.
    await mate.getByTestId('workspace-switcher').click();
    const options = mate.getByTestId('workspace-option');
    await expect(options).toHaveCount(2);
    await expect(
        options
            .filter({ hasText: OWNER_WORKSPACE })
            .getByLabel('Current workspace'),
    ).toBeVisible();
    await expect(options.filter({ hasText: TEAMMATE_WORKSPACE })).toBeVisible();
    await mate.waitForTimeout(300); // let the menu's open animation finish
    await mate.screenshot({
        path: `${SCREENSHOTS}/team-switcher.png`,
        fullPage: true,
    });

    // 4. Switch back to their own workspace.
    await options.filter({ hasText: TEAMMATE_WORKSPACE }).click();
    await expect(mate.getByTestId('current-workspace-name')).toHaveText(
        TEAMMATE_WORKSPACE,
    );
    await context.close();

    // 5. The owner sees the teammate as an editor; the invitation is gone.
    await page.goto('/members');
    const row = page.locator(`[data-member-email="${TEAMMATE.email}"]`);
    await expect(row).toBeVisible();
    await expect(row.getByRole('combobox')).toHaveValue('editor');
    await expect(page.getByTestId('invitation-list')).toHaveCount(0);
    await expect(page.getByTestId('seats')).toHaveText('3 / 15 seats used');
    await expect(
        page
            .locator('[data-member-email="e2e@example.com"]')
            .getByText('Workspace owner'),
    ).toBeVisible();
    await page.screenshot({
        path: `${SCREENSHOTS}/team-members.png`,
        fullPage: true,
    });
});
