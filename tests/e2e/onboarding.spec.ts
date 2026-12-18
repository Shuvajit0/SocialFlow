import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { SCREENSHOTS } from './helpers';

// A brand-new user: no saved session.
test.use({ storageState: { cookies: [], origins: [] } });

const NEW_USER = {
    name: 'Nadia Rahman',
    email: `nadia-${Date.now()}@example.com`,
    password: 'a-long-password-for-e2e',
};

/** The signed verification link, from the e2e-only artisan command. */
function verificationUrl(email: string): string {
    return execFileSync(
        'php',
        ['artisan', 'e2e:verification-url', email, '--env=e2e'],
        { encoding: 'utf8' },
    ).trim();
}

function step(page: Page, key: string) {
    return page.getByTestId(`onboarding-step-${key}`);
}

test('register, see the checklist, complete steps and hide it', async ({
    page,
}) => {
    // Sign up from the landing page.
    await page.goto('/');
    await page.getByTestId('hero-cta').click();
    await expect(page).toHaveURL(/\/register$/);

    await page.locator('#name').fill(NEW_USER.name);
    await page.locator('#email').fill(NEW_USER.email);
    await page.locator('#password').fill(NEW_USER.password);
    await page.locator('#password_confirmation').fill(NEW_USER.password);
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page).toHaveURL(/\/email\/verify|\/verify-email/);

    // Verify the address (the link from the verification email).
    await page.goto(verificationUrl(NEW_USER.email));
    await expect(page).toHaveURL(/\/dashboard/);

    // The checklist, nothing done yet.
    const card = page.getByTestId('onboarding-checklist');
    await expect(card).toBeVisible();
    await expect(page.getByTestId('onboarding-progress')).toHaveText(
        '0 of 5 done',
    );
    for (const key of ['workspace', 'channel', 'brand', 'post', 'invite']) {
        await expect(step(page, key)).toHaveAttribute('data-done', 'false');
    }

    // Empty analytics explain what to do instead of showing zeros.
    await expect(page.getByTestId('analytics-empty')).toBeVisible();

    await page.screenshot({
        path: `${SCREENSHOTS}/onboarding-checklist.png`,
        fullPage: true,
    });

    // Step 1: workspace name + timezone, inline.
    await step(page, 'workspace')
        .getByRole('button', { name: 'Set up' })
        .click();
    await page.locator('#onboarding-name').fill('Nadia Studio');
    await page.locator('#onboarding-timezone').selectOption('Asia/Dhaka');
    await step(page, 'workspace').getByRole('button', { name: 'Save' }).click();

    await expect(step(page, 'workspace')).toHaveAttribute('data-done', 'true');
    await expect(page.getByTestId('onboarding-progress')).toHaveText(
        '1 of 5 done',
    );

    // Step 2: connect a (fake) channel from the checklist link.
    await step(page, 'channel')
        .getByRole('link', { name: 'Connect a channel' })
        .click();
    await expect(page).toHaveURL(/\/channels$/);
    await page.getByRole('button', { name: /^Connect Facebook/ }).click();
    await expect(page.getByText(/Connected /).first()).toBeVisible();

    await page.goto('/dashboard');
    await expect(step(page, 'channel')).toHaveAttribute('data-done', 'true');
    await expect(page.getByTestId('onboarding-progress')).toHaveText(
        '2 of 5 done',
    );

    // Optional steps can be skipped.
    await page.getByTestId('onboarding-skip-invite').click();
    await expect(page.getByTestId('onboarding-skip-invite')).toBeHidden();
    await expect(step(page, 'invite')).toHaveAttribute('data-done', 'false');

    // The post step opens the composer with the AI brief focused.
    await step(page, 'post')
        .getByRole('link', { name: 'Write with AI' })
        .click();
    await expect(page).toHaveURL(/\/posts\/create\?ai=1/);
    await expect(page.getByTestId('ai-brief')).toBeFocused();

    // Hide the checklist: it stays hidden.
    await page.goto('/dashboard');
    await page.getByTestId('onboarding-dismiss').click();
    await expect(card).toBeHidden();
    await page.reload();
    await expect(page.getByTestId('onboarding-checklist')).toBeHidden();
});

test.describe('seeded owner', () => {
    // The session global-setup saved (the login route is rate limited).
    test.use({ storageState: 'test-results/.auth/state.json' });

    test('existing workspaces never see the checklist', async ({ page }) => {
        await page.goto('/dashboard');
        await expect(page.getByRole('heading').first()).toBeVisible();
        await expect(page.getByTestId('onboarding-checklist')).toHaveCount(0);
    });
});
