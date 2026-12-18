import { expect, test } from '@playwright/test';
import { SCREENSHOTS } from './helpers';

// Public pages: no session.
test.use({ storageState: { cookies: [], origins: [] } });

const PAGES = [
    { path: '/privacy', title: 'Privacy Policy' },
    { path: '/terms', title: 'Terms of Service' },
    { path: '/data-deletion', title: 'Data Deletion Instructions' },
    { path: '/cookies', title: 'Cookie Notice' },
];

for (const { path, title } of PAGES) {
    test(`${title} loads without login, with the lawyer review note`, async ({
        page,
    }) => {
        const response = await page.goto(path);
        expect(response?.status()).toBe(200);

        await expect(
            page.getByRole('heading', { level: 1, name: title }),
        ).toBeVisible();
        await expect(page.getByTestId('legal-review-note')).toBeVisible();
        await expect(page.getByText('[COMPANY NAME]').first()).toBeVisible();
        await page.screenshot({
            path: `${SCREENSHOTS}/legal${path.replace('/', '-')}.png`,
            fullPage: true,
        });
    });
}

test('the privacy policy names every processor', async ({ page }) => {
    await page.goto('/privacy');

    for (const name of [
        'OpenAI',
        'Anthropic',
        'Google',
        'Stripe',
        'Cloudflare R2',
        'Postmark',
        'Sentry',
    ]) {
        await expect(page.getByText(name).first()).toBeVisible();
    }
});

test('the welcome footer links to the legal pages and the cookie notice can be dismissed', async ({
    page,
}) => {
    await page.goto('/');

    const notice = page.getByTestId('cookie-notice');
    await expect(notice).toBeVisible();
    await notice.getByRole('button').click();
    await expect(notice).toBeHidden();

    await page.getByRole('link', { name: 'Privacy Policy' }).click();
    await expect(page).toHaveURL(/\/privacy$/);
    await expect(
        page.getByRole('heading', { level: 1, name: 'Privacy Policy' }),
    ).toBeVisible();

    // Dismissed for good.
    await page.reload();
    await expect(page.getByTestId('cookie-notice')).toBeHidden();
});

test('the terms template has a fair-use clause for "Unlimited" limits, marked for review', async ({
    page,
}) => {
    await page.goto('/terms');

    const clause = page.getByTestId('terms-fair-use');
    await expect(clause).toBeVisible();
    await expect(clause).toContainText('Fair use of “Unlimited” limits');
    await expect(clause).toContainText('LAWYER REVIEW REQUIRED');
    await expect(page.getByText('[PAYMENT PROVIDER]')).toBeVisible();
    await expect(page.locator('article')).not.toContainText('Stripe');
});
