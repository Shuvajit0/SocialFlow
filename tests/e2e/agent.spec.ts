import { expect, test } from '@playwright/test';
import { ANALYST, SCREENSHOTS, login } from './helpers';

/**
 * Agent mode with AGENT_DRIVER=fake (deterministic, no network) and the sync
 * queue: the run finishes while the request is handled. Runs in the
 * analytics workspace (agency plan, backfilled metrics and brand examples),
 * so the main workspace's approval counts stay as approval.spec.ts expects.
 */
test.use({ storageState: { cookies: [], origins: [] } });

test("goal → run completes → the agent's drafts wait in Needs approval", async ({
    page,
}) => {
    await login(page, ANALYST);
    await page.getByTestId('nav-agent').click();
    await expect(page).toHaveURL(/\/agent$/);

    await page.getByLabel('Goal').fill('Next week 3 posts about winter menu');
    // Suggested from the English goal; the number field is what counts.
    await expect(page.getByLabel('How many posts?')).toHaveValue('3');
    await page.getByRole('button', { name: 'Start' }).click();

    await expect(page).toHaveURL(/\/agent\/runs\/\d+$/);
    await expect(page.getByTestId('agent-run-status')).toHaveText('Completed');
    await expect(page.getByTestId('agent-drafts-count')).toHaveText('3 / 3');
    await expect(page.getByTestId('agent-draft-link')).toHaveCount(3);

    const steps = page.getByTestId('agent-step');
    await expect(steps.first()).toHaveAttribute(
        'data-tool',
        'get_brand_profile',
    );
    await expect(
        page.locator(
            '[data-testid="agent-step"][data-tool="create_draft_post"]',
        ),
    ).toHaveCount(3);
    await expect(steps.last()).toHaveAttribute('data-tool', 'request_approval');

    await page.screenshot({
        path: `${SCREENSHOTS}/agent-run.png`,
        fullPage: true,
    });

    // A draft link opens the post, waiting for approval.
    await page.getByTestId('agent-draft-link').first().click();
    await expect(page).toHaveURL(/\/posts\/\d+$/);
    await page.goBack();

    await page.getByRole('link', { name: 'Review in Needs approval' }).click();
    await expect(page).toHaveURL(/\/approvals$/);
    const cards = page.getByTestId('approval-card');
    await expect(cards).toHaveCount(3);
    await expect(page.getByTestId('agent-badge')).toHaveCount(3);

    await page.screenshot({
        path: `${SCREENSHOTS}/agent-approvals.png`,
        fullPage: true,
    });

    // The run is listed on the Agent page.
    await page.getByTestId('nav-agent').click();
    await expect(page.getByTestId('agent-runs')).toContainText(
        'Next week 3 posts about winter menu',
    );
});
