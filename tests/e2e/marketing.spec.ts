import { copyFileSync, mkdirSync } from 'node:fs';
import { devices, expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { SCREENSHOTS } from './helpers';

// Public pages: no session.
test.use({ storageState: { cookies: [], origins: [] } });

/** Committed copies for the PR and docs (only these; the rest stay local). */
const DOCS = 'docs/screenshots';
const COMMITTED = [
    'landing-desktop',
    'landing-mobile',
    'landing-dark-desktop',
    'landing-dark-mobile',
    'pricing',
    'pricing-mobile',
    'pricing-dark-desktop',
    'legal-desktop',
];

async function shoot(page: Page, name: string): Promise<void> {
    // The cookie notice covers the bottom of the page: close it first.
    const notice = page.getByTestId('cookie-notice');

    if (await notice.isVisible()) {
        await notice.getByRole('button').click();
        await expect(notice).toBeHidden();
    }

    // A full-page shot keeps the sticky header where the page is scrolled to.
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.waitForFunction(() => window.scrollY === 0);

    await page.screenshot({
        path: `${SCREENSHOTS}/${name}.png`,
        fullPage: true,
    });

    if (COMMITTED.includes(name)) {
        mkdirSync(DOCS, { recursive: true });
        copyFileSync(`${SCREENSHOTS}/${name}.png`, `${DOCS}/${name}.png`);
    }
}

type PricingProps = {
    currency: string;
    plans: Array<{
        key: string;
        prices: {
            monthly: { amount: number | null } | null;
            yearly: { amount: number | null; per_month?: number } | null;
        };
    }>;
};

/** The props the server rendered (config/billing.php through PlanCatalog). */
async function pageProps<T>(page: Page): Promise<T> {
    const json = await page.locator('script[data-page="app"]').textContent();

    return JSON.parse(json ?? '{}').props as T;
}

function money(minor: number, currency: string): string {
    return new Intl.NumberFormat('en', {
        style: 'currency',
        currency: currency.toUpperCase(),
        minimumFractionDigits: minor % 100 === 0 ? 0 : 2,
        maximumFractionDigits: 2,
    }).format(minor / 100);
}

test('the landing page loads with its sections, FAQ and legal links', async ({
    page,
}) => {
    const errors: string[] = [];
    page.on('pageerror', (e) => errors.push(e.message));
    page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));

    const response = await page.goto('/');
    expect(response?.status()).toBe(200);

    await expect(page).toHaveTitle(/SocialFlow/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    await expect(page.getByTestId('hero-cta')).toHaveAttribute(
        'href',
        /\/register$/,
    );
    for (const id of ['features', 'how-it-works', 'questions']) {
        await expect(page.locator(`#${id}`)).toBeVisible();
    }

    // Fake driver: the demo's channels are example accounts, no network.
    await expect(page.getByTestId('demo-channels')).not.toContainText(
        /Facebook|Instagram|LinkedIn|TikTok|YouTube|Pinterest/,
    );

    // The demo: the Agent fills the empty slots with drafts, then clears them.
    const status = page.locator('[aria-live="polite"]').first();
    await expect(status).toContainText('slots still empty');
    await page.getByTestId('demo-fill').click();
    await expect(status).toContainText('wait for your approval');
    await page
        .getByTestId('demo-channels')
        .getByRole('button', { name: 'Shop' })
        .click();
    await expect(
        page.getByTestId('demo-channels').getByRole('button', { name: 'Shop' }),
    ).toHaveAttribute('aria-pressed', 'true');
    await page.getByTestId('demo-fill').click();
    await page
        .getByTestId('demo-channels')
        .getByRole('button', { name: 'All' })
        .click();

    // Questions: native <details>, the first one open, no JS needed.
    const questions = page.locator('#questions details');
    await expect(questions.first()).toHaveAttribute('open', '');
    await questions.nth(1).locator('summary').click();
    await expect(questions.nth(1)).toHaveAttribute('open', '');

    await expect(
        page.getByTestId('legal-links').getByRole('link', {
            name: 'Privacy Policy',
        }),
    ).toBeVisible();

    // Light: no chart library, no realtime client on the landing page.
    const scripts = await page
        .locator('link[rel="modulepreload"], script[src]')
        .evaluateAll((els) =>
            els.map(
                (el) =>
                    (el as HTMLLinkElement).href ||
                    (el as HTMLScriptElement).src,
            ),
        );
    expect(scripts.join(' ')).not.toMatch(/recharts|pusher|echo|app-layout/i);

    // Our own "SF" lettermark in the header, no third-party logo.
    const logo = page.locator('header').getByTestId('app-logo');
    await expect(logo).toBeVisible();
    await expect(logo.locator('path')).toHaveCount(2);

    // The self-hosted display and body faces are in use.
    expect(
        await page.evaluate(() =>
            [...document.fonts]
                .filter((f) => f.status === 'loaded')
                .map((f) => f.family),
        ),
    ).toEqual(
        expect.arrayContaining([
            expect.stringContaining('Bricolage Grotesque'),
            expect.stringContaining('Instrument Sans'),
        ]),
    );
    expect(
        await page
            .locator('h1')
            .evaluate((h) => getComputedStyle(h).fontFamily),
    ).toContain('Bricolage Grotesque');

    // No Google Fonts request: the fonts are served from our own origin.
    const fontHosts = await page.evaluate(() =>
        performance
            .getEntriesByType('resource')
            .map((e) => new URL(e.name).host)
            .filter((h) => h.includes('google')),
    );
    expect(fontHosts).toEqual([]);

    // The footer's "Follow us" column is not there; support email only when set.
    await expect(page.locator('footer')).not.toContainText('Follow us');

    expect(errors).toEqual([]);
    await shoot(page, 'landing-desktop');
});

