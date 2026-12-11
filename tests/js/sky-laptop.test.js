import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

import messages from '@/i18n/locales/en.json';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const page = read('js/pages/sky/SkyCalendarPage.vue');
const css = read('css/components.css');

const lookup = (key) => key.split('.').reduce((node, part) => node?.[part], messages);

describe('the sky calendar on a laptop', () => {
    it('has two tabs, kept in ?tab=, events by default', () => {
        expect(page).toMatch(/const TABS = \['events', 'positions'\];/);
        expect(page).toMatch(/TABS\.includes\(route\.query\.tab\) \? route\.query\.tab : 'events'/);
        expect(page).toMatch(/<nav class="tabs" :aria-label="t\('sky\.title'\)">/);
        expect(lookup('sky.tabs.events')).toBe('Events');
        expect(lookup('sky.tabs.positions')).toBe('Positions');
    });

    it('shows the wheel and the positions side by side, the wheel kept in view, as on a client chart', () => {
        expect(page).toMatch(/v-else-if="positions" class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2"/);
        expect(page).toMatch(/<section class="card chart-side">/);
        expect(page).toMatch(/<div class="wheel-wrap is-side">/);
        expect(page).toMatch(/<section class="card lg:col-start-2 lg:row-start-1">/);
        expect(lookup('sky.skyTitle')).toBe('The sky');
    });

    it('lets the wheel and the table point at the same body', () => {
        const pointing = page.match(/@point="pointed = \$event"/g) ?? [];
        // The wheel and the table on the tab, the wheel and the table in the enlarged view.
        expect(pointing.length).toBe(4);
        expect(page).toMatch(/:pointed="pointed"/);
        expect(page).toMatch(/:focus="pointed"/);
    });

    it('opens the sky enlarged, with its positions beside it', () => {
        expect(page).toMatch(/class="icon-btn wheel-enlarge"/);
        expect(page).toMatch(/<ChartZoomDialog\s+v-if="positions"\s+ref="zoom"/);
    });

    it('keeps the retrograde passes beside the events, in view while the list scrolls', () => {
        expect(page).toMatch(/:class="\{ 'lg:grid-cols-\[minmax\(0,1fr\)_340px\]': showArcs \}"/);
        expect(page).toMatch(/<div v-if="showArcs" class="sky-side grid min-w-0 grid-cols-1 gap-4">/);
        expect(page).toMatch(
            /const showArcs = computed\(\(\) => !state\.value\.type \|\| state\.value\.type === 'aspect'\);/,
        );
        expect(css).toMatch(
            /\.sky-side \{\s*position: sticky;\s*top: 72px;\s*max-height: calc\(100vh - 88px\);\s*overflow-y: auto;/,
        );
    });

    it('keeps the toolbar to one low row, the event filters on the events tab only', () => {
        expect(page.match(/class="input h-8! w-auto! py-0! text-xs!"/g)?.length).toBe(5);
        expect(page).not.toMatch(/h-9/);
        expect(page.match(/<label v-if="tab === 'events'">/g)?.length).toBe(2);
        expect(page).toMatch(/<label v-if="tab === 'events' && showArcs">/);
        expect(page).toMatch(/<span class="sr-only">\{\{ t\('sky\.from'\) \}\}<\/span>/);
    });
});
