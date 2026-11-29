import { test, expect } from '@playwright/test';
import { confirmDialog, uid, watch } from '../support/helpers';

test('a publication is created, found in the list, edited and deleted', async ({ page }) => {
    const log = watch(page);
    const title = 'E2E publication ' + uid();
    const renamed = title + ' renamed';

    // a publication needs a category
    const category = 'E2E category ' + uid();
    await page.goto('/cup/publication/category/add');
    await page.locator('input[name=title]').fill(category);
    await page.locator('[data-form-save] button[value=exit]').click();
    await expect(page).toHaveURL(/\/cup\/publication\/category(\?|$)/);

    await page.goto('/cup/publication/add');
    await page.locator('input[name=title]').fill(title);
    // the select is replaced by Tom Select: set the value on the original and tell the form
    await page.locator('select[name=category]').evaluate((s: HTMLSelectElement, name) => {
        const o = [...s.options].find((x) => x.text.includes(name))!;
        s.value = o.value;
        s.dispatchEvent(new Event('change', { bubbles: true }));
    }, category);
    await page.locator('[data-form-save] button[value=exit]').first().click();
    await expect(page).toHaveURL(/\/cup\/publication(\?|$|\/)/);

    // list: the token filter narrows it down
    await page.goto('/cup/publication?q=' + encodeURIComponent(title));
    const row = page.locator('tbody tr', { hasText: title });
    await expect(row).toHaveCount(1);

    await row.locator('a[href$="/edit"]').first().click();
    await page.locator('input[name=title]').fill(renamed);
    await page.locator('[data-form-save] button[value=exit]').first().click();
    await page.goto('/cup/publication?q=' + encodeURIComponent(renamed));
    await expect(page.locator('tbody tr', { hasText: renamed })).toHaveCount(1);

    // delete asks first; cancel keeps the row
    const del = page.locator('tbody tr', { hasText: renamed }).locator('form[data-confirm] button');
    await del.click();
    await page.getByRole('button', { name: /cancel|отмена/i }).click();
    await expect(page.locator('tbody tr', { hasText: renamed })).toHaveCount(1);

    await del.click();
    await confirmDialog(page);
    await expect(page.locator('tbody tr', { hasText: renamed })).toHaveCount(0);

    // clean up the category
    await page.goto('/cup/publication/category');
    await page.locator('tbody tr', { hasText: category }).locator('form[data-confirm] button').click();
    await confirmDialog(page);
    await expect(page.locator('tbody tr', { hasText: category })).toHaveCount(0);
    log.assertClean();
});
