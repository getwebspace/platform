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

test('settings: groups of sections are folded, a new section starts from the top', async ({ page }) => {
    await page.goto('/cup/parameters');
    const item = (id: string) => page.locator(`main aside nav [data-item="${id}"]`);
    const group = (key: string) => page.locator(`main aside nav [data-group="${key}"] > button`).first();

    await expect(item('other-common')).toBeVisible();
    await expect(item('catalog-general')).toBeHidden();
    await group('catalog').click();
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    await item('catalog-general').click();
    await expect(page.locator('[data-section="catalog-general"]')).toBeVisible();
    expect(await page.evaluate(() => window.scrollY)).toBe(0);

    await group('common').click();
    await page.reload();
    await expect(item('catalog-general')).toBeVisible();
    await expect(item('other-common')).toBeHidden();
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
