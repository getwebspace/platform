import { test, expect } from '@playwright/test';
import { watch } from '../support/helpers';

// every "add" form of the panel: no script errors, no horizontal overflow, one save button, no stacked separators
const forms = [
    'api-key', 'catalog/attribute', 'catalog/category', 'catalog/order', 'catalog/product', 'form', 'page', 'publication/category', 'publication',
    'reference/address-format', 'reference/countries', 'reference/currencies', 'reference/deliveries', 'reference/documents', 'reference/length-classes',
    'reference/manufacturer', 'reference/order-status', 'reference/payments', 'reference/requisites', 'reference/social-networks', 'reference/stock-status',
    'reference/store-locations', 'reference/tax-rates', 'reference/weight-classes', 'user', 'user/group',
];

for (const form of forms) {
    test(`form ${form}`, async ({ page }) => {
        const log = watch(page);
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(`/cup/${form}/add`);
        await expect(page.locator('h1').first()).toBeVisible();
        await expect(page.locator('main [data-form-save]')).toHaveCount(1);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(overflow, 'horizontal overflow').toBeLessThanOrEqual(1);
        // two separators with nothing between them
        const stacked = await page.evaluate(() => [...document.querySelectorAll('main hr')].filter((h) => h.nextElementSibling && h.nextElementSibling.tagName === 'HR').length);
        expect(stacked).toBe(0);
        log.assertClean();
    });
}

// the "nothing here" state and the create button are the same everywhere
test('empty states share one look', async ({ page }) => {
    for (const url of ['/cup/schedule', '/cup/api-key', '/cup/user/subscriber']) {
        await page.goto(url);
        // only where the list is empty right now (the other tests leave nothing, but the database is shared)
        if (await page.locator('main tbody tr').count()) continue;
        await expect(page.locator('main svg[class*="opacity-40"]:visible').first(), url).toBeVisible();
    }
});

test('the create buttons of the references are all plain "Create"', async ({ page }) => {
    for (const ref of ['documents', 'payments', 'order-status', 'stock-status', 'countries', 'requisites']) {
        await page.goto(`/cup/reference/${ref}`);
        await expect(page.locator(`main a[href="/cup/reference/${ref}/add"]`).first(), ref).toHaveText(/^\s*(create|создать|створити)\s*$/i);
    }
});

test('the requisites form lays its fields out in a grid', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/cup/reference/requisites/add');
    const widths = await page.locator('main input[name^="value["]').evaluateAll((els) => els.map((e) => Math.round(e.getBoundingClientRect().width)));
    expect(Math.min(...widths), 'a field is squeezed').toBeGreaterThan(120);
});
