import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

const page = readFileSync(new URL('../../resources/js/pages/clients/ClientsPage.vue', import.meta.url), 'utf8');

// The markup of one <td> of the client row, by what it shows first.
function cell(marker) {
    const start = page.lastIndexOf('<td', page.indexOf(marker));
    return page.slice(start, page.indexOf('</td>', start));
}

describe('the client list on a laptop', () => {
    it('keeps every row low: tighter cells and a capped client cell', () => {
        expect(page).toMatch(/<table v-if="clients.length" class="data \[&_td\]:py-2"/);
        // A long name or e-mail ends in "…" instead of widening the table past 1280px.
        expect(page).toMatch(/<div class="max-w-52 min-w-0">/);
        expect(page).toMatch(/class="nm block truncate hover:underline"/);
    });

    it('shows the birth place under the date, not after it', () => {
        const born = cell('bornDate(client)');

        expect(born).toMatch(/whitespace-nowrap/);
        expect(born).toMatch(/v-if="client.birth\?\.birth_place" class="max-w-48 truncate text-xs text-ink-3"/);
        // The old "date · place" line that wrapped on a laptop is gone.
        expect(page).not.toMatch(/function born\(/);
    });

    it('shows the default method first and "+N" for the rest, which a tooltip names', () => {
        expect(page).toMatch(/sort\(\(a, b\) => Number\(b\.is_default\) - Number\(a\.is_default\)\)/);

        const methods = cell('methodsOf(client)');
        expect(methods).toMatch(/<td class="whitespace-nowrap">/);
        expect(methods).toMatch(/methodsOf\(client\)\[0\]/);
        expect(methods).toMatch(/v-tip="methodsOf\(client\)\.slice\(1\)\.join\(', '\)"/);
        expect(methods).toMatch(/\+\{\{ client\.methods\.length - 1 \}\}/);
        // A screen reader hears every method, not "+1".
        expect(methods).toMatch(/<span class="sr-only">\{\{ methodsOf\(client\)\.join\(', '\) \}\}<\/span>/);
        expect(methods).not.toMatch(/v-for="method in client\.methods"/);
    });

    it('shows the first tag and "+N" for the others, which a tooltip names', () => {
        const tags = cell('client.tags?.length');

        expect(tags).toMatch(/<td class="whitespace-nowrap">/);
        expect(tags).toMatch(/client\.tags\[0\]/);
        expect(tags).toMatch(/v-tip="client\.tags\.slice\(1\)\.join\(', '\)"/);
        expect(tags).toMatch(/<span class="sr-only">\{\{ client\.tags\.join\(', '\) \}\}<\/span>/);
        expect(tags).not.toMatch(/v-for="tag in client\.tags"/);
    });
});
