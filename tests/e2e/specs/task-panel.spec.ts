import { test, expect, type Page } from '@playwright/test';
import { watch } from '../support/helpers';

const task = (n: number, date: string, status = 'done') => ({ uuid: `01a00000-0000-7000-8000-00000000000${n}`, title: `Task ${n}`, action: 'x', status, progress: 0, date });

const toggle = (page: Page) => page.locator('header button[\\@click*="panel.open"]').click();

test('the task panel asks the server when it opens, follows a running task and rests when closed', async ({ page }) => {
    const log = watch(page);
    let calls = 0;
    let status = 'queue';
    await page.route('**/cup/refresh', async (route) => {
        const known = (route.request().postData() || '').includes('tasks');
        calls++;
        const t = task(1, '2026-01-01T10:00:00.000000Z', status);
        await route.fulfill({ json: { task: { new: known ? [] : [t], update: known ? [t] : [], delete: [] } } });
    });
    await page.goto('/cup');
    await expect.poll(() => calls).toBe(1);
    await page.waitForTimeout(3000);
    expect(calls, 'a closed panel does not ask').toBe(1);

    status = 'work';
    const row = page.locator('aside[role=complementary] li');
    await toggle(page);
    await expect(row).toContainText(/Work|Работает/, { timeout: 1000 });
    status = 'done';
    await expect(row).toContainText(/Done|Выполнено/, { timeout: 2500 });

    await page.keyboard.press('Escape');
    await page.waitForTimeout(500);
    const closed = calls;
    await page.waitForTimeout(6000);
    expect(calls).toBe(closed);
    log.assertClean();
});

test('older tasks that come later stay below the newer ones', async ({ page }) => {
    const answers = [
        { new: [task(3, '2026-01-03T10:00:00.000000Z'), task(4, '2026-01-03T10:00:00.000000Z')], update: [], delete: [] },
        { new: [task(1, '2026-01-01T10:00:00.000000Z'), task(2, '2026-01-02T10:00:00.000000Z')], update: [], delete: [] },
    ];
    await page.route('**/cup/refresh', (route) => route.fulfill({ json: { task: answers.shift() || { new: [], update: [], delete: [] } } }));
    await page.goto('/cup');
    await toggle(page);
    await expect(page.locator('aside[role=complementary] li span:first-child')).toHaveText(['Task 4', 'Task 3', 'Task 2', 'Task 1']);
});
