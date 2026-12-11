import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

import messages from '@/i18n/locales/en.json';
import { icons } from '@/lib/icons';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const natal = read('js/components/NatalChart.vue');
const zoom = read('js/components/ChartZoomDialog.vue');
const profile = read('js/pages/clients/ClientPage.vue');
const related = read('js/pages/related/RelatedPersonPage.vue');
const tooltip = read('js/lib/tooltip.js');
const css = read('css/components.css');

const lookup = (key) => key.split('.').reduce((node, part) => node?.[part], messages);
const chartTab = profile.slice(profile.indexOf('<!-- Birth data and chart'), profile.indexOf('<!-- Transits'));

describe('the birth data and chart tab on a laptop', () => {
    it('puts the wheel beside the birth data and the tables on the client profile and a related person', () => {
        expect(chartTab).toMatch(/<NatalChart[^>]*\bsplit\b/);
        expect(chartTab).toMatch(/<template #lead>\s*<BirthDetailsCard/);
        // Without a chart yet, the birth data still shows on its own.
        expect(chartTab).toMatch(/<template v-else>\s*<BirthDetailsCard/);
        // A related person's chart tab is laid out the same way.
        expect(related).toMatch(/<NatalChart[^>]*\bsplit\b/);
        expect(related).toMatch(/<template #lead>\s*<BirthDetailsCard/);
        expect(related).toMatch(/<template v-else>\s*<BirthDetailsCard/);
    });

    it('lays the split chart out in two columns from 1024px, birth data first on a phone', () => {
        expect(natal).toMatch(/split: \{ type: Boolean, default: false \}/);
        expect(natal).toMatch(/split \? 'grid grid-cols-1 items-start gap-4 lg:grid-cols-2' : 'space-y-4'/);
        expect(natal).toMatch(
            /<div v-if="split" class="space-y-4 lg:col-start-2 lg:row-start-1">\s*<slot name="lead" \/>/,
        );
        expect(natal).toMatch(/'chart-side': split/);
        expect(natal).toMatch(/'space-y-4 lg:col-start-2 lg:row-start-2'/);
    });

    it('keeps the wheel on screen beside the tables, sized to the window height', () => {
        expect(css).toMatch(
            /\.chart-side \{\s*grid-column: 1;\s*grid-row: 1 \/ span 2;\s*align-self: start;\s*position: sticky;\s*top: 64px;/,
        );
        expect(css).toMatch(
            /\.wheel-wrap\.is-side \.wheel \{\s*max-width: min\(600px, max\(340px, calc\(100vh - 210px\)\)\);/,
        );
    });

    it('moves what produced the chart under the tables, so the wheel card fits the screen', () => {
        expect(natal).toMatch(/<div v-if="!split" class="engine-note"/);
        expect(natal).toMatch(/<div v-if="split" class="engine-note border-t-0! px-0!">/);
        expect(natal).toMatch(/const engineNote = computed/);
    });
});

describe('the enlarged wheel', () => {
    it('opens from an icon button with a label and a tooltip in the wheel corner', () => {
        const button = natal.slice(natal.indexOf('class="icon-btn wheel-enlarge"') - 60, natal.indexOf('</button>'));
        expect(button).toMatch(/:aria-label="t\('chart\.zoom\.open'\)"/);
        expect(button).toMatch(/v-tip="t\('tips\.chartZoom\.open'\)"/);
        expect(button).toMatch(/@click="zoom\.open\(\)"/);
        expect(button).toMatch(/<AppIcon name="enlarge" \/>/);
        expect(css).toMatch(/\.wheel-enlarge \{\s*position: absolute;\s*top: 0;\s*right: 0;/);
    });

    it('shows the same wheel, its legend and all its tables, pointing at each other', () => {
        // One component for the chart's enlarge button and the appointment detail's "Show chart".
        expect(natal).toMatch(/<NatalChartZoom ref="zoom" v-model:pointed="pointed" :chart="chart" :name="name" \/>/);
        const zoomed = read('js/components/NatalChartZoom.vue');
        expect(zoomed).toMatch(/const pointed = defineModel\('pointed', \{ default: null \}\);/);
        const dialog = zoomed.slice(zoomed.indexOf('<ChartZoomDialog'), zoomed.indexOf('</ChartZoomDialog>'));
        expect(dialog).toMatch(
            /<ChartWheel :chart="chart" :name="name" :focus="pointed" @point="pointed = \$event" \/>/,
        );
        expect(dialog).toMatch(/<template v-if="legend\.length" #legend>/);

        // Positions, cusps and aspects one under the other, each a section with its heading.
        const side = dialog.slice(dialog.indexOf('<template #side>'));
        const tables = ['<PositionsTable', '<HouseCuspsTable', '<AspectsTable'].map((tag) => side.indexOf(tag));
        expect(tables.every((at) => at > 0)).toBe(true);
        expect([...tables].sort((a, b) => a - b)).toEqual(tables);
        expect(side.match(/<section/g)).toHaveLength(3);
        expect(side.match(/<h3>/g)).toHaveLength(3);
        expect(side.match(/:pointed="pointed"\s*@point="pointed = \$event"/g)).toHaveLength(3);
    });

    it('is a modal dialog that hands focus back and can go full screen', () => {
        expect(zoom).toMatch(/dialog\.value\.showModal\(\)/);
        expect(zoom).toMatch(/@close="closed"/);
        expect(zoom).toMatch(/opener\?\.focus\?\.\(\)/);
        expect(zoom).toMatch(/stage\.value\?\.requestFullscreen/);
        expect(zoom).toMatch(/document\.exitFullscreen\(\)/);
        // The stage takes focus on opening, so no button's tooltip pops up at once.
        expect(zoom).toMatch(/class="chart-zoom-stage"[\s\S]*tabindex="-1"\s*autofocus/);
        // Its content renders only while open, so the page does not draw a second wheel.
        expect(zoom).toMatch(/<div\s+v-if="isOpen"\s+ref="stage"/);
    });

    it('gives every button an icon, words and a tooltip', () => {
        const buttons = [...zoom.matchAll(/<button[\s\S]*?<\/button>/g)].map((match) => match[0]);
        expect(buttons).toHaveLength(2);
        for (const button of buttons) {
            expect(button).toMatch(/<AppIcon/);
            expect(button).toMatch(/v-tip=/);
            expect(button).toMatch(/\{\{ /);
        }
        for (const name of ['enlarge', 'fullScreen', 'exitFullScreen', 'close']) {
            expect(icons[name]).toBeTruthy();
        }
    });

    it('has words for its title, buttons and tooltips', () => {
        for (const key of ['open', 'title', 'fullScreen', 'exitFullScreen', 'close']) {
            expect(lookup(`chart.zoom.${key}`)).toBeTruthy();
        }
        for (const key of ['open', 'fullScreen', 'exitFullScreen', 'close']) {
            expect(lookup(`tips.chartZoom.${key}`)).toBeTruthy();
        }
        expect(lookup('chart.zoom.title')).toContain('{name}');
    });

    it('puts the tables beside the wheel on a wide screen and below it on a narrow one', () => {
        expect(css).toMatch(
            /@media \(min-width: 64rem\) and \(min-aspect-ratio: 4\/3\) \{\s*\.chart-zoom-stage \{\s*grid-template-rows: auto minmax\(0, 1fr\);\s*grid-template-areas:\s*'wheel actions'\s*'wheel side';/,
        );
        expect(css).toMatch(/grid-template-areas:\s*'title actions'\s*'wheel wheel'\s*'legend legend'\s*'side side';/);
        // Tighter rows than on the page, so a laptop shows them all.
        expect(css).toMatch(
            /\.chart-zoom-side table\.data td,\s*\.chart-zoom-side table\.data th \{\s*padding: 4px 10px;/,
        );
        // Only the tables scroll, without taking width for their scroll bar; each heading stays on top.
        expect(css).toMatch(/\.chart-zoom-side \{\s*margin-top: 16px;\s*overflow-y: auto;\s*scrollbar-gutter: stable;/);
        expect(css).toMatch(/\.chart-zoom-side h3 \{\s*position: sticky;\s*top: 0;/);
    });

    it('can show a second line under its title', () => {
        expect(zoom).toMatch(/subtitle: \{ type: String, default: '' \}/);
        expect(zoom).toMatch(/<p v-if="subtitle"/);
    });

    it('shows tooltips inside the dialog and in full screen, not behind them', () => {
        expect(tooltip).toMatch(
            /el\.closest\(':fullscreen'\) \?\? el\.closest\('dialog\[open\]'\) \?\? document\.body/,
        );
        expect(tooltip).toMatch(/if \(tip\.parentElement !== parent\) parent\.appendChild\(tip\)/);
    });
});

describe("a consultation's Chart tab", () => {
    const consultation = read('js/pages/consultations/ConsultationPage.vue');
    const card = read('js/components/ConsultationChartCard.vue');

    it('lays the attached chart out as on the client profile, the snapshot card first', () => {
        expect(consultation).toMatch(/const TABS = \['details', 'chart', 'notes', 'files', 'followUps', 'billing'\];/);
        expect(consultation).toMatch(/<NatalChart v-if="consultation\.chart"[^>]*\bsplit\b/);
        expect(consultation).toMatch(/<template #lead>\s*<ConsultationChartCard/);
        // Without a chart, the card alone offers to attach one.
        expect(consultation).toMatch(/<ConsultationChartCard\s+v-else\s+class="max-w-2xl"/);
        expect(lookup('consultations.tabs.chart')).toBe('Chart');
    });

    it('offers to replace or detach the snapshot, and the transits on that date', () => {
        expect(card).toMatch(/:disabled="busy \|\| Boolean\(lock\)"/);
        expect(card).toMatch(/@click="emit\('attach'\)"/);
        expect(card).toMatch(/@click="emit\('detach'\)"/);
        expect(card).toMatch(/<PlanLockNote v-if="lock"/);
        expect(card).toMatch(/transitsRoute\(/);
    });

    it('no longer keeps a one-column chart with a wheel stuck above its tables', () => {
        expect(natal).not.toMatch(/sticky: \{ type: Boolean/);
        expect(css).not.toMatch(/\.wheel-wrap\.is-stuck/);
    });
});
