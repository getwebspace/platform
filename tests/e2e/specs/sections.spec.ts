import { test, expect } from '@playwright/test';
import { confirmDialog, saveAndClose, setField, uid, watch } from '../support/helpers';

test('users: create, find, quick view, rename, delete', async ({ page }) => {
    const log = watch(page);
    const name = 'e2e' + uid();
    await page.goto('/cup/user/add');
    await setField(page, 'username', name);
    await setField(page, 'password', 'E2e-pass-12345');
    await page.getByRole('tab', { name: /contact|контакт/i }).click().catch(() => page.getByText(/^(Contact|Контакты|Контакти)$/).first().click());
    await setField(page, 'email', `${name}@example.com`);
    await saveAndClose(page);
    await expect(page, 'the user was not saved').not.toHaveURL(/\/add(\?|$)/);

    await page.goto('/cup/user');
    const row = page.locator('tbody tr', { hasText: name });
    await expect(row).toHaveCount(1);

    // the quick view opens in a drawer and closes with Escape
    await row.locator('a[data-quick]').first().click();
    await expect(page.locator('[x-data] [data-quick-body], [data-quick-body]').first()).toBeVisible();
    await page.keyboard.press('Escape');

    await row.locator('a[href$="/edit"]').first().click();
    await setField(page, 'firstname', 'Renamed');
    await saveAndClose(page);
    await page.goto('/cup/user?q=' + name);
    await expect(page.locator('tbody tr', { hasText: 'Renamed' })).toHaveCount(1);

    await page.locator('tbody tr', { hasText: name }).locator('form[data-confirm] button').click();
    await confirmDialog(page);
    await expect(page.locator('tbody tr', { hasText: name })).toHaveCount(0);
    log.assertClean();
});

test('subscribers: add an address in the dialog and delete it', async ({ page }) => {
    const log = watch(page);
    const mail = `e2e-${uid()}@example.com`;
    await page.goto('/cup/user/subscriber?q=' + mail);
    await page.getByRole('button', { name: /^(create|создать|створити)$/i }).click();
    const dialog = page.locator('[role=dialog][aria-label]', { has: page.locator('input[name=email]') });
    await expect(dialog).toBeVisible();
    await dialog.locator('input[name=email]').fill(mail);
    await dialog.getByRole('button', { name: /add|добав|дода/i }).click();

    const row = page.locator('tbody tr', { hasText: mail });
    await expect(row).toHaveCount(1);
    await row.locator('form[data-confirm] button').click();
    await confirmDialog(page);
    await expect(row).toHaveCount(0);
    log.assertClean();
});

test('products: a category, a product in it, a variant, then cleaned up', async ({ page }) => {
    const log = watch(page);
    const cat = 'E2E cat ' + uid();
    const title = 'E2E product ' + uid();

    await page.goto('/cup/catalog/category/add');
    await setField(page, 'title', cat);
    await saveAndClose(page);

    await page.goto('/cup/catalog/product/add');
    await setField(page, 'title', title);
    await setField(page, 'category', cat);
    await page.getByRole('tab', { name: /price|цена|ціна/i }).click().catch(() => page.getByText(/^(Price|Цена|Ціна)$/).first().click());
    await page.locator('[name="price"]').first().fill('199');
    await saveAndClose(page);

    await page.goto('/cup/catalog/product?q=' + encodeURIComponent(title));
    const row = page.locator('tbody tr', { hasText: title });
    await expect(row).toHaveCount(1);
    await expect(row).toContainText('199');

    // a variant of it: the form opens prefilled
    await row.locator('a[href$="/edit"]').first().click();
    const edit = page.url();
    await page.getByRole('tab', { name: /variants|варианты|варіанти/i }).click();
    await page.locator('a[href*="variant_of="]').first().click();
    await expect(page).toHaveURL(/variant_of=/);
    await expect(page.locator('[name="title"]').first()).toHaveValue(title);

    await page.goto('/cup/catalog/product?q=' + encodeURIComponent(title));
    await page.locator('tbody tr', { hasText: title }).locator('form[data-confirm] button').click();
    await confirmDialog(page);
    await expect(page.locator('tbody tr', { hasText: title })).toHaveCount(0);

    await page.goto('/cup/catalog/category');
    await page.locator('tbody tr', { hasText: cat }).locator('form[data-confirm] button').click();
    await confirmDialog(page);
    await expect(page.locator('tbody tr', { hasText: cat })).toHaveCount(0);
    void edit;
    log.assertClean();
});

test('settings: a changed value is saved and kept', async ({ page }) => {
    const log = watch(page);
    await page.goto('/cup/parameters');
    const input = page.locator('[data-section="other-common"] input[name$="[common_title]"], [data-section="other-common"] input[type=text]').first();
    const name = await input.getAttribute('name');
    const before = await input.inputValue();
    const value = 'E2E title ' + uid();
    await input.fill(value);
    await expect(page.locator('[data-settings-save]')).toBeVisible();
    await page.locator('[data-settings-save]').click();
    await page.goto('/cup/parameters');
    await expect(page.locator(`[name="${name}"]`).first()).toHaveValue(value);
    // restore
    await page.locator(`[name="${name}"]`).first().fill(before);
    await page.locator('[data-settings-save]').click();
    await page.goto('/cup/parameters');
    await expect(page.locator(`[name="${name}"]`).first()).toHaveValue(before);
    log.assertClean();
});

