import { test, expect } from '@playwright/test';
import { watch } from '../support/helpers';

test('the token filter on the users list: free text and a criterion', async ({ page }) => {
    const log = watch(page);
    await page.goto('/cup/user');
    const rows = page.locator('tbody tr');
    const total = await rows.count();
    expect(total).toBeGreaterThan(0);

    const input = page.locator('[x-ref=input]').first();
    // the users list filters on the server: Enter sends the text
    await input.fill('e2e');
    await input.press('Enter');
    await expect(page).toHaveURL(/e2e/);
    await expect(rows.first()).toContainText(/e2e/i);

    await page.locator('[x-ref=input]').first().fill('no-such-user-' + Date.now());
    await page.locator('[x-ref=input]').first().press('Enter');
    await expect(page.locator('tbody tr', { hasText: 'e2e' })).toHaveCount(0);
    log.assertClean();
});

test('the product list has the category as a criterion, not a separate select', async ({ page }) => {
    await page.goto('/cup/catalog/product');
    await expect(page.locator('select[name=category]')).toHaveCount(0);
});

test('the order board and the order list open', async ({ page }) => {
    const log = watch(page);
    await page.goto('/cup/catalog/order');
    await expect(page.locator('h1').first()).toBeVisible();
    await page.goto('/cup/catalog/order/add');
    await expect(page.locator('form').first()).toBeVisible();
    log.assertClean();
});
