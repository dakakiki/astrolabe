import { describe, expect, it } from 'vitest';

import { ANNOUNCEMENT_TONES, announcementStateTone, announcementTone, linkParts } from '@/lib/announcements';

describe('announcement banners', () => {
    it('shows news in blue and a warning in amber', () => {
        expect(ANNOUNCEMENT_TONES).toEqual(['info', 'warning']);
        expect(announcementTone('info')).toBe('n-info');
        expect(announcementTone('warning')).toBe('n-warn');
        expect(announcementTone('anything')).toBe('n-info');
    });

    it('marks the state in the admin list', () => {
        expect(announcementStateTone('showing')).toBe('b-ok');
        expect(announcementStateTone('scheduled')).toBe('b-info');
        expect(announcementStateTone('ended')).toBe('');
    });
});

describe('links in an announcement', () => {
    it('keeps plain text as it is', () => {
        expect(linkParts('Maintenance on Sunday.')).toEqual([{ text: 'Maintenance on Sunday.' }]);
        expect(linkParts('')).toEqual([]);
        expect(linkParts(null)).toEqual([]);
    });

    it('turns https addresses into links and leaves the sentence its punctuation', () => {
        expect(
            linkParts('Read https://astrolabepractice.com/news/pdf. Then try it (https://example.com/a?b=1).'),
        ).toEqual([
            { text: 'Read ' },
            { text: 'https://astrolabepractice.com/news/pdf', href: 'https://astrolabepractice.com/news/pdf' },
            { text: '. Then try it (' },
            { text: 'https://example.com/a?b=1', href: 'https://example.com/a?b=1' },
            { text: ').' },
        ]);
    });

    it('links nothing but https', () => {
        expect(linkParts('http://example.com javascript:alert(1)')).toEqual([
            { text: 'http://example.com javascript:alert(1)' },
        ]);
    });
});
