import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import {
    PARTNER_WORKSPACE,
    SCREENSHOTS,
    SUPER_ADMIN,
    USER,
    addDays,
    todayInTz,
    totp,
} from './helpers';

async function adminLogin(page: Page): Promise<void> {
    await page.goto('/login');
    await page.locator('#email').fill(SUPER_ADMIN.email);
    await page.locator('#password').fill(SUPER_ADMIN.password);
    await page.getByRole('button', { name: 'Log in' }).click();

    // 2FA is required for the panel: the challenge comes first.
    await expect(page).toHaveURL(/two-factor-challenge/);
    await page.locator('input[name="code"]').fill(totp(SUPER_ADMIN.totpSecret));
    await page.getByRole('button', { name: 'Continue' }).click();
    await expect(page).not.toHaveURL(/two-factor-challenge/);
}

test('a customer gets a 404 on the admin panel', async ({ page }) => {
    // The default storage state is the seeded workspace owner (USER).
    const response = await page.goto('/admin');
    expect(response?.status()).toBe(404);
    expect(USER.email).not.toBe(SUPER_ADMIN.email);
});

test('a super admin overrides a workspace plan and finds it in the audit log', async ({
    browser,
    baseURL,
}) => {
    const context = await browser.newContext({
        baseURL,
        storageState: { cookies: [], origins: [] },
    });
    const page = await context.newPage();

    await adminLogin(page);
    await page.goto('/admin');
    await expect(page.getByText('SocialFlow admin')).toBeVisible();
    await expect(
        page.getByRole('heading', { name: 'Dashboard' }),
    ).toBeVisible();

    // Find the workspace.
    await page.getByRole('link', { name: 'Workspaces', exact: true }).click();
    await page.getByTestId('admin-search').fill('comp partner');
    await page.getByRole('button', { name: 'Search' }).click();
    const rows = page.getByTestId('admin-workspace-row');
    await expect(rows).toHaveCount(1);
    await rows.getByRole('link', { name: PARTNER_WORKSPACE }).click();
    await expect(
        page.getByRole('heading', { name: PARTNER_WORKSPACE }),
    ).toBeVisible();
    await expect(page.getByTestId('admin-workspace-plan')).toContainText(
        'free',
    );

    // Override: Pro until a date, with a reason.
    await page.getByTestId('admin-plan-override').click();
    const dialog = page.getByRole('dialog');
    await dialog.getByTestId('admin-override-plan').selectOption('pro');
    const until = addDays(todayInTz(), 60);
    await dialog.getByTestId('admin-override-ends').fill(until);

    // No reason: the browser refuses to submit, the server would 422.
    await dialog.getByTestId('admin-confirm').click();
    await expect(dialog).toBeVisible();

    await dialog
        .getByTestId('admin-reason')
        .fill('Beta partner: comp Pro for two months');
    await dialog.getByTestId('admin-confirm').click();
    await expect(dialog).toBeHidden();

    await expect(page.getByText(/is on pro until/)).toBeVisible();
    const plan = page.getByTestId('admin-workspace-plan');
    await expect(plan).toContainText('pro');
    await expect(plan).toContainText('Override until');
    await page.screenshot({
        path: `${SCREENSHOTS}/admin-workspace-override.png`,
        fullPage: true,
    });

    // The audit log shows who, what, on whom and why.
    await page.getByRole('link', { name: 'Audit log' }).click();
    const row = page.getByTestId('audit-row').first();
    await expect(row).toContainText('workspace.plan_override');
    await expect(row).toContainText(SUPER_ADMIN.email);
    await expect(row).toContainText(PARTNER_WORKSPACE);
    await expect(row).toContainText('Beta partner: comp Pro for two months');
    await page.screenshot({
        path: `${SCREENSHOTS}/admin-audit-log.png`,
        fullPage: true,
    });

    await context.close();
});
