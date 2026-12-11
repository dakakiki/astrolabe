import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const form = read('js/pages/services/ServiceFormPage.vue');

describe('the service form on a laptop', () => {
    it('is as wide as the other forms', () => {
        expect(form).toMatch(/<div v-else-if="loaded" class="max-w-4xl space-y-4">/);
    });

    it('keeps Cancel and Save at the bottom of the window, outside the card, as on the client form', () => {
        expect(form).toMatch(/<form class="space-y-4" novalidate @submit\.prevent="save">\s*<section class="card">/);
        expect(form).toMatch(/<\/section>\s*(<!--[^>]*-->\s*)?<div class="form-actions form-actions-sticky">/);
        expect(form).not.toMatch(/form-actions mt-5/);
    });
});
