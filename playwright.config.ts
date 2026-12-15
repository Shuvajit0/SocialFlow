import { existsSync } from 'node:fs';
import { defineConfig, devices } from '@playwright/test';

/**
 * E2E suite (tests/e2e). Runs against `php artisan serve` with the throwaway
 * e2e environment; `php artisan e2e:prepare` (guarded by App\Support\E2eGuard)
 * resets storage/e2e/e2e.sqlite and seeds it. Not part of CI.
 *
 *   cp .env.e2e.example .env.e2e
 *   npm run e2e
 */
if (!existsSync('.env.e2e')) {
    throw new Error(
        '.env.e2e not found: copy .env.e2e.example to .env.e2e first.',
    );
}

const PORT = 8123;
const executablePath = process.env.PW_CHROMIUM_PATH;

export default defineConfig({
    testDir: 'tests/e2e',
    outputDir: 'test-results',
    // The specs share one seeded database and change it: run them in order.
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: [['list']],
    // Logs in once (the login route is rate limited) and saves the session.
    globalSetup: './tests/e2e/global-setup.ts',
    use: {
        storageState: 'test-results/.auth/state.json',
        baseURL: `http://127.0.0.1:${PORT}`,
        trace: 'off',
        timezoneId: 'Asia/Dhaka',
        locale: 'en-US',
        ...devices['Desktop Chrome'],
        viewport: { width: 1440, height: 1000 },
        deviceScaleFactor: 2,
        launchOptions: executablePath ? { executablePath } : {},
    },
    webServer: {
        command: `php artisan e2e:prepare --env=e2e && php artisan serve --env=e2e --host=127.0.0.1 --port=${PORT}`,
        url: `http://127.0.0.1:${PORT}/login`,
        // Always start fresh: the database is reset on every run.
        reuseExistingServer: false,
        timeout: 120_000,
        stdout: 'pipe',
    },
});