test('the theme toggle switches between light, dark and system', async ({
    page,
}) => {
    await page.goto('/');
    await page.evaluate(() => localStorage.removeItem('appearance'));
    await page.reload();

    const toggle = page.getByTestId('theme-toggle');
    const html = page.locator('html');
    const start = await toggle.getAttribute('data-appearance');

    const seen = new Set<string>([start ?? '']);
    for (let i = 0; i < 3; i++) {
        await toggle.click();
        const mode = (await toggle.getAttribute('data-appearance')) ?? '';
        seen.add(mode);

        if (mode === 'dark') {
            await expect(html).toHaveClass(/dark/);
        }

        if (mode === 'light') {
            await expect(html).not.toHaveClass(/dark/);
        }
    }

    expect([...seen].sort()).toEqual(['dark', 'light', 'system']);

    // Leave it dark for the dark screenshot, then reset.
    while ((await toggle.getAttribute('data-appearance')) !== 'dark') {
        await toggle.click();
    }

    await shoot(page, 'landing-dark-desktop');
    await page.evaluate(() => localStorage.removeItem('appearance'));
});

test.describe('mobile', () => {
    // iPhone 13 viewport and touch, on Chromium (defaultBrowserType can't
    // change inside a describe).
    const { defaultBrowserType: _browser, ...iphone } = devices['iPhone 13'];
    test.use(iphone);

    test('the landing page fits a phone screen', async ({ page }) => {
        await page.goto('/');

        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        await expect(page.getByTestId('hero-cta')).toBeVisible();

        // No horizontal scroll.
        const overflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth -
                document.documentElement.clientWidth,
        );
        expect(overflow).toBeLessThanOrEqual(0);

        await shoot(page, 'landing-mobile');
    });

    test('the landing page in dark mode on a phone', async ({ page }) => {
        await page.addInitScript(() =>
            localStorage.setItem('appearance', 'dark'),
        );
        await page.goto('/');

        await expect(page.locator('html')).toHaveClass(/dark/);
        await expect(page.getByTestId('theme-toggle')).toHaveAttribute(
            'data-appearance',
            'dark',
        );

        await shoot(page, 'landing-dark-mobile');
    });

    test('the pricing table scrolls inside its box on a phone', async ({
        page,
    }) => {
        await page.goto('/pricing');
        await expect(page.getByTestId('compare-table')).toBeVisible();

        const overflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth -
                document.documentElement.clientWidth,
        );
        expect(overflow).toBeLessThanOrEqual(0);

        await shoot(page, 'pricing-mobile');
    });
});

