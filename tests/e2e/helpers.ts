import { createHmac } from 'node:crypto';
import { expect } from '@playwright/test';
import type { Page } from '@playwright/test';

export const SCREENSHOTS = 'tests/e2e/screenshots';

export const USER = { email: 'e2e@example.com', password: 'password' };

/** Second seeded user, with their own workspace (E2eSeeder::TEAMMATE_EMAIL). */
export const TEAMMATE = { email: 'teammate@example.com', password: 'password' };

/** Seeded members of the owner's workspace (E2eSeeder::EDITOR_EMAIL / APPROVER_EMAIL). */
export const EDITOR = { email: 'editor@example.com', password: 'password' };
export const APPROVER = { email: 'approver@example.com', password: 'password' };

/** Owner and client of the workspace with backfilled analytics (E2eSeeder::seedAnalytics). */
export const ANALYST = { email: 'analytics@example.com', password: 'password' };
export const ANALYTICS_CLIENT = {
    email: 'analytics-client@example.com',
    password: 'password',
};

export const OWNER_WORKSPACE = 'Dhaka Bakes HQ';
export const TEAMMATE_WORKSPACE = "Teammate's Workspace";

/** The e2e user's timezone (E2eSeeder::TIMEZONE). */
export const TZ = 'Asia/Dhaka';

export async function login(page: Page, user = USER): Promise<void> {
    await page.goto('/login');
    await page.locator('#email').fill(user.email);
    await page.locator('#password').fill(user.password);
    await page.getByRole('button', { name: 'Log in' }).click();
    await expect(page).toHaveURL(/\/dashboard/);
}

/** Today in the user's timezone, "YYYY-MM-DD". */
export function todayInTz(): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: TZ }).format(
        new Date(),
    );
}

export function addDays(ymd: string, days: number): string {
    const [y, m, d] = ymd.split('-').map(Number);
    const date = new Date(Date.UTC(y, m - 1, d + days));

    return date.toISOString().slice(0, 10);
}

/** "2027-03-10" + "10:00" -> "Mar 10, 2027 10:00 AM" (posts list format). */
export function listFormat(ymd: string, hhmm: string): string {
    const [y, m, d] = ymd.split('-').map(Number);
    const [h, min] = hhmm.split(':').map(Number);
    const month = new Date(Date.UTC(y, m - 1, d)).toLocaleDateString('en-US', {
        month: 'short',
        timeZone: 'UTC',
    });

    return `${month} ${d}, ${y} ${h % 12 === 0 ? 12 : h % 12}:${String(min).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
}

/**
 * Drag with real mouse events, in small steps (dnd-kit's pointer sensor
 * needs movement past its 5px activation distance).
 */
export async function dragTo(
    page: Page,
    source: ReturnType<Page['locator']>,
    target: ReturnType<Page['locator']>,
): Promise<void> {
    const from = await source.boundingBox();
    const to = await target.boundingBox();

    if (!from || !to) {
        throw new Error('Drag source or target is not visible.');
    }

    await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
    await page.mouse.down();
    await page.mouse.move(
        from.x + from.width / 2 + 10,
        from.y + from.height / 2 + 10,
        { steps: 5 },
    );
    await page.mouse.move(to.x + to.width / 2, to.y + to.height / 2, {
        steps: 20,
    });
    await page.mouse.move(to.x + to.width / 2 + 2, to.y + to.height / 2 + 2, {
        steps: 2,
    });
    await page.mouse.up();
}

/** account.spec.ts users (E2eSeeder::seedPrivacy). */
export const LEAVER = { email: 'leaver@example.com', password: 'password' };
export const HEIR = { email: 'heir@example.com', password: 'password' };
export const SCRAPPER = { email: 'scrapper@example.com', password: 'password' };
export const LEAVER_WORKSPACE = 'Leaver Studio';
export const SCRAP_WORKSPACE = 'Scrap Workspace';

/** The seeded super admin (E2eSeeder::ADMIN_EMAIL / ADMIN_TOTP_SECRET). */
export const SUPER_ADMIN = {
    email: 'admin@example.com',
    password: 'password',
    totpSecret: 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
};
export const PARTNER_WORKSPACE = 'Comp Partner Studio';

function base32Decode(input: string): Buffer {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    let bits = '';

    for (const char of input.replace(/=+$/, '').toUpperCase()) {
        bits += alphabet.indexOf(char).toString(2).padStart(5, '0');
    }

    const bytes: number[] = [];

    for (let i = 0; i + 8 <= bits.length; i += 8) {
        bytes.push(parseInt(bits.slice(i, i + 8), 2));
    }

    return Buffer.from(bytes);
}

/** RFC 6238 TOTP (SHA-1, 30 s, 6 digits), as Fortify / Google2FA checks it. */
export function totp(secret: string, at = Date.now()): string {
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(at / 1000 / 30)));
    const hmac = createHmac('sha1', base32Decode(secret))
        .update(counter)
        .digest();
    const offset = hmac[hmac.length - 1] & 0xf;
    const code = (hmac.readUInt32BE(offset) & 0x7fffffff) % 1_000_000;

    return String(code).padStart(6, '0');
}
