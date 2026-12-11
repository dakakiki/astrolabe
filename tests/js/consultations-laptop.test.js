import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

import messages from '@/i18n/locales/en.json';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const table = read('js/components/ConsultationsTable.vue');
const page = read('js/pages/consultations/ConsultationPage.vue');
const notes = read('js/components/NotesPanel.vue');
const tasks = read('js/components/TasksPanel.vue');
const files = read('js/components/AttachmentsPanel.vue');

const lookup = (key) => key.split('.').reduce((node, part) => node?.[part], messages);

describe('the consultations list on a laptop', () => {
    it('shows a consultation in two short lines: its title, then duration, service and topics', () => {
        expect(table).toMatch(/const details = \(consultation\) =>/);
        expect(table).toMatch(/\.join\(' · '\);/);
        expect(table).toMatch(/<td class="w-full max-w-0 min-w-48">/);
        expect(table).toMatch(/<div v-if="details\(consultation\)" class="truncate text-xs text-ink-3">/);
    });

    it('cuts a long client name short instead of widening the table', () => {
        expect(table).toMatch(/class="nm block max-w-40 min-w-0 truncate hover:underline"/);
    });

    it('shows the first method and "+N" for the rest, all of them for a screen reader', () => {
        expect(table).toMatch(/<td class="whitespace-nowrap">\s*<template v-if="consultation\.methods\?\.length">/);
        expect(table).toMatch(/<span class="sr-only">\{\{ methodsOf\(consultation\)\.join\(', '\) \}\}<\/span>/);
        expect(table).toMatch(/class="method-pill max-w-40 truncate align-middle" aria-hidden="true"/);
        expect(table).toMatch(/v-tip="methodsOf\(consultation\)\.slice\(1\)\.join\(', '\)"/);
        expect(table).toMatch(/\+\{\{ consultation\.methods\.length - 1 \}\}/);
    });
});

describe('a consultation on a laptop', () => {
    it('keeps the details as wide as the other forms, deleting under them, red', () => {
        expect(page).toMatch(/<div v-show="tab === 'details'" class="max-w-4xl space-y-4">/);
        const details = page.slice(
            page.indexOf('v-show="tab === \'details\'"'),
            page.indexOf('v-if="tab === \'chart\'"'),
        );
        expect(details.indexOf('btn-danger')).toBeGreaterThan(details.indexOf('</form>'));
        // No column beside the form any more.
        expect(page).not.toMatch(/lg:grid-cols-\[minmax\(0,1fr\)_380px\]/);
    });

    it('keeps Cancel and Save at the bottom of the window, Cancel back to where the user came from', () => {
        expect(page).toMatch(
            /<div class="form-actions form-actions-sticky">\s*<RouterLink\s+:to="cancelTo"\s+class="btn btn-ghost form-cancel"\s+v-tip="t\('tips\.consultations\.form\.cancel'\)"/,
        );
        expect(page).toMatch(/query: \{ tab: 'consultations' \}/);
        expect(page).toMatch(/: \{ name: 'consultations\.index' \}/);
        expect(lookup('consultations.form.cancel')).toBe('Cancel');
        expect(lookup('tips.consultations.form.cancel')).toBeTruthy();
    });

    it('lays notes and follow-ups out as on the client: the list, and the form beside it', () => {
        expect(notes).toMatch(/<div class="grid grid-cols-1 gap-4 lg:grid-cols-\[minmax\(0,1fr\)_380px\]">/);
        expect(notes).not.toMatch(/compact/);
        expect(tasks).toMatch(
            /<div v-if="compact" class="grid grid-cols-1 items-start gap-4 lg:grid-cols-\[minmax\(0,1fr\)_380px\]">/,
        );
    });

    it('keeps the billing card and the link form no wider than a form', () => {
        expect(page).toMatch(/<BillingCard[^>]*class="max-w-4xl"/);
        expect(files).toMatch(/class="mt-3 flex max-w-4xl flex-wrap items-start gap-2"/);
        expect(lookup('billing.feeHint')).toBe('The fee is set on the Details tab.');
    });
});