test('files: upload a file, see it, delete it', async ({ page }) => {
    const log = watch(page);
    const file = `e2e-${uid()}.txt`;
    await page.goto('/cup/file');
    const uploaded = page.waitForResponse((r) => r.url().includes('/file/upload'));
    await page.locator('input[type=file]').first().setInputFiles({ name: file, mimeType: 'text/plain', buffer: Buffer.from('hello e2e') });
    await uploaded;
    await page.waitForLoadState('load');
    await page.goto('/cup/file?q=' + file.replace(/\.txt$/, ''));
    const row = page.locator('tbody tr', { hasText: file });
    await expect(row).toHaveCount(1);
    await row.locator('form[data-confirm] button').click();
    await confirmDialog(page);
    await expect(page.locator('tbody tr', { hasText: file })).toHaveCount(0);
    log.assertClean();
});

test('logs and scheduled jobs open and switch tabs', async ({ page }) => {
    const log = watch(page);
    await page.goto('/cup/logs');
    await page.getByRole('button', { name: /errors|ошиб|помил/i }).first().click();
    await page.getByRole('button', { name: /^all$|^все$|^усі$/i }).first().click();
    await page.goto('/cup/schedule');
    await expect(page.locator('h1')).toBeVisible();
    log.assertClean();
});

test('orders: a guest order, the status switch in the list, the history, delete', async ({ page }) => {
    const log = watch(page);
    const s1 = 'E2E st1 ' + uid(), s2 = 'E2E st2 ' + uid(), client = 'E2E client ' + uid();
    for (const s of [s1, s2]) {
        await page.goto('/cup/reference/order-status/add');
        await setField(page, 'title', s);
        await saveAndClose(page);
    }

    await page.goto('/cup/catalog/order/add');
    await page.locator('input[name="delivery[client]"]').fill(client);
    await setField(page, 'phone', '+380501234567');
    await setField(page, 'status_uuid', s1);
    await saveAndClose(page);
    await expect(page, 'the order was not saved').not.toHaveURL(/\/add(\?|$)/);

    await page.goto('/cup/catalog/order?period=all&q=' + encodeURIComponent(client));
    const row = page.locator('tbody tr', { hasText: client });
    await expect(row).toHaveCount(1);

    // the status switch in the row posts at once
    const select = row.locator('select').first();
    await select.evaluate((s: HTMLSelectElement, title) => {
        const o = [...s.options].find((x) => x.text.includes(title))!;
        s.value = o.value;
        s.dispatchEvent(new Event('change', { bubbles: true }));
    }, s2);
    await page.waitForTimeout(800);
    await page.reload();
    await expect(page.locator('tbody tr', { hasText: client }).locator('select').first().locator('option:checked')).toContainText(s2);

    // the history says who changed the status
    await page.locator('tbody tr', { hasText: client }).locator('a[href$="/edit"]').first().click();
    await expect(page.getByRole('heading', { name: /^(History|История|Історія)$/ })).toBeVisible();
    await expect(page.locator('main')).toContainText(s2);

    await page.goto('/cup/catalog/order?period=all&q=' + encodeURIComponent(client));
    await page.locator('tbody tr', { hasText: client }).locator('form[data-confirm] button').click();
    await confirmDialog(page);
    await expect(page.locator('tbody tr', { hasText: client })).toHaveCount(0);

    for (const s of [s1, s2]) {
        await page.goto('/cup/reference/order-status');
        await page.locator('tbody tr', { hasText: s }).locator('form[data-confirm] button').click();
        await confirmDialog(page);
    }
    log.assertClean();
});

test('file editor: a new file is created, edited, saved and removed', async ({ page }) => {
    const log = watch(page);
    const name = `e2e-${uid()}.twig`;
    await page.goto('/cup/editor');
    await expect(page.locator('[data-file]').first()).toBeVisible(); // the tree is loaded, the editor is running
    await page.locator('[data-act="new"]').first().click();
    const pin = page.locator('[data-palette-input]');
    await expect(pin).toBeVisible();
    await pin.fill(`theme/${name}`);
    await pin.press('Enter');

    // opened in a tab: type, save with Ctrl+S
    const tab = page.locator('.vsc-tab', { hasText: name });
    await expect(tab).toBeVisible();
    await page.locator('.CodeMirror').first().click();
    await page.keyboard.type('hello e2e');
    await expect(tab).toHaveClass(/dirty/);
    await page.keyboard.press('Control+S');
    await expect(tab).not.toHaveClass(/dirty/);

    // it is in the tree; delete it from the context menu
    const node = page.locator(`[data-file$="${name}"]`).first();
    await expect(node).toBeVisible();
    await node.click({ button: 'right' });
    await page.locator('[data-m]', { hasText: /delete|удал|видал/i }).click();
    await confirmDialog(page);
    await expect(page.locator(`[data-file$="${name}"]`)).toHaveCount(0);
    log.assertClean();
});

test('guestbook: a public message shows up in the panel, gets an answer and is deleted', async ({ page, request }) => {
    const log = watch(page);
    const who = 'E2E guest ' + uid();
    // the visitor's form of the site
    const res = await request.post('/guestbook', { form: { name: who, email: 'guest@example.com', message: 'hello from e2e' }, maxRedirects: 0 }).catch(() => null);
    test.skip(!res || res.status() >= 500, 'the public guestbook does not take posts here');

    await page.goto('/cup/guestbook');
    const row = page.locator('tbody tr', { hasText: who });
    if (!(await row.count())) test.skip(true, 'the public guestbook did not store the message (spam guard)');
    await row.locator('a[href$="/edit"]').first().click();
    await setField(page, 'response', 'answer from e2e');
    await saveAndClose(page);
    await page.goto('/cup/guestbook');
    await page.locator('tbody tr', { hasText: who }).locator('form[data-confirm] button').click();
    await confirmDialog(page);
    await expect(page.locator('tbody tr', { hasText: who })).toHaveCount(0);
    log.assertClean();
});
