import { expect, test } from '@playwright/test';
import { SCREENSHOTS } from './helpers';

/**
 * Composer AI helper with AI_DRIVER=fake (deterministic answers, no network).
 * Suggestions change nothing until accepted; each call uses AI credits.
 */
test('caption from a brief: suggestion, accept, credits go down', async ({
    page,
}) => {
    await page.goto('/posts/create');

    const credits = page.getByTestId('ai-credits');
    await expect(credits).toHaveText(/AI credits left this month/);
    const before = Number(
        ((await credits.textContent()) ?? '').replace(/[^0-9]/g, ''),
    );
    expect(before).toBeGreaterThan(0);

    const postText = page.getByLabel('Post text');
    await postText.fill('Draft I wrote myself');

    await page
        .getByLabel('AI brief')
        .fill('New winter menu, 20% off this weekend');
    await page.getByRole('button', { name: 'Generate' }).click();

    const suggestions = page.getByTestId('ai-suggestions');
    await expect(
        suggestions.getByText(
            'Big news: New winter menu, 20% off this weekend! 🎉',
        ),
    ).toBeVisible();

    // A suggestion alone changes nothing.
    await expect(postText).toHaveValue('Draft I wrote myself');
    await expect(credits).not.toHaveText(
        `${before.toLocaleString()} AI credits left this month`,
    );
    const after = Number(
        ((await credits.textContent()) ?? '').replace(/[^0-9]/g, ''),
    );
    expect(after).toBeLessThan(before);

    await page
        .getByTestId('ai-assist')
        .screenshot({ path: `${SCREENSHOTS}/ai-suggestions.png` });

    await suggestions
        .getByRole('listitem')
        .nth(1)
        .getByRole('button', { name: 'Use' })
        .click();

    await expect(postText).toHaveValue(
        'Big news: New winter menu, 20% off this weekend! 🎉',
    );
    await expect(suggestions).toHaveCount(0);
});

test('shorten for X fits the weighted limit', async ({ page }) => {
    await page.goto('/posts/create');
    await page.getByRole('button', { name: /Dhaka Bakes \(X\)/ }).click();

    const long = 'আমাদের নতুন শীতকালীন মেনু এসেছে, এই সপ্তাহান্তে ২০% ছাড়! '.repeat(10);
    await page.getByLabel('Post text').fill(long);
    await expect(page.getByTestId('counter-x')).toHaveClass(/text-destructive/);

    await page.getByRole('tab', { name: /Dhaka Bakes \(X\)/ }).click();
    const assist = page.getByTestId('ai-assist');
    await assist.getByRole('button', { name: 'Shorten' }).click();
    await assist.getByRole('button', { name: 'Generate' }).click();

    await assist
        .getByTestId('ai-suggestions')
        .getByRole('button', { name: 'Use' })
        .first()
        .click();

    // Accepting on the X tab customizes the X text only.
    await expect(
        page.getByLabel('Customize text for Dhaka Bakes (X)'),
    ).toBeChecked();
    const counter = page.getByTestId('counter-x');
    await expect(counter).not.toHaveClass(/text-destructive/);
    await expect(counter).toContainText('· custom');
    const [used] = ((await counter.textContent()) ?? '')
        .replace(/[^0-9/]/g, '')
        .split('/');
    expect(Number(used)).toBeLessThanOrEqual(280);
});
