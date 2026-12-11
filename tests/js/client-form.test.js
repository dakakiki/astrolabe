import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const page = read('js/pages/clients/ClientFormPage.vue');
const css = read('css/components.css');

// The class attribute of the <section> whose card head shows this title key.
function sectionClass(titleKey) {
    const head = page.indexOf(`<h2>{{ t('${titleKey}') }}</h2>`);
    const start = page.lastIndexOf('<section', head);
    return /class="([^"]*)"/.exec(page.slice(start, head))?.[1] ?? '';
}

describe('the client form on a laptop', () => {
    it('puts Practice in a side column next to Person and Birth data', () => {
        const form = /<form\s+v-if="loaded"\s+class="([^"]*)"/.exec(page)?.[1] ?? '';

        expect(form).toMatch(/lg:grid-cols-\[minmax\(0,1fr\)_320px\]/);
        expect(form).toMatch(/lg:max-w-\[1200px\]/);
        // A phone and a tablet keep one column, as before.
        expect(form.split(/\s+/)).toContain('max-w-4xl');

        expect(sectionClass('clients.form.person')).toMatch(/lg:col-start-1/);
        expect(sectionClass('clients.birth.title')).toMatch(/lg:col-start-1/);
        expect(sectionClass('clients.form.practice')).toMatch(/lg:col-start-2 lg:row-span-2 lg:row-start-1/);
    });

    it('keeps the tab order Person, Birth data, Practice', () => {
        const person = page.indexOf("t('clients.form.person')");
        const birth = page.indexOf("t('clients.birth.title')");
        const practice = page.indexOf("t('clients.form.practice')");

        expect(person).toBeLessThan(birth);
        expect(birth).toBeLessThan(practice);
    });

    it('lists the methods one under another in the narrow column', () => {
        expect(page).toMatch(/<ul class="grid gap-x-6 gap-y-1 sm:grid-cols-2 lg:grid-cols-1">/);
    });

    it('keeps Cancel and Save at the bottom of the window', () => {
        expect(page).toMatch(/<div class="form-actions form-actions-sticky lg:col-span-2">/);

        const sticky = /\.form-actions-sticky \{([^}]*)\}/.exec(css)?.[1] ?? '';
        expect(sticky).toMatch(/position:\s*sticky/);
        expect(sticky).toMatch(/bottom:\s*0/);
        expect(sticky).toMatch(/background:\s*var\(--canvas\)/);
    });
});
