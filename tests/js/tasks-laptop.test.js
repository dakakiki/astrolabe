import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const form = read('js/components/TaskForm.vue');
const panel = read('js/components/TasksPanel.vue');
const css = read('css/components.css');

describe('tasks on a laptop', () => {
    it('keeps the task form buttons at the bottom of the window, on the card colour', () => {
        expect(form).toMatch(/<div class="form-actions form-actions-sticky">/);
        expect(css).toMatch(
            /\.card-body \.form-actions-sticky \{\s*margin: 0 -16px -16px;\s*padding: 12px 16px;\s*background: var\(--surface\);/,
        );
    });

    it('keeps the form beside the list under the top bar, not behind it', () => {
        expect(panel).toMatch(/class="scroll-mt-20 lg:sticky lg:top-\[72px\]"/);
        expect(panel).not.toMatch(/lg:top-4/);
    });
});
