import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const panel = read('js/components/SynastryPanel.vue');
const zoom = read('js/components/ChartZoomDialog.vue');

describe('the synastry tab on a laptop', () => {
    it('puts the tables in a column beside the wheel from 1280px, once there is something to show', () => {
        expect(panel).toMatch(
            /:class="ready \? 'grid grid-cols-1 gap-4 xl:grid-cols-\[minmax\(0,1fr\)_minmax\(0,32rem\)\]' : 'space-y-4'"/,
        );
        expect(panel).toMatch(/<section v-else class="card" :class="\{ 'wheel-column': ready \}">/);
        expect(panel).toMatch(
            /<!-- Beside the wheel: the open view's tables[^>]*-->\s*<div v-if="ready" class="space-y-4">/,
        );
    });

    it('keeps the wheel and its legend in sight while the tables scroll', () => {
        expect(panel).toMatch(/<div class="wheel-stick space-y-4">\s*<div class="wheel-wrap"/);
    });

    it('keeps the choice of person, the view switch and the PDF on one row of the card head', () => {
        expect(panel).toMatch(/<span class="right flex min-w-0 items-center gap-2">/);
        expect(panel).toMatch(/class="input h-8! w-auto! max-w-64 min-w-0 py-0! text-xs!"/);
    });

    it('says "Calculating…" over the wheel while another person or view loads', () => {
        expect(panel).toMatch(/<WheelBusy :busy="busy" :label="t\('synastry\.loading'\)" \/>/);
    });
});

describe('the enlarged synastry wheel', () => {
    it('opens from the icon button in the wheel corner', () => {
        const button = panel.slice(
            panel.indexOf('class="icon-btn wheel-enlarge"') - 60,
            panel.indexOf('</button>', panel.indexOf('wheel-enlarge')),
        );
        expect(button).toMatch(/:aria-label="t\('chart\.zoom\.open'\)"/);
        expect(button).toMatch(/v-tip="t\('tips\.chartZoom\.open'\)"/);
        expect(button).toMatch(/@click="zoom\.open\(\)"/);
        expect(button).toMatch(/<AppIcon name="enlarge" \/>/);
    });

    it("names the view, with the pair under it, and lists the open view's tables beside the wheel", () => {
        expect(panel).toMatch(
            /<ChartZoomDialog v-if="ready" ref="zoom" :title="t\(`synastry\.views\.\$\{view\}`\)" :subtitle="pair">/,
        );
        const dialog = panel.slice(panel.indexOf('<ChartZoomDialog'), panel.indexOf('</ChartZoomDialog>'));
        expect(dialog).toMatch(/<template #side>/);
        expect(dialog.match(/<h3>/g)?.length).toBeGreaterThanOrEqual(2);
    });

    it('writes the second line in the text font, not the figures font', () => {
        const subtitle = zoom.slice(
            zoom.indexOf('<p v-if="subtitle"'),
            zoom.indexOf('</p>', zoom.indexOf('<p v-if="subtitle"')),
        );
        expect(subtitle).not.toMatch(/font-mono/);
    });
});
