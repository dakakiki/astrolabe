import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const busy = read('js/components/WheelBusy.vue');
const natal = read('js/components/NatalChart.vue');
const transits = read('js/components/TransitsPanel.vue');
const css = read('css/components.css');

const head = (source) =>
    source.slice(
        source.indexOf('<div class="card-head'),
        source.indexOf('</div>', source.indexOf('<div class="card-head')),
    );

describe('calculating a wheel again', () => {
    it('says so over the dimmed wheel, not in the card head that would wrap', () => {
        for (const [source, label] of [
            [natal, "t('chart.switching')"],
            [transits, "t('transits.loading')"],
        ]) {
            expect(head(source)).not.toMatch(/role="status"/);
            expect(source).toMatch(/<div class="wheel-wrap" :class="\{ 'is-busy': busy/);
            expect(source).toContain(`<WheelBusy :busy="busy" :label="${label}" />`);
        }
    });

    it('keeps a live region for screen readers and hides the picture from them', () => {
        expect(busy).toMatch(/<span class="sr-only" role="status">\{\{ busy \? label : '' \}\}<\/span>/);
        expect(busy).toMatch(/<div v-if="busy" class="wheel-busy" aria-hidden="true">/);
    });

    it('dims the wheel and puts the pill in its middle, without catching the mouse', () => {
        expect(css).toMatch(/\.wheel-wrap\.is-busy \.wheel \{\s*opacity: 0\.35;/);
        expect(css).toMatch(/\.wheel-busy \{\s*position: absolute;\s*inset: 0;[\s\S]*?pointer-events: none;/);
    });

    it('stops the spinner for people who ask for less motion', () => {
        expect(css).toMatch(/@media \(prefers-reduced-motion: reduce\) \{\s*\.spinner \{\s*animation: none;/);
    });
});
