import { mkdirSync } from 'node:fs';
import { chromium } from '@playwright/test';
import type { FullConfig } from '@playwright/test';
import { login } from './helpers';

export default async function globalSetup(config: FullConfig): Promise<void> {
    const { baseURL, storageState, launchOptions } = config.projects[0].use;
    mkdirSync('test-results/.auth', { recursive: true });

    const browser = await chromium.launch(launchOptions);
    const page = await browser.newPage({ baseURL });
    await login(page);
    await page.context().storageState({ path: storageState as string });
    await browser.close();
}
