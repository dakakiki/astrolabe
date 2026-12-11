import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

import messages from '@/i18n/locales/en.json';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const page = read('js/pages/clients/ClientPage.vue');
const dashboard = read('js/pages/DashboardPage.vue');
const css = read('css/components.css');

const overview = page.slice(page.indexOf('<!-- Overview'), page.indexOf('<!-- Birth data and chart -->'));
const lookup = (key) => key.split('.').reduce((node, part) => node?.[part], messages);

describe('the client profile overview on a laptop', () => {
    it('shows four figures in a strip under the tabs, without the old Summary card', () => {
        expect(overview).toMatch(/<div class="stat-strip stat-strip-4 mb-4">/);
        expect(overview.indexOf('stat-strip')).toBeLessThan(overview.indexOf('<ClientTimeline'));
        expect(page).not.toMatch(/clients\.profile\.summary/);

        const figures = page.slice(
            page.indexOf('const figures = computed'),
            page.indexOf('async function toggleArchive'),
        );
        expect([...figures.matchAll(/key: t\('([^']+)'\)/g)].map((match) => match[1])).toEqual([
            'clients.profile.consultations',
            'clients.profile.paid',
            'clients.profile.outstanding',
            'clients.profile.lastActivity',
        ]);
        // Last activity opens nothing, so it is a plain figure.
        expect(figures).toMatch(/lastActivity[\s\S]*to: null/);
    });

    it('lays the strip out two by two on a phone and in one row from a tablet', () => {
        expect(css).toMatch(
            /@media \(min-width: 48rem\) \{\s*\.stat-strip\.stat-strip-4 \{\s*grid-template-columns: repeat\(4, minmax\(0, 1fr\)\);/,
        );
    });

    it('leads the side column with what matters before a session', () => {
        const order = [
            "t('clients.profile.notes')",
            "t('clients.profile.openTasks')",
            "t('clients.profile.contact')",
            '<ClientPortalCard',
            "t('clients.manage.title')",
        ].map((marker) => overview.indexOf(marker));

        expect(order.every((at) => at > -1)).toBe(true);
        expect([...order].sort((a, b) => a - b)).toEqual(order);
    });
});

describe('a figure that opens something says so', () => {
    it('gives every linked figure an arrow and a tooltip, on the profile and the dashboard', () => {
        expect(overview).toMatch(
            /<RouterLink v-if="figure\.to"[^>]*v-tip="figure\.tip"[^>]*>\s*<AppIcon name="open" class="stat-go" \/>/,
        );
        expect(dashboard).toMatch(
            /<RouterLink v-for="stat in stats"[^>]*v-tip="stat\.tip"[^>]*>\s*<AppIcon name="open" class="stat-go" \/>/,
        );
    });

    it('words every tooltip', () => {
        const keys = [...`${page}\n${dashboard}`.matchAll(/tip: t\('([^']+)'\)/g)].map((match) => match[1]);

        expect(keys).toHaveLength(9);
        expect(keys.filter((key) => typeof lookup(key) !== 'string')).toEqual([]);
    });

    it('lets only a linked figure react to the pointer', () => {
        expect(css).toMatch(/\.stat-strip > a\.stat:hover \{\s*background: var\(--brand-050\);/);
        expect(css).toMatch(/\.stat-strip > a\.stat:hover \.k,/);
        expect(css).not.toMatch(/\.stat-strip > \.stat:hover/);
    });
});
