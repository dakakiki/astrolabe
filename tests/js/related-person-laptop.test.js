import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

import messages from '@/i18n/locales/en.json';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const page = read('js/pages/related/RelatedPersonPage.vue');
const form = read('js/pages/related/RelatedPersonFormPage.vue');

const lookup = (key) => key.split('.').reduce((node, part) => node?.[part], messages);

describe('the related person on a laptop', () => {
    it('opens on an Overview tab, then the chart and the transits, as the client profile', () => {
        expect(page).toMatch(/const TABS = \['overview', 'chart', 'transits'\];/);
        expect(page).toMatch(/TABS\.includes\(route\.query\.tab\) \? route\.query\.tab : 'overview'/);
    });

    it('puts the contact and what can be done with the person in a side column of the Overview', () => {
        const overview = page.slice(
            page.indexOf('v-if="tab === \'overview\'"'),
            page.indexOf('<!-- Birth data and chart'),
        );
        expect(overview).toMatch(/class="grid grid-cols-1 gap-4 lg:grid-cols-\[minmax\(0,1fr\)_340px\]"/);
        expect(overview).toMatch(/<BirthDetailsCard/);
        expect(overview).toMatch(/t\('related\.person\.contact'\)/);
        // Deleting is red and in the managing card, never in the page head.
        expect(overview).toMatch(/class="btn btn-sm btn-danger"/);
        const head = page.slice(0, page.indexOf('v-for="name in TABS"'));
        expect(head).not.toMatch(/btn-danger/);
    });
});

describe('the related person form on a laptop', () => {
    it("puts a new person's relationship in a side column, as the client form", () => {
        expect(form).toMatch(
            /'lg:grid lg:max-w-\[1200px\] lg:grid-cols-\[minmax\(0,1fr\)_320px\] lg:items-start lg:gap-4 lg:space-y-0':\s*!personId/,
        );
        expect(form).toMatch(/<section v-if="!personId" class="card lg:col-start-2 lg:row-span-2 lg:row-start-1">/);
        expect(form).toMatch(/t\('related\.form\.relationshipTitle'\)/);
        expect(lookup('related.form.relationshipTitle')).toBe('Relationship');
    });

    it('keeps Cancel and Save at the bottom of the window, Cancel on the left', () => {
        expect(form).toMatch(
            /<div class="form-actions form-actions-sticky" :class="\{ 'lg:col-span-2': !personId \}">\s*<RouterLink[^>]*class="btn btn-ghost form-cancel"/,
        );
    });
});
