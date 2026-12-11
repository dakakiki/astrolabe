import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

const read = (path) => readFileSync(new URL(`../../resources/${path}`, import.meta.url), 'utf8');

const sections = {
    ProfileSettings: 1,
    PracticeSettings: 1,
    BrandingSettings: 1,
    ChartSettings: 1,
    RegionalSettings: 2,
    NotificationSettings: 1,
    AvailabilitySettings: 1,
    BookingSettings: 1,
    SecuritySettings: 1,
};

describe('settings on a laptop', () => {
    it('keeps the list of sections in view under the top bar as a long section scrolls', () => {
        expect(read('js/pages/settings/SettingsPage.vue')).toMatch(
            /<nav class="card subnav p-2 md:sticky md:top-\[72px\]"/,
        );
    });

    it('ends every settings form with its Save in a bar that stays at the bottom of the window', () => {
        for (const [page, forms] of Object.entries(sections)) {
            const source = read(`js/pages/settings/${page}.vue`);
            expect(source.match(/<div class="form-actions form-actions-sticky">/g), page).toHaveLength(forms);
        }
    });

    it('puts Restore defaults on the left of the orbs bar and Save on the right', () => {
        const orbs = read('js/components/OrbSettingsCard.vue');
        expect(orbs).toMatch(
            /<div class="form-actions form-actions-sticky">\s*<button\s+class="btn btn-ghost mr-auto"[\s\S]*?settings\.orbs\.reset[\s\S]*?class="btn btn-primary"\s+type="submit"/,
        );
    });

    it('fits both orb tables side by side without scrolling sideways', () => {
        const orbs = read('js/components/OrbSettingsCard.vue');
        expect(orbs).toMatch(/grid grid-cols-1 gap-x-6 gap-y-4 md:grid-cols-2/);
        expect(orbs).toMatch(/<table class="data \[&_td\]:px-2\.5 \[&_th\]:px-2\.5">/);
    });
});
