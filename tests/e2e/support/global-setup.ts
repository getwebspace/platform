import { execSync } from 'node:child_process';
import { chromium, type FullConfig } from '@playwright/test';

export const USER = process.env.E2E_USER || 'e2e';
export const PASSWORD = process.env.E2E_PASSWORD || 'e2e-pass-12345';

export default async function globalSetup(config: FullConfig) {
    // the user is made inside the dev container (set E2E_NO_DOCKER=1 if it already exists)
    if (!process.env.E2E_NO_DOCKER) {
        execSync(`docker-compose exec -T -e E2E_USER=${USER} -e E2E_PASSWORD=${PASSWORD} platform php tests/e2e/support/create-admin.php`, {
            cwd: '../..',
            stdio: 'inherit',
        });
    }

    const baseURL = config.projects[0].use.baseURL || 'http://localhost:9000';
    const browser = await chromium.launch();
    const page = await browser.newPage({ baseURL });
    await page.goto('/cup/login');
    await page.locator('input[name=identifier]').fill(USER);
    await page.locator('input[name=password]').fill(PASSWORD);
    await page.getByRole('button', { name: /sign in|войти/i }).click();
    await page.waitForURL((u) => !u.pathname.endsWith('/login'));
    await page.context().storageState({ path: 'support/.auth.json' });
    await browser.close();
}
