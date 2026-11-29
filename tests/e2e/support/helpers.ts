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
