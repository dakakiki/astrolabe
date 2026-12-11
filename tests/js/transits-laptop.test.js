import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

import messages from '@/i18n/locales/en.json';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const panel = read('js/components/TransitsPanel.vue');
const contacts = read('js/components/TransitContactsTable.vue');
const profile = read('js/pages/clients/ClientPage.vue');
const related = read('js/pages/related/RelatedPersonPage.vue');
const css = read('css/components.css');

const lookup = (key) => key.split('.').reduce((node, part) => node?.[part], messages);
const transitsTab = profile.slice(profile.indexOf('<!-- Transits -->'), profile.indexOf('<!-- Synastry'));
const dialog = panel.slice(panel.indexOf('<ChartZoomDialog'), panel.indexOf('</ChartZoomDialog>'));

describe('the transits tab on a laptop', () => {
    it('puts the wheel beside the tables on the client profile and a related person', () => {
        expect(transitsTab).toMatch(/<TransitsPanel[^>]*\bsplit\b/);
        expect(related).toMatch(/<TransitsPanel[^>]*\bsplit\b/);
        expect(panel).toMatch(/split: \{ type: Boolean, default: false \}/);
        // Only once there is something to show: loading and missing data keep one column.
        expect(panel).toMatch(/const sideBySide = computed\(\(\) => props\.split && report\.value !== null\);/);
    });

    it('gives the contacts a column of their own beside the wheel from 1280px', () => {
        // Narrower, a 36rem column would leave the wheel too small: it stands above the tables.
        expect(panel).toMatch(/'grid grid-cols-1 gap-4 xl:grid-cols-\[minmax\(0,1fr\)_minmax\(0,36rem\)\]'/);
        expect(panel).toMatch(/:class="\{ 'wheel-column': sideBySide \}"/);
        // Beside the wheel the contacts and the planets go one under the other.
        expect(panel).toMatch(/sideBySide\s*\?\s*'space-y-4'\s*:\s*'grid grid-cols-1 items-start gap-4 @4xl:/);
        // What produced them moves under the tables.
        expect(panel).toMatch(/<div v-if="report && !sideBySide" class="engine-note">/);
        expect(panel).toMatch(/<div v-if="sideBySide" class="engine-note border-t-0! px-0!">/);
    });

    it('keeps the wheel and its legend under the top bar once the card head has scrolled away', () => {
        expect(panel).toMatch(/<div class="space-y-4" :class="\{ 'wheel-stick': split \}">\s*<div class="wheel-wrap"/);
        // The same classes as synastry's wheel, from 1280px.
        expect(css).toMatch(/@media \(min-width: 80rem\) \{\s*\.wheel-column \{\s*display: flex;/);
        expect(css).toMatch(/\.wheel-column > \.card-body \{\s*flex: 1;/);
        expect(css).toMatch(/\.wheel-stick \{\s*position: sticky;\s*top: 64px;/);
        expect(css).toMatch(/\.wheel-stick \.wheel \{\s*max-width: min\(720px, max\(320px, calc\(100vh - 130px\)\)\);/);
        expect(css).not.toMatch(/transits-(side|stick)/);
        // The note on the rings goes above the wheel there, so it does not stick with it.
        expect(panel).toMatch(/<p v-if="split" class="text-xs text-ink-3">\{\{ t\('transits\.wheelNote'\) \}\}<\/p>/);
        expect(panel).toMatch(/<p v-if="!split" class="text-center text-xs text-ink-3">/);
    });
});

describe('the transit contacts table', () => {
    it('is one component for the tab and the enlarged wheel', () => {
        expect(panel.match(/<TransitContactsTable/g)).toHaveLength(2);
        expect(panel).toMatch(/<TransitContactsTable[\s\S]*?:dense="split"/);
        expect(panel).not.toMatch(/<table/);
    });

    it('shows whether a contact is applying or separating under its orb, not in a column of its own', () => {
        expect(contacts.match(/<th scope="col"/g)).toHaveLength(5);
        expect(contacts).toMatch(
            /<span class="font-mono">\{\{ formatOrb\(contact\.orb\) \}\}<\/span>\s*<span v-if="contact\.applying !== null" class="block text-xs text-ink-3">/,
        );
    });

    it('points the contact line on the wheel, with the mouse only', () => {
        expect(contacts).toMatch(/if \(event\.pointerType !== 'touch'\)/);
        expect(contacts).toMatch(/\{ line: \{ a: contact\.transit, b: contact\.natal \} \}/);
        expect(contacts).toMatch(/'is-pointed': shown\(contact\)/);
    });
});

describe('the enlarged transit wheel', () => {
    it('opens from the icon button in the wheel corner', () => {
        const button = panel.slice(
            panel.indexOf('class="icon-btn wheel-enlarge"') - 60,
            panel.indexOf('</button>', panel.indexOf('wheel-enlarge')),
        );
        expect(button).toMatch(/:aria-label="t\('chart\.zoom\.open'\)"/);
        expect(button).toMatch(/v-tip="t\('tips\.chartZoom\.open'\)"/);
        expect(button).toMatch(/<AppIcon name="enlarge" \/>/);
    });

    it('names the person and the moment, and draws the same rings and lines', () => {
        expect(dialog).toMatch(/:title="zoomTitle" :subtitle="momentShown"/);
        expect(lookup('transits.zoomTitle')).toBe('{name} · transits');
        expect(dialog).toMatch(/:outer="report\.positions"/);
        expect(dialog).toMatch(/:contacts="lines"/);
    });

    it('shows the contacts and the planets of the moment one under the other', () => {
        const side = dialog.slice(dialog.indexOf('<template #side>'));
        expect(side.indexOf('<TransitContactsTable')).toBeGreaterThan(0);
        expect(side.indexOf('<PositionsTable')).toBeGreaterThan(side.indexOf('<TransitContactsTable'));
        expect(side.match(/<h3>/g)).toHaveLength(2);
        expect(side).toMatch(/<section v-if="report\.contacts\.length">/);
    });
});
