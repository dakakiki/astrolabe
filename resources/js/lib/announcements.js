/**
 * The operator's announcements (Admin → Announcements): banners for every astrologer.
 * Plain text; a web address in it becomes a link, nothing else is markup.
 */

export const ANNOUNCEMENT_TONES = ['info', 'warning'];

/** The banner's colours in the app. */
export function announcementTone(tone) {
    return tone === 'warning' ? 'n-warn' : 'n-info';
}

/** The badge of a state in the admin's list: "scheduled", "showing" or "ended". */
export function announcementStateTone(state) {
    return { showing: 'b-ok', scheduled: 'b-info' }[state] ?? '';
}

// An https:// address up to the next space; a full stop, comma or bracket at its end is the sentence's.
const ADDRESS = /https:\/\/[^\s<>"]+/g;
const TRAILING = /[.,;:!?)\]'"]+$/;

/**
 * The text cut into pieces to render without v-html: `{ text }`, or `{ text, href }` for a
 * web address (https only).
 */
export function linkParts(text) {
    const parts = [];
    let last = 0;

    for (const match of String(text ?? '').matchAll(ADDRESS)) {
        const href = match[0].replace(TRAILING, '');
        if (match.index > last) parts.push({ text: text.slice(last, match.index) });
        parts.push({ text: href, href });
        last = match.index + href.length;
    }

    if (last < String(text ?? '').length) parts.push({ text: String(text).slice(last) });

    return parts;
}
