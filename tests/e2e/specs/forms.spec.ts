import { test, expect } from '@playwright/test';

test('free tags: no empty chip, the control grows with the tags', async ({ page }) => {
    await page.goto('/cup/catalog/product/add');
    await page.getByRole('button', { name: /^\s*(more|еще|ще)/i }).click();
    const wrap = page.locator('input[name=tags] + .ts-wrapper');
    await expect(wrap.locator('.item')).toHaveCount(0);

    const input = wrap.locator('input[role=combobox]');
    for (const tag of ['alpha', 'beta', 'gamma', 'delta', 'epsilon', 'zeta', 'eta', 'theta', 'iota', 'kappa', 'lambda', 'mu']) {
        await input.fill(tag);
        await input.press('Enter');
    }
    await expect(wrap.locator('.item')).toHaveCount(12);
    await expect(wrap.locator('.item').first()).toContainText('alpha');
    // not clipped: the box is taller than one line when the chips wrap
    const box = await wrap.boundingBox();
    const last = await wrap.locator('.item').last().boundingBox();
    expect(last!.y + last!.height).toBeLessThanOrEqual(box!.y + box!.height + 1);
    // one frame only
    expect(await wrap.evaluate((e) => getComputedStyle(e).borderTopWidth)).toBe('0px');
});

test('the save button is [Save | floppy]: no arrow, no menu', async ({ page }) => {
    await page.goto('/cup/publication/add');
    const box = page.locator('[data-form-save]');
    await expect(box.locator('button')).toHaveCount(2);
    await expect(box.locator('button').first()).toHaveText(/save|сохран|зберегти/i);
    await expect(box.locator('button').last().locator('svg')).toHaveCount(1);
    await expect(box.locator('button').last()).toHaveText('');
    await expect(box.locator('[role=menu], [aria-haspopup]')).toHaveCount(0);
});

for (const url of ['/cup/page/add']) {
    test(`${url}: fits a 1440x900 window without a vertical scroll`, async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(url);
        await page.waitForTimeout(1200);
        const over = await page.evaluate(() => document.documentElement.scrollHeight - innerHeight);
        expect(over, 'px below the window').toBeLessThanOrEqual(0);
    });
}

test('"go to another page" hints use the in-app dialog, not the browser one', async ({ page }) => {
    let native = 0;
    page.on('dialog', (d) => { native++; d.dismiss(); });
    await page.goto('/cup/publication/add');
    await page.locator('a[href="/cup/publication/category/add"]').first().click();
    await expect(page.getByText(/another page|другую страницу|іншу сторінку/i).first()).toBeVisible();
    expect(native, 'a native confirm() opened').toBe(0);
    await page.getByRole('button', { name: /^(cancel|отмена|скасувати)$/i }).click();
});
