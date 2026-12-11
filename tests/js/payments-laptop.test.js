import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

import messages from '@/i18n/locales/en.json';
import routes from '@/router/routes';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const list = read('js/pages/payments/PaymentsPage.vue');
const page = read('js/pages/payments/PaymentFormPage.vue');
const form = read('js/components/PaymentForm.vue');

const lookup = (key) => key.split('.').reduce((node, part) => node?.[part], messages);

describe('payments on a laptop', () => {
    it('records and edits a payment on a page of its own, not beside the list', () => {
        const names = routes.map((route) => route.name);
        expect(names).toContain('payments.create');
        expect(names).toContain('payments.edit');
        expect(routes.find((route) => route.name === 'payments.create').path).toBe('/payments/new');
        expect(routes.find((route) => route.name === 'payments.edit').path).toBe('/payments/:id(\\d+)/edit');

        expect(list).not.toMatch(/<PaymentForm/);
        expect(list).not.toMatch(/openForm/);
        expect(list).toMatch(/name: 'payments\.create', query: clientId \? \{ client: clientId \} : \{\}/);
        expect(list).toMatch(/name: 'payments\.create', query: \{ consultation: consultation\.id \}/);
        expect(list).toMatch(/router\.push\(\{ name: 'payments\.edit', params: \{ id: \$event\.id \} \}\)/);
    });

    it('says on the page whom and what the payment is for, and goes back to the list as it was', () => {
        expect(page).toMatch(/<div v-if="about" class="sub">\{\{ about \}\}<\/div>/);
        expect(page).toMatch(/\[c\.client\?\.full_name, title, date\]\.filter\(Boolean\)\.join\(' · '\)/);
        expect(page).toMatch(/window\.history\.state\?\.back\?\.startsWith\('\/payments'\)/);
        expect(page).toMatch(/<div v-else-if="loaded" class="max-w-2xl">/);
        expect(page).toMatch(/closable\s+page\s+@saved="back"\s+@cancel="back"/);
    });

    it('keeps Cancel and Save at the bottom of the window on that page, under the card', () => {
        expect(form).toMatch(/page: \{ type: Boolean, default: false \}/);
        expect(form).toMatch(/<div v-if="!compact && !page" class="card-head">/);
        expect(form).toMatch(/:class="page \? 'card card-body' : compact \? '' : 'card-body pb-0!'"/);
        expect(form).toMatch(
            /class="form-actions" :class="\{ 'form-actions-sticky': page, 'px-4 pb-4': !compact && !page \}"/,
        );
    });

    it('shows its figures in one strip, as the dashboard, the outstanding one opening the waiting list', () => {
        expect(list).toMatch(/<div class="stat-strip stat-strip-4 mb-4">/);
        expect(list).toMatch(/<AppIcon name="open" class="stat-go" \/>/);
        expect(list).toMatch(/v-tip="t\('tips\.payments\.outstanding'\)"/);
        expect(lookup('tips.payments.outstanding')).toBe('Open the consultations waiting for payment');
    });

    it('keeps the filters to one row, their names for screen readers, as on the clients list', () => {
        expect(list).toMatch(/class="filters flex flex-wrap items-center gap-2 border-b border-line-soft p-3"/);
        for (const key of ['period', 'method', 'kind', 'search']) {
            expect(list).toContain(`<span class="sr-only">{{ t('payments.filters.${key}') }}</span>`);
        }
        expect(list).not.toMatch(/h-9/);
    });
});
