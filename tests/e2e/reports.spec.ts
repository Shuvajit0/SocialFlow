import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { ANALYST, SCREENSHOTS, login } from './helpers';

/**
 * Reports on the backfilled analytics workspace (E2eSeeder::seedAnalytics):
 * the CSV export, a PDF generated (sync queue in e2e) and downloaded through
 * its signed link, and the lazily loaded CJK fonts.
 */
test.use({ storageState: { cookies: [], origins: [] } });
// One login for the whole file (the login route is rate limited).
test.describe.configure({ mode: 'serial' });

let page: Page;
const cjkRequests: string[] = [];

test.beforeAll(async ({ browser }) => {
    page = await browser.newPage();
    page.on('request', (r) => {
        if (/noto-sans-(jp|sc|kr)/.test(r.url())) {
            cjkRequests.push(r.url());
        }
    });
    await login(page, ANALYST);
});

test.afterAll(async () => {
    await page.close();
});

const HEADER = [
    'Published at',
    'Channel',
    'Platform',
    'Content',
    'Reach',
    'Impressions',
    'Engagements',
    'Engagement rate',
    'URL',
];

/** Minimal RFC 4180 parser (quoted fields, "" escapes, CRLF or LF). */
function parseCsv(text: string): string[][] {
    const rows: string[][] = [];
    let row: string[] = [];
    let field = '';
    let quoted = false;

    for (let i = 0; i < text.length; i++) {
        const c = text[i];

        if (quoted) {
            if (c === '"' && text[i + 1] === '"') {
                field += '"';
                i++;
            } else if (c === '"') {
                quoted = false;
            } else {
                field += c;
            }
        } else if (c === '"') {
            quoted = true;
        } else if (c === ',') {
            row.push(field);
            field = '';
        } else if (c === '\n' || c === '\r') {
            if (c === '\r' && text[i + 1] === '\n') {
                i++;
            }
            row.push(field);
            rows.push(row);
            row = [];
            field = '';
        } else {
            field += c;
        }
    }

    if (field !== '' || row.length > 0) {
        row.push(field);
        rows.push(row);
    }

    return rows;
}

test('exports the dashboard posts as CSV', async () => {
    await expect(page.getByTestId('kpi-reach-value')).toBeVisible();
    // Nothing on the dashboard is CJK: its font chunk is never requested.
    await page.waitForLoadState('networkidle');
    expect(cjkRequests).toEqual([]);

    await page.getByRole('radio', { name: '7 days' }).click();
    await expect(page).toHaveURL(/[?&]range=7(&|$)/);

    await page.getByTestId('export-menu').click();
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByTestId('export-csv').click(),
    ]);

    expect(download.suggestedFilename()).toMatch(
        /-posts-\d{4}-\d{2}-\d{2}-\d{4}-\d{2}-\d{2}\.csv$/,
    );
    const bytes = readFileSync((await download.path())!);

    // UTF-8 BOM, so Excel reads Bangla and other scripts correctly.
    expect([...bytes.subarray(0, 3)]).toEqual([0xef, 0xbb, 0xbf]);

    const rows = parseCsv(bytes.subarray(3).toString('utf8').trim());
    expect(rows[0]).toEqual(HEADER);
    expect(rows.length).toBeGreaterThan(1);

    // A data row: local date and time, a platform, numbers, a rate, a URL.
    const [
        at,
        channel,
        platform,
        ,
        reach,
        impressions,
        engagements,
        rate,
        url,
    ] = rows[1];
    expect(at).toMatch(/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/);
    expect(channel).not.toBe('');
    expect(['Facebook', 'X', 'LinkedIn']).toContain(platform);
    for (const n of [reach, impressions, engagements]) {
        expect(n).toMatch(/^\d+$/);
    }
    expect(rate).toMatch(/^(\d+\.\d{2}%)?$/);
    expect(url).toMatch(/^https?:\/\//);
});

test('generates a PDF report and the signed download link works', async () => {
    await page.goto('/dashboard');
    await page.getByTestId('export-menu').click();
    await page.getByTestId('export-pdf').click();
    await expect(page.getByText('Generating the PDF report')).toBeVisible();

    // e2e runs the queue synchronously: the report is ready on the next visit.
    await page.reload();
    const link = page
        .getByTestId('recent-reports')
        .getByTestId('report-download')
        .first();
    await expect(link).toBeVisible();
    const href = await link.getAttribute('href');
    expect(href).toMatch(/^\/reports\/\d+\/download\?expires=\d+&signature=/);

    await page.screenshot({
        path: `${SCREENSHOTS}/reports-dashboard.png`,
        fullPage: true,
    });

    const response = await page.request.get(href!);
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('application/pdf');
    const body = await response.body();
    expect(body.subarray(0, 4).toString()).toBe('%PDF');

    // The bell has the "ready" notification with the same kind of link.
    await page
        .getByRole('button', { name: /notifications/i })
        .first()
        .click();
    await expect(
        page.getByText('Your analytics report is ready').first(),
    ).toBeVisible();

    // Tampering with the signature is refused.
    const tampered = await page.request.get(
        href!.replace('signature=', 'signature=0'),
    );
    expect(tampered.status()).toBe(403);
});

test('CJK fonts load once CJK text is typed in the composer', async () => {
    expect(cjkRequests).toEqual([]);

    await page.goto('/posts/create');
    await page.getByLabel('Post text').fill('新年のお知らせ こんにちは');
    await expect
        .poll(() => cjkRequests.length, { timeout: 10_000 })
        .toBeGreaterThan(0);
});
