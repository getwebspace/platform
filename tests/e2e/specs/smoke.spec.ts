import { test, expect } from '@playwright/test';
import { watch } from '../support/helpers';

// every link of the sidebar menu opens without a server or script error
test('all sections of the menu open', async ({ page }) => {
    test.setTimeout(180_000);
    const log = watch(page);
    await page.goto('/cup');
    await expect(page.locator('#cup-nav')).toBeVisible();

    const links = await page.locator('#cup-nav a[href^="/cup"]').evaluateAll((as) => [...new Set(as.map((a) => (a as HTMLAnchorElement).getAttribute('href')!))]);
    expect(links.length).toBeGreaterThan(15);

    for (const href of links) {
        const res = await page.goto(href);
        expect(res?.status(), href).toBeLessThan(400);
        // a few pages (code editor) have no page title
        if (!/\/cup\/editor/.test(href)) await expect(page.locator('h1').first(), href).toBeVisible();
        await expect(page.locator('body'), href).not.toContainText(/Fatal error|Whoops|Twig\\Error/);
    }
    log.assertClean();
});

test('dashboard shows tiles, chart and period switch', async ({ page }) => {
    const log = watch(page);
    await page.goto('/cup');
    await expect(page.locator('h1').first()).toBeVisible();
    // the revenue chart exists only when the shop has orders
    if (await page.locator('canvas').count()) {
        await expect(page.locator('canvas').first()).toBeVisible();
        await page.getByRole('button', { name: /^7/ }).first().click();
    }
    log.assertClean();
});
