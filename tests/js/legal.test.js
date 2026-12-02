import { describe, expect, it } from 'vitest';

import { DEFAULT_SITE, legalUrl, siteUrl, versionsOf } from '../../resources/js/lib/legal';

describe('versionsOf', () => {
    it('lists the dates of the texts shown, by document', () => {
        expect(
            versionsOf([
                { slug: 'terms', version: '2026-12-02' },
                { slug: 'dpa', version: '2026-12-01' },
            ]),
        ).toEqual({ terms: '2026-12-02', dpa: '2026-12-01' });
    });
});

describe('siteUrl', () => {
    const page = (content) => ({
        querySelector: (selector) =>
            selector === 'meta[name="astrolabe-site"]' && content !== undefined
                ? { getAttribute: () => content }
                : null,
    });

    it('reads the website the server named, without a trailing slash', () => {
        expect(siteUrl(page('http://dev.lcl.astrolabe.website/'))).toBe('http://dev.lcl.astrolabe.website');
    });

    it('falls back to the public website', () => {
        expect(siteUrl(page(undefined))).toBe(DEFAULT_SITE);
        expect(siteUrl(page(''))).toBe(DEFAULT_SITE);
        expect(siteUrl(null)).toBe(DEFAULT_SITE);
    });
});

describe('legalUrl', () => {
    const site = 'https://astrolabepractice.com';

    it('points at the document on the website', () => {
        expect(legalUrl('terms', { site })).toBe('https://astrolabepractice.com/legal/terms/');
    });

    it('can point at a section', () => {
        expect(legalUrl('dpa', { site, hash: '9-where-the-data-is' })).toBe(
            'https://astrolabepractice.com/legal/dpa/#9-where-the-data-is',
        );
    });
});
