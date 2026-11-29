import { test, expect } from '@playwright/test';
import { watch } from '../support/helpers';

// the list of the products is the big one (thousands): a page of it, searched, sorted and filtered on the server
test('the nomenclature is paged: a page, the pager, the live search, the sort, no reload', async ({ page }) => {
    const log = watch(page);
    await page.goto('/cup/catalog/product');
    const rows = page.locator('[data-swap] tbody tr');
    const total = Number((await page.locator('h1').innerText()).match(/\((\d+)\)/)![1]);
    test.skip(total < 120, 'the database has no big catalog');
    expect(await rows.count(), 'a page, not the whole list').toBeLessThanOrEqual(50);
    await expect(page.locator('[data-pager]')).toContainText(String(total));

    // the pager does not reload the page
    await page.evaluate(() => ((window as any).__same = 1));
    const first = await rows.first().innerText();
    await page.locator('[data-pager] a[data-live-link]', { hasText: /^2$/ }).click();
    await expect(page).toHaveURL(/page=2/);
    await expect(rows.first()).not.toHaveText(first);
    expect(await page.evaluate(() => (window as any).__same), 'the page was reloaded').toBe(1);

    // the search works on the whole list while it is typed
    const input = page.locator('[data-filterbar] [x-ref=input]');
    await input.fill('Seed product 3 ');
    await expect(page).toHaveURL(/q=Seed/);
    await expect.poll(async () => await rows.count()).toBeGreaterThan(0);
    await expect(rows.first()).toContainText('Seed product 3');
    await expect(page.locator('h1')).not.toContainText(String(total));
    expect(await page.evaluate(() => (window as any).__same)).toBe(1);

    // the sort is the sort of the whole list
    await input.fill('');
    await expect(page).not.toHaveURL(/q=/);
    await input.press('Escape'); // the dropdown of the criteria closes
    await page.locator('h1').click();
    await page.getByRole('link', { name: /^Price/ }).click();
    await expect(page).toHaveURL(/sort=price&dir=asc/);
    await page.getByRole('link', { name: /^Price/ }).click();
    await expect(page).toHaveURL(/dir=desc/);
    log.assertClean();
});

test('a link to a page of the list works on its own (no script needed)', async ({ page }) => {
    await page.goto('/cup/catalog/product');
    test.skip(Number((await page.locator('h1').innerText()).match(/\((\d+)\)/)![1]) < 120, 'the database has no big catalog');
    await page.goto('/cup/catalog/product?page=2&sort=title&dir=desc');
    await expect(page.locator('[data-pager] [aria-current=page]')).toHaveText('2');
    await expect(page.locator('th[aria-sort=descending]')).toHaveCount(1);
});

test('an order opens without the search of the client', async ({ page }) => {
    await page.goto('/cup/catalog/order?period=all');
    const edit = page.locator('tbody tr a[href$="/edit"]').first();
    test.skip(!(await edit.count()), 'no orders');
    await edit.click();
    await expect(page.locator('input[name="delivery[client]"]')).not.toHaveValue('');
    await page.waitForTimeout(900); // the search of a typed value waits 300 ms
    await expect(page.locator('[x-data^=entitySearch] .absolute.z-50:visible')).toHaveCount(0);
});

test('live search on the other lists: users, orders, publications, pages', async ({ page }) => {
    for (const [url, term] of [['/cup/user', 'e2e'], ['/cup/catalog/order?period=all', 'Seed client 1'], ['/cup/publication', 'a'], ['/cup/page', 'a']]) {
        await page.goto(url);
        const input = page.locator('[data-filterbar] [x-ref=input]');
        await input.fill(term);
        await expect(page, url).toHaveURL(/q=/);
        await expect(page.locator('[data-swap]')).toBeVisible();
    }
});
