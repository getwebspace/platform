import { test, expect } from '@playwright/test';
import { watch } from '../support/helpers';

test('the theme switch persists', async ({ page }) => {
    await page.goto('/cup');
    const html = page.locator('html');
    const before = await html.evaluate((e) => e.classList.contains('dark'));
    await page.locator('header button[aria-label*="heme"], header button[aria-label*="ем"]').first().click();
    const dark = async () => html.evaluate((e) => e.classList.contains('dark'));
    // a menu or a toggle: take the first item when a menu opened
    if ((await dark()) === before) await page.getByRole('menuitem').first().click();
    await page.reload();
    expect(await dark()).not.toBe(before);
    await page.evaluate(() => localStorage.removeItem('cup-theme'));
});

test('the command palette finds a section with the keyboard', async ({ page }) => {
    const log = watch(page);
    await page.goto('/cup');
    await page.keyboard.press('Control+K');
    const dialog = page.locator('[x-data=palette]');
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('input')).toBeFocused();
    await dialog.locator('input').fill('members');
    await dialog.locator('input').press('Enter');
    await expect(page).toHaveURL(/\/cup\/user/);
    log.assertClean();
});

test('the side menu collapses and remembers it', async ({ page }) => {
    await page.goto('/cup');
    await expect(page.locator('#cup-nav')).toBeVisible();
    await page.evaluate(() => localStorage.setItem('cup-nav', '0'));
    await page.reload();
    await expect(page.locator('#cup-nav')).not.toBeInViewport();
    await page.evaluate(() => localStorage.removeItem('cup-nav'));
});

test('the donate dialog opens as a full dialog, not inside the header', async ({ page }) => {
    await page.goto('/cup');
    await page.getByRole('button', { name: /donate|поддерж/i }).click();
    const dialog = page.locator('[role=dialog][aria-label]', { has: page.locator('iframe') });
    await expect(dialog).toBeVisible();
    expect((await dialog.boundingBox())!.height).toBeGreaterThan(400);
    await expect(dialog.locator('iframe')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
});

test('opening a page does not shift its content', async ({ page }) => {
    const seen: number[] = [];
    await page.addInitScript(() => {
        (window as any).__xs = [];
        const tick = () => { const h = document.querySelector('main h1'); if (h) (window as any).__xs.push(Math.round(h.getBoundingClientRect().x)); requestAnimationFrame(tick); };
        requestAnimationFrame(tick);
    });
    await page.goto('/cup/publication');
    await page.waitForTimeout(600);
    const xs: number[] = await page.evaluate(() => (window as any).__xs);
    expect(xs.length).toBeGreaterThan(3);
    expect(new Set(xs).size, 'the heading moved: ' + [...new Set(xs)].join(',')).toBe(1);
    void seen;
});

test('the palette lists menu links with their own group, not the logo', async ({ page }) => {
    await page.goto('/cup');
    await page.keyboard.press('Control+K');
    const dialog = page.locator('[x-data=palette]');
    await expect(dialog.locator('input')).toBeFocused();
    await expect(dialog).not.toContainText('WebSpace Engine');
    const first = dialog.locator('[data-i], li, button').filter({ hasText: /Control Panel|Панел/ }).first();
    await expect(first).toBeVisible();
    await expect(first).not.toContainText(/Publications|Публикации/);
});

test('the dashboard chart keeps its lines and labels after dark -> light', async ({ page }) => {
    await page.goto('/cup');
    await page.evaluate(() => localStorage.setItem('cup-theme', 'dark'));
    await page.reload();
    test.skip(!(await page.locator('canvas').count()), 'no orders, no chart');
    await page.locator('header button[aria-label*="heme"], header button[aria-label*="ем"]').first().click();
    await expect(page.locator('html')).not.toHaveClass(/dark/);
    await page.waitForTimeout(1800);
    const colors = await page.evaluate(() => {
        const c = (window as any).Chart.getChart(document.querySelector('canvas')!);
        return [c.data.datasets[0].borderColor, c.data.datasets[2].backgroundColor, c.scales.y.options.ticks.color, c.scales.x.options.ticks.color];
    });
    for (const col of colors) expect(col).toMatch(/^rgba\(\d+,\d+,\d+,[\d.]+\)$/);
    await page.evaluate(() => localStorage.removeItem('cup-theme'));
});
