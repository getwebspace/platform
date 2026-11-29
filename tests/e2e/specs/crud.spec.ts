import { test, expect, type Page } from '@playwright/test';
import { confirmDialog, fillRequired, saveAndClose, setField, uid, watch } from '../support/helpers';

type Entity = {
    name: string;
    base: string; // /cup/<base>, the list; /add and /<uuid>/edit are below it
    fields: Record<string, string | number>; // besides the title
    title?: string; // the name of the title field (default "title")
    before?: (page: Page) => Promise<() => Promise<void>>; // makes what the entity needs first, returns the clean-up
    prepare?: (page: Page) => Promise<void>; // on the open form, before saving
};

// a country needs an address format
const withAddressFormat = async (page: Page) => {
    const title = 'E2E fmt ' + uid();
    await page.goto('/cup/reference/address-format/add');
    await setField(page, 'title', title);
    await fillRequired(page);
    await saveAndClose(page);
    return async () => {
        await page.goto('/cup/reference/address-format');
        await page.locator('tbody tr', { hasText: title }).locator('form[data-confirm] button').click();
        await confirmDialog(page);
    };
};

// the entities that are made from a plain form: created, found in the list, renamed and deleted
const entities: Entity[] = [
    { name: 'page', base: 'page', fields: {} },
    { name: 'user group', base: 'user/group', fields: {} },
    { name: 'form', base: 'form', fields: { mailto: 'e2e@example.com' } },
    { name: 'catalog category', base: 'catalog/category', fields: {} },
    { name: 'catalog attribute', base: 'catalog/attribute', fields: { type: 0, group: 'e2e' } },
    { name: 'api key', base: 'api-key', fields: {} },
    { name: 'publication category', base: 'publication/category', fields: {} },
    ...[
        ['documents', { 'value[template]': 'x' }],
        ['social-networks', {}],
        ['countries', { 'value[iso_2]': 'ZZ' }, withAddressFormat],
        ['payments', {}],
        ['deliveries', {}],
        ['address-format', {}],
        ['store-locations', {}],
        ['requisites', {}],
        ['manufacturer', {}],
        ['order-status', {}],
        ['stock-status', {}],
        ['length-classes', {}],
        ['weight-classes', {}],
        ['tax-rates', {}],
    ].map(([ref, fields, before, prepare]: any[]) => ({ name: `reference ${ref}`, base: `reference/${ref}`, fields: fields as Record<string, string>, before, prepare })),
];

for (const e of entities) {
    test(`${e.name}: create, find, rename, delete`, async ({ page }) => {
        const log = watch(page);
        const field = e.title || 'title';
        const title = `E2E ${uid()}`;
        const renamed = `${title} renamed`;
        const row = (t: string) => page.locator('tbody tr', { hasText: t });

        const cleanup = e.before ? await e.before(page) : null;
        await page.goto(`/cup/${e.base}/add`);
        await setField(page, field, title);
        for (const [name, value] of Object.entries(e.fields)) await setField(page, name, value);
        if (e.prepare) await e.prepare(page);
        await fillRequired(page);
        await saveAndClose(page);
        // saved: the list (or, for an API key, its page with the token), not the empty form again
        await expect(page, 'the form was not saved').not.toHaveURL(/\/add(\?|$)/);

        await page.goto(`/cup/${e.base}?q=${encodeURIComponent(title)}`); // a big list is paged: look for the row by the search
        await expect(row(title)).toHaveCount(1);

        await row(title).locator('a[href$="/edit"]').first().click();
        await expect(page.locator(`[name="${field}"]`).first()).toHaveValue(title);
        await setField(page, field, renamed);
        await saveAndClose(page);
        await page.goto(`/cup/${e.base}?q=${encodeURIComponent(renamed)}`);
        await expect(row(renamed)).toHaveCount(1);

        await row(renamed).locator('form[data-confirm] button').click();
        await confirmDialog(page);
        await expect(row(renamed)).toHaveCount(0);
        if (cleanup) await cleanup();
        log.assertClean();
    });
}
