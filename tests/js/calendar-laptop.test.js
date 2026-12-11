import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

import messages from '@/i18n/locales/en.json';
import { monthShown } from '@/lib/calendar';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const page = read('js/pages/calendar/CalendarPage.vue');
const grid = read('js/components/calendar/CalendarGrid.vue');
const month = read('js/components/calendar/CalendarMonth.vue');
const detail = read('js/components/calendar/AppointmentDetail.vue');
const css = read('css/components.css');

const lookup = (key) => key.split('.').reduce((node, part) => node?.[part], messages);

describe('the calendar on a laptop', () => {
    it('measures the height left under the toolbar, from 1024px only, and again on resizing', () => {
        expect(page).toMatch(/window\.matchMedia\?\.\('\(min-width: 64rem\)'\)\.matches/);
        expect(page).toMatch(/fitHeight\.value = Math\.max\(320, Math\.round\(window\.innerHeight - top - 26\)\);/);
        expect(page).toMatch(/window\.addEventListener\('resize', measureFit\)/);
        expect(page).toMatch(/onBeforeUnmount\(\(\) => window\.removeEventListener\('resize', measureFit\)\)/);
        expect(page).toMatch(/:style="fit \? \{ '--cal-fit': fit \} : undefined"/);
    });

    it('scrolls the day and week hours inside the grid, under the day names', () => {
        expect(grid).toMatch(/<div ref="scroller" class="cal-scroll cal-fit">/);
        expect(css).toMatch(/\.cal-fit \{\s*max-height: calc\(var\(--cal-fit, 100vh\) - 2px\);\s*overflow-y: auto;/);
        expect(css).toMatch(/\.cal-fit \.cal-head \{\s*position: sticky;\s*top: 0;/);
    });

    it('opens the hours an hour before now this week, else half an hour before the first appointment', () => {
        expect(grid).toMatch(/props\.days\.includes\(props\.today\)\) minutes = props\.nowMinutes - 60;/);
        expect(grid).toMatch(/minutes = firstStart\.value - 30;/);
        expect(grid).toMatch(/\{ immediate: true, flush: 'post' \}/);
    });

    it('lets the seven days share the width beside an open appointment instead of scrolling sideways', () => {
        expect(css).toMatch(
            /@media \(min-width: 64rem\) \{[\s\S]*?\.cal-head,\s*\.cal-grid \{\s*grid-template-columns: 56px repeat\(var\(--cal-days, 7\), minmax\(0, 1fr\)\);/,
        );
    });

    it('keeps the toolbar on one line at 1280px with smaller date and filter fields', () => {
        expect(page.match(/class="input h-8! w-auto! max-w-full py-0! text-xs!"/g)).toHaveLength(4);
    });
});

describe('the month on a laptop', () => {
    it('lets the six weeks share the calendar height', () => {
        expect(page).toMatch(/:fit="fitHeight"/);
        expect(month).toMatch(/<div class="cal" :class="\{ 'cal-month-fit': fit \}">/);
        expect(css).toMatch(/\.cal-month-fit \{\s*height: var\(--cal-fit, auto\);/);
        expect(css).toMatch(/grid-template-rows: repeat\(6, minmax\(0, 1fr\)\);/);
    });

    it('shows as many appointments a day as its row has room for, at least one, at most three', () => {
        expect(monthShown(null)).toBe(3);
        expect(monthShown(400)).toBe(2); // 1366 × 650
        expect(monthShown(349)).toBe(1); // 1280 × 600
        expect(monthShown(655)).toBe(3); // 1920 × 1080
        expect(monthShown(320)).toBe(1);
        expect(month).toMatch(/const shown = computed\(\(\) => monthShown\(props\.fit\)\);/);
    });

    it('puts "+N more" beside the day number, opening the day', () => {
        expect(month).toMatch(
            /<div class="cal-day-top">\s*<button type="button" class="day-num"[\s\S]*?class="cal-more"\s*@click="emit\('open-day', day\)"/,
        );
    });
});

describe('the side panel on a laptop', () => {
    it('is as tall as the calendar, scrolling inside, its head on top and the form buttons at the bottom', () => {
        expect(page).toMatch(/class="cal-panel order-first min-w-0 lg:order-last"/);
        expect(css).toMatch(/\.cal-panel > \.card \{\s*max-height: var\(--cal-fit, none\);\s*overflow-y: auto;/);
        expect(css).toMatch(/\.cal-panel > \.card > \.card-head \{\s*position: sticky;\s*top: 0;/);
        expect(css).toMatch(
            /\.cal-panel > form\.card > \.card-body > \.form-actions \{\s*position: sticky;\s*bottom: 0;/,
        );
    });

    it("opens the client's chart large, over the calendar, not in the panel", () => {
        expect(detail).toMatch(/<NatalChartZoom v-if="chart" ref="chartZoom"/);
        expect(detail).not.toMatch(/<NatalChart\b/);
        expect(detail).toMatch(/aria-haspopup="dialog"/);
        // Not disabled while it loads: the dialog hands focus back to the button on closing.
        const button = detail.slice(
            detail.indexOf('aria-haspopup="dialog"') - 120,
            detail.indexOf('@click="showChart"'),
        );
        expect(button).not.toMatch(/:disabled/);
        expect(detail).toMatch(/if \(chartState\.value === 'loading'\) return;/);
        expect(lookup('appointments.detail.hideChart')).toBeUndefined();
        expect(lookup('tips.appointments.detail.showChart')).toBeTruthy();
    });
});
