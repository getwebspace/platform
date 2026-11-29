import { test, expect } from '@playwright/test';
import { watch } from '../support/helpers';

test('references are switched inside the page, not in the sidebar menu', async ({ page }) => {
    const log = watch(page);
    await page.goto('/cup/reference/documents');
    await expect(page.locator('#cup-nav a[href^="/cup/reference"]')).toHaveCount(1);
    await expect(page.locator('#cup-nav a[href="/cup/reference/documents"]')).toHaveAttribute('aria-current', 'page');

    const nav = page.locator('main nav[aria-label]', { hasText: /./ }).first();
    await nav.getByRole('link', { name: /order status|статус/i }).first().click();
    await expect(page).toHaveURL(/\/cup\/reference\/order-status/);
    await expect(page.locator('#cup-nav a[href="/cup/reference/documents"]')).toHaveAttribute('aria-current', 'page');
    await expect(page.locator('main nav a[aria-current=page]')).toHaveAttribute('href', '/cup/reference/order-status');
    log.assertClean();
});

// the same pattern in the references and in the settings: a list on a desktop, one select on a phone
test('references and settings: a list of links on a desktop, no select', async ({ page }) => {
    for (const url of ['/cup/reference/documents', '/cup/parameters']) {
        await page.goto(url);
        await expect(page.locator('main select[data-native][aria-label]').first(), url).toBeHidden();
        await expect(page.locator('main aside nav').first(), url).toBeVisible();
    }
});

test('@mobile references and settings: one select instead of the list', async ({ page }) => {
    await page.goto('/cup/reference/countries');
    const refs = page.locator('main select[data-native][aria-label]').first();
    await expect(refs).toBeVisible();
    await expect(page.locator('main aside nav')).toBeHidden();
    await refs.selectOption('/cup/reference/tax-rates');
    await expect(page).toHaveURL(/tax-rates/);

    await page.goto('/cup/parameters');
    const sel = page.locator('main aside select[data-native]');
    await expect(sel).toBeVisible();
    await expect(page.locator('main aside nav')).toBeHidden();
    await sel.selectOption('user-common');
    await expect(page.locator('[data-section="user-common"]')).toBeVisible();
    await expect(page.locator('[data-section="other-common"]')).toBeHidden();
});
