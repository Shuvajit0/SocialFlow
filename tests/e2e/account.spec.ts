import { expect, test } from '@playwright/test';
import type { Browser, Page } from '@playwright/test';
import {
    HEIR,
    LEAVER,
    LEAVER_WORKSPACE,
    SCRAP_WORKSPACE,
    SCRAPPER,
    SCREENSHOTS,
    login,
} from './helpers';

async function freshPage(browser: Browser, baseURL?: string): Promise<Page> {
    const context = await browser.newContext({
        baseURL,
        storageState: { cookies: [], origins: [] },
    });

    return context.newPage();
}

test('a billing owner transfers their workspace, then deletes their account', async ({
    browser,
    baseURL,
}) => {
    const page = await freshPage(browser, baseURL);
    await login(page, LEAVER);

    // 1. Blocked while they own a workspace.
    await page.goto('/settings/profile');
    const blocked = page.getByTestId('delete-user-blocked');
    await expect(blocked).toContainText(LEAVER_WORKSPACE);
    await expect(
        page.locator('[data-test="delete-user-button"]'),
    ).toBeDisabled();
    await page.screenshot({
        path: `${SCREENSHOTS}/account-delete-blocked.png`,
        fullPage: true,
    });

    // 2. Hand the workspace to the admin from the danger zone.
    await page.goto('/workspace/settings');
    const danger = page.getByTestId('danger-zone');
    await danger
        .getByTestId('transfer-user')
        .selectOption({ label: 'E2E Heir (admin)' });
    await danger.locator('#transfer-password').fill(LEAVER.password);
    await danger.getByTestId('transfer-submit').click();
    await expect(
        page.getByText('E2E Heir is now the billing owner.'),
    ).toBeVisible();
    // No longer the billing owner: the danger zone is gone.
    await expect(page.getByTestId('danger-zone')).toHaveCount(0);

    // 3. Delete the account: password + DELETE.
    await page.goto('/settings/profile');
    await expect(page.getByTestId('delete-user-blocked')).toHaveCount(0);
    await page.locator('[data-test="delete-user-button"]').click();
    await page.locator('#password').fill(LEAVER.password);
    const confirm = page.locator('[data-test="confirm-delete-user-button"]');
    await page.locator('[data-test="delete-user-confirmation"]').fill('delete');
    await confirm.click();
    await expect(
        page.getByText('Type DELETE (in capitals) to confirm.'),
    ).toBeVisible();
    await page.locator('[data-test="delete-user-confirmation"]').fill('DELETE');
    await confirm.click();
    await expect(page).toHaveURL(/\/$/);

    // 4. Gone: logging in fails.
    await page.goto('/login');
    await page.locator('#email').fill(LEAVER.email);
    await page.locator('#password').fill(LEAVER.password);
    await page.getByRole('button', { name: 'Log in' }).click();
    await expect(page).toHaveURL(/\/login/);
    await expect(page.getByText(/credentials do not match/i)).toBeVisible();

    // 5. The heir now owns it: in Leaver Studio they see the danger zone.
    const heir = await freshPage(browser, baseURL);
    await login(heir, HEIR);
    await heir.getByTestId('workspace-switcher').click();
    await heir
        .getByTestId('workspace-option')
        .filter({ hasText: LEAVER_WORKSPACE })
        .click();
    await heir.goto('/workspace/settings');
    await heir.getByTestId('delete-workspace-button').click();
    await expect(
        heir.getByRole('dialog').getByText(`Delete ${LEAVER_WORKSPACE}?`),
    ).toBeVisible();
});

test('a billing owner deletes a workspace by typing its name', async ({
    browser,
    baseURL,
}) => {
    const page = await freshPage(browser, baseURL);
    await login(page, SCRAPPER);

    await page.goto('/workspace/settings');
    await page.getByTestId('delete-workspace-button').click();

    const confirm = page.getByTestId('delete-workspace-confirm');
    await page.locator('#delete-workspace-name').fill('Scrap');
    await expect(confirm).toBeDisabled();
    await page.locator('#delete-workspace-name').fill(SCRAP_WORKSPACE);
    await page.locator('#delete-workspace-password').fill(SCRAPPER.password);
    await page.screenshot({
        path: `${SCREENSHOTS}/workspace-delete-confirm.png`,
    });
    await expect(confirm).toBeEnabled();
    await confirm.click();

    // Their only workspace: off to create a new one.
    await expect(page).toHaveURL(/\/workspaces\/create/);
});
