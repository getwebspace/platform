import { expect, type Page } from '@playwright/test';

/** Collects JS errors and failed requests of a page; call assertClean() at the end of a test. */
export function watch(page: Page) {
    const problems: string[] = [];
    page.on('pageerror', (e) => problems.push('js: ' + e.message));
    page.on('console', (m) => {
        // Alpine reports template mistakes through console.error
        if (m.type() === 'error' && !/favicon|Failed to load resource/.test(m.text())) problems.push('console: ' + m.text());
    });
    page.on('response', (r) => {
        if (r.status() >= 500) problems.push(`http ${r.status()}: ${r.url()}`);
    });

    return { assertClean: () => expect(problems, problems.join('\n')).toEqual([]) };
}

/** Confirms the in-app dialog (store "confirm") that replaces window.confirm(). */
export async function confirmDialog(page: Page) {
    await page.locator('.fixed button', { hasText: /^(Delete|Yes|Удалить|Да)$/ }).last().click();
}

export const uid = () => Math.random().toString(36).slice(2, 8);

import type { Page as P } from '@playwright/test';

/** Sets a field of the panel's form by its name: text inputs are filled, selects (Tom Select hides the original) get the option by text or index. */
export async function setField(page: P, name: string, value: string | number) {
    const el = page.locator(`[name="${name}"]`).first();
    const tag = await el.evaluate((e) => e.tagName);
    if (tag === 'SELECT') {
        await el.evaluate((s: HTMLSelectElement, v) => {
            const options = [...s.options].filter((o) => o.value !== '');
            const o = typeof v === 'number' ? options[v] : options.find((x) => x.text.includes(String(v)) || x.value === v);
            s.value = (o || options[0]).value;
            s.dispatchEvent(new Event('change', { bubbles: true }));
        }, value);
    } else {
        await el.fill(String(value));
    }
}

export const saveAndClose = (page: P) => page.locator('[data-form-save] button[value=exit]').click();

/** Fills what is still empty and required (the test only cares about the title): a value fit for the type of the field. */
export async function fillRequired(page: P) {
    await page.locator('main [required]').evaluateAll((els) => {
        for (const e of els as (HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement)[]) {
            if (e.value) continue;
            if (e instanceof HTMLSelectElement) {
                const o = [...e.options].find((x) => x.value !== '');
                if (o) { e.value = o.value; e.dispatchEvent(new Event('change', { bubbles: true })); }
                continue;
            }
            const t = (e as HTMLInputElement).type;
            e.value = t === 'email' ? 'e2e@example.com' : t === 'url' ? 'https://example.com' : t === 'number' ? '1' : t === 'tel' ? '+10000000000' : 'e2e';
            e.dispatchEvent(new Event('input', { bubbles: true }));
        }
    });
}
