import { expect, test } from '@playwright/test';
import { EDITOR, SCREENSHOTS, TEAMMATE, login } from './helpers';

/**
 * Billing with BILLING_DRIVER=fake: no Stripe calls. The fake gateway
 * returns checkout.stripe.com / billing.stripe.com URLs; page.route() answers
 * them with a stub page, so the test sees the browser leave for Stripe.
 */
test('the billing owner sees plan and usage', async ({ page }) => {
    await page.goto('/dashboard');
    await page.getByTestId('nav-billing').click();
    await expect(page).toHaveURL(/\/billing$/);

    await expect(page.getByTestId('billing-plan')).toHaveText('pro');
    await expect(page.getByTestId('usage-seats')).toContainText('Team seats');
    await expect(page.getByTestId('usage-ai-credits')).toContainText('/ 2,000');
    await expect(page.getByTestId('plan-card-pro')).toContainText(
        'Current plan',
    );

    await page.screenshot({
        path: `${SCREENSHOTS}/billing.png`,
        fullPage: true,
    });
});

test.describe('as other users', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    test('Upgrade sends a free workspace to Stripe Checkout', async ({
        page,
    }) => {
        await page.route('https://checkout.stripe.com/**', (route) =>
            route.fulfill({
                status: 200,
                contentType: 'text/html',
                body: '<!doctype html><title>Stripe Checkout (stub)</title><h1>Stripe Checkout (stub)</h1>',
            }),
        );

        await login(page, TEAMMATE);
        await page.getByTestId('nav-billing').click();
        await expect(page).toHaveURL(/\/billing$/);
        await expect(page.getByTestId('billing-plan')).toHaveText('free');

        await page.getByRole('button', { name: 'Yearly' }).click();
        await page.getByTestId('plan-choose-pro').click();

        await expect(page).toHaveURL(
            /^https:\/\/checkout\.stripe\.com\/c\/pay\/cs_test_fake_\d+_price_pro_yearly$/,
        );
        await expect(
            page.getByRole('heading', { name: 'Stripe Checkout (stub)' }),
        ).toBeVisible();
    });

    test('members other than the billing owner get no billing page', async ({
        page,
    }) => {
        await login(page, EDITOR);
        await expect(page.getByTestId('nav-billing')).toHaveCount(0);

        const response = await page.goto('/billing');
        expect(response?.status()).toBe(403);
    });
});
