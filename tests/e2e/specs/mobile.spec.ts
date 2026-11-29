import { test, expect } from '@playwright/test';

const pages = ['/cup', '/cup/publication', '/cup/user', '/cup/catalog/product', '/cup/catalog/order', '/cup/file', '/cup/parameters'];

for (const url of pages) {
    test(`@mobile ${url} has no horizontal scroll and a working menu`, async ({ page }) => {
        await page.goto(url);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(overflow, 'horizontal overflow, px').toBeLessThanOrEqual(1);
        await page.getByRole('button', { name: /menu|меню/i }).first().click();
        await expect(page.locator('#cup-nav')).toBeInViewport();
    });
}
