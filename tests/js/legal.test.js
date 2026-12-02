import { describe, expect, it } from 'vitest';

import {
    DEFAULT_SITE,
    formatLegalDate,
    legalUrl,
    pendingDocuments,
    privacyNotice,
    siteUrl,
    versionsOf,
} from '../../resources/js/lib/legal';

const user = (legal) => ({ email_verified: true, legal });

describe('pendingDocuments', () => {
    it('reads what the server says must be accepted', () => {
        expect(pendingDocuments(user({ pending: ['terms'], updated: [], current: {} }))).toEqual(['terms']);
    });

    it('has nothing for guests and the admin', () => {
        expect(pendingDocuments(null)).toEqual([]);
        expect(pendingDocuments(user(null))).toEqual([]);
    });
});

describe('privacyNotice', () => {
    it('gives the new privacy policy version until it has been seen', () => {
        const legal = { pending: [], updated: ['privacy'], current: { privacy: '2026-11-01' } };

        expect(privacyNotice(user(legal))).toBe('2026-11-01');
        expect(privacyNotice(user({ ...legal, updated: [] }))).toBeNull();
        expect(privacyNotice(null)).toBeNull();
    });
});

describe('versionsOf', () => {
    it('lists the versions shown, by document', () => {
        expect(
            versionsOf([
                { slug: 'terms', version: '2026-10-09' },
                { slug: 'dpa', version: '2026-10-09-2' },
            ]),
        ).toEqual({ terms: '2026-10-09', dpa: '2026-10-09-2' });
    });
});

describe('formatLegalDate', () => {
    it('words the date the same in every time zone', () => {
        expect(formatLegalDate('2026-10-09', 'en-GB')).toBe('9 October 2026');
    });

    it('leaves a missing date empty', () => {
        expect(formatLegalDate(null, 'en')).toBe('');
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

    it('can name an earlier version and a section', () => {
        expect(legalUrl('dpa', { site, version: '2026-10-09', hash: '9-where-the-data-is' })).toBe(
            'https://astrolabepractice.com/legal/dpa/?version=2026-10-09#9-where-the-data-is',
        );
    });
});
