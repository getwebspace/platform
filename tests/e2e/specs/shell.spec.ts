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

test('the dashboard chart survives a period with no orders and comes back', async ({ page }) => {
    const log = watch(page);
    await page.goto('/cup');
    test.skip(!(await page.locator('canvas').count()), 'no orders, no chart');
    const state = () => page.evaluate(() => {
        const c = (window as any).Chart.getChart(document.querySelector('canvas')!);
        return c ? { labels: c.data.labels.length, w: Math.round(c.width) } : null;
    });
    const day = (i: number, n = 0) => ({ date: '2026-01-' + String(i + 1).padStart(2, '0'), sum: n * 100, order_count: n, average_check: n ? 100 : 0 });
    const send = (rows: unknown[]) => page.evaluate((r) => window.dispatchEvent(new CustomEvent('dash-change', { detail: r })), rows);

    await send(Array.from({ length: 7 }, (_, i) => day(i)));        // a week without orders
    expect((await state())!.labels).toBe(7);
    await send(Array.from({ length: 30 }, (_, i) => day(i, 1 + (i % 3))));
    expect(await state()).toMatchObject({ labels: 30 });
    expect((await state())!.w).toBeGreaterThan(100);
    // the real switch buttons too
    for (const d of ['7', '30', '90', '7', '30']) {
        await page.getByRole('button', { name: new RegExp('^' + d + '$') }).first().click();
        await expect.poll(async () => (await state())?.labels).toBe(Number(d));
    }
    log.assertClean();
});

test('the icon buttons of the top bar are squares of one size', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/cup');
    const sizes = await page.locator('header button:has(svg):not(:has-text("Ctrl")), header a:has(svg)').evaluateAll((els) =>
        els.filter((e) => (e as HTMLElement).offsetWidth > 0).map((e) => { const r = e.getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; }));
    expect(sizes.length).toBeGreaterThan(3);
    for (const [w, h] of sizes) expect([w, h]).toEqual([36, 36]);
});

test('the file editor fills the window: the page does not scroll, the status bar is at the bottom', async ({ page }) => {
    for (const [w, h] of [[1280, 800], [1000, 640]]) {
        await page.setViewportSize({ width: w, height: h });
        await page.goto('/cup/editor');
        await expect(page.locator('[data-file]').first()).toBeVisible();
        const m = await page.evaluate(() => ({ over: document.documentElement.scrollHeight - innerHeight, bottom: Math.round(document.querySelector('.vsc')!.getBoundingClientRect().bottom), h: innerHeight }));
        expect(m.over, `${w}x${h}: the page scrolls`).toBeLessThanOrEqual(0);
        expect(m.bottom).toBe(m.h);
    }
});

test('the file editor: a hidden explorer gives its place to the editor, the buttons are one line, the code follows the width', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.goto('/cup/editor');
    await expect(page.locator('[data-file]').first()).toBeVisible();
    await page.locator('[data-file]').first().click();
    await expect(page.locator('.vsc-tab')).toBeVisible();

    const widths = () => page.evaluate(() => {
        const vsc = document.querySelector('.vsc')!.getBoundingClientRect().width;
        const main = document.querySelector('.vsc-main')!.getBoundingClientRect().width;
        const cm = document.querySelector('.CodeMirror')!.getBoundingClientRect().width;
        return { vsc, main, cm };
    });
    const before = await widths();
    await page.locator('[data-act="sidebar"]').first().click();
    await page.waitForTimeout(300);
    const after = await widths();
    expect(after.main, 'the editor takes the room of the hidden explorer').toBeGreaterThan(before.main + 200);
    expect(after.main).toBeGreaterThan(after.vsc - 60);
    expect(after.cm, 'the code fills the editor').toBeGreaterThan(after.main - 4);

    // Save / Save all: an icon and a text in one line
    const heights = await page.locator('.vsc-actions button').evaluateAll((els) => els.map((e) => Math.round(e.getBoundingClientRect().height)));
    for (const h of heights) expect(h).toBeLessThanOrEqual(30);

    await page.setViewportSize({ width: 1500, height: 800 });
    await page.waitForTimeout(300);
    const wide = await widths();
    expect(wide.cm).toBeGreaterThan(after.cm + 100);
});

test('the counter of a client-side list does not move the search field', async ({ page }) => {
    for (const url of ['/cup/reference/manufacturer', '/cup/reference/currencies', '/cup/catalog/attribute', '/cup/reference/countries', '/cup/catalog/category', '/cup/user/group']) {
        await page.goto(url);
        const input = page.locator('[data-table] [x-ref=input]').first();
        if (!(await input.isVisible().catch(() => false))) continue;
        const box = async () => (await input.locator('xpath=ancestor::div[contains(@class,"min-w-0")][1]').boundingBox())!;
        const before = await box();
        await input.fill('zzz-no-such-row');
        await page.waitForTimeout(300);
        const after = await box();
        expect(after.x, url).toBeCloseTo(before.x, 0);
        expect(after.width, url).toBeCloseTo(before.width, 0);
        return;
    }
    test.skip(true, 'no list with a search bar here');
});

test('the icons of the file editor sit in the middle of their buttons', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.goto('/cup/editor');
    await expect(page.locator('[data-file]').first()).toBeVisible();
    const offsets = await page.evaluate(() => [...document.querySelectorAll('.vsc-activity button, .vsc-side-head button')].map((b) => {
        const bb = b.getBoundingClientRect(), s = b.querySelector('svg')!.getBoundingClientRect();
        return Math.max(Math.abs(s.x + s.width / 2 - (bb.x + bb.width / 2)), Math.abs(s.y + s.height / 2 - (bb.y + bb.height / 2)));
    }));
    expect(offsets.length).toBeGreaterThan(3);
    for (const o of offsets) expect(o).toBeLessThanOrEqual(2);
});

test('the order list counts the rows it shows', async ({ page }) => {
    await page.goto('/cup/catalog/order?period=all');
    const rows = await page.locator('main table tbody tr').count();
    const title = await page.locator('h1').first().innerText();
    expect(Number(title.match(/\((\d+)\)/)?.[1])).toBeGreaterThanOrEqual(rows);
    if (rows) await expect(page.getByText(/Нет данных|No data/)).toBeHidden();
});

test('the address of a publication stands level with its title', async ({ page, isMobile }) => {
    test.skip(!!isMobile);
    await page.goto('/cup/publication/add');
    const a = await page.locator('[name=title]').boundingBox();
    const b = await page.locator('[name=address]').boundingBox();
    expect(Math.abs(a!.y - b!.y)).toBeLessThanOrEqual(1);
});

test('the search of the settings is in the header and finds a field', async ({ page, isMobile }) => {
    test.skip(!!isMobile);
    await page.goto('/cup/parameters');
    const search = page.locator('header ~ * input[type=search], main input[type=search]').first();
    const head = await page.locator('h1').first().boundingBox();
    const box = await search.boundingBox();
    expect(Math.abs(box!.y + box!.height / 2 - (head!.y + head!.height / 2))).toBeLessThan(30);
    await search.fill('mail');
    await expect(page.locator('.settings-found').first()).toBeVisible();
});