test('the pricing email box opens sign-up with the address filled in', async ({
    page,
}) => {
    await page.goto('/pricing');
    const form = page.getByTestId('start-email-form');
    const input = form.getByLabel('Work email');

    await input.fill('not-an-email');
    await form.getByRole('button', { name: 'Start free' }).click();
    await expect(form).toContainText('That address looks incomplete');
    await expect(page).toHaveURL(/\/pricing/);

    await input.fill('ana@example.com');
    await form.getByRole('button', { name: 'Start free' }).click();
    await expect(page).toHaveURL(/\/register\?email=ana%40example\.com$/);
    await expect(page.getByLabel('Email address')).toHaveValue(
        'ana@example.com',
    );
});

test('pricing and legal pages in their new look, light and dark', async ({
    page,
}) => {
    await page.goto('/privacy');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(
        'Privacy Policy',
    );
    await expect(page.getByTestId('legal-review-note')).toBeVisible();
    await shoot(page, 'legal-desktop');

    await page.addInitScript(() => localStorage.setItem('appearance', 'dark'));
    await page.goto('/pricing');
    await expect(page.locator('html')).toHaveClass(/dark/);
    await shoot(page, 'pricing-dark-desktop');
});

test('pricing shows the configured prices and switches to yearly', async ({
    page,
}) => {
    await page.goto('/pricing');
    const { currency, plans } = await pageProps<PricingProps>(page);
    const paid = plans.filter((p) => p.prices.monthly?.amount != null);
    expect(paid.length).toBeGreaterThan(0);

    const monthly = page.getByTestId('interval-monthly');
    const yearly = page.getByTestId('interval-yearly');
    await expect(monthly).toHaveAttribute('aria-checked', 'true');

    for (const plan of paid) {
        await expect(page.getByTestId(`price-${plan.key}`)).toHaveText(
            money(plan.prices.monthly!.amount!, currency),
        );
    }

    await shoot(page, 'pricing');

    await yearly.click();
    await expect(yearly).toHaveAttribute('aria-checked', 'true');
    await expect(page).toHaveURL(/interval=yearly/);

    for (const plan of paid) {
        const y = plan.prices.yearly!;
        await expect(page.getByTestId(`price-${plan.key}`)).toHaveText(
            money(y.per_month ?? y.amount!, currency),
        );
        await expect(page.getByTestId(`billed-${plan.key}`)).toContainText(
            money(y.amount!, currency),
        );
    }

    await shoot(page, 'pricing-yearly');

    // The choice survives a reload (?interval=yearly).
    await page.reload();
    await expect(page.getByTestId('interval-yearly')).toHaveAttribute(
        'aria-checked',
        'true',
    );

    // Keyboard: arrows move within the radiogroup.
    await page.getByTestId('interval-yearly').focus();
    await page.keyboard.press('ArrowLeft');
    await expect(monthly).toHaveAttribute('aria-checked', 'true');

    await expect(page.getByTestId('compare-table')).toBeVisible();
    await expect(page.locator('[data-testid^="cta-"]').first()).toBeVisible();
});

test('robots.txt and sitemap.xml are served', async ({ request }) => {
    const robots = await request.get('/robots.txt');
    expect(robots.ok()).toBe(true);
    expect(await robots.text()).not.toContain('admin');

    const sitemap = await request.get('/sitemap.xml');
    expect(sitemap.ok()).toBe(true);
    expect(await sitemap.text()).toContain('/pricing</loc>');
});
