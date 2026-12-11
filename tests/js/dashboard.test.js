import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const page = read('js/pages/DashboardPage.vue');
const css = read('css/components.css');

// The rules of one `@media (min-width: …)` block of components.css, by its width.
function mediaBlocks(width) {
    const blocks = [];
    const opening = `@media (min-width: ${width}) {`;
    let at = css.indexOf(opening);

    while (at !== -1) {
        let depth = 0;
        let end = at + opening.length - 1;
        for (; end < css.length; end++) {
            if (css[end] === '{') depth++;
            if (css[end] === '}' && --depth === 0) break;
        }
        blocks.push(css.slice(at, end + 1));
        at = css.indexOf(opening, end);
    }

    return blocks.join('\n');
}

// The declarations of a selector inside some CSS, without its nested blocks.
function rule(source, selector) {
    const escaped = selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    return new RegExp(`(?:^|\\n)\\s*${escaped}\\s*\\{([^}]*)\\}`).exec(source)?.[1] ?? '';
}

describe('the dashboard on a laptop', () => {
    it('shows its six figures in the strip, not as tiles of their own', () => {
        const strip = /<div class="([^"]*)">\s*<RouterLink\s+v-for="stat in stats"/.exec(page)?.[1] ?? '';

        expect(strip.split(/\s+/)).toContain('stat-strip');
        // The old tile grid that put the six figures in one row only from 1536px is gone.
        expect(page).not.toMatch(/2xl:grid-cols-6/);
    });

    it('keeps tiles on a phone and a tablet, and one row of six from 1024px', () => {
        expect(rule(css, '.stat-strip')).toMatch(/grid-template-columns:\s*repeat\(2, minmax\(0, 1fr\)\)/);
        expect(rule(mediaBlocks('48rem'), '.stat-strip')).toMatch(/repeat\(3, minmax\(0, 1fr\)\)/);

        const laptop = mediaBlocks('64rem');
        // Columns as wide as their words, so a long label keeps one line at 1280px.
        expect(rule(laptop, '.stat-strip')).toMatch(/grid-template-columns:\s*repeat\(6, auto\)/);
        expect(rule(laptop, '.stat-strip')).toMatch(/border:\s*1px solid var\(--line\)/);
        // Inside the strip the figures lose their own card and are set apart by a thin line.
        expect(rule(laptop, '.stat-strip > .stat')).toMatch(/border:\s*0/);
        expect(rule(laptop, '.stat-strip > .stat + .stat')).toMatch(/border-left:\s*1px solid var\(--line-soft\)/);
    });

    it('gives the side column 300px on a laptop and 340px from 1536px', () => {
        expect(page).toMatch(/lg:grid-cols-\[minmax\(0,1fr\)_300px\]/);
        expect(page).toMatch(/2xl:grid-cols-\[minmax\(0,1fr\)_340px\]/);
        expect(page).not.toMatch(/_368px\]/);
    });
});
