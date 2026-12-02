/**
 * Terms of Service, Data Processing Agreement and Privacy Policy (Phase 8c).
 * The server decides what is in force and what a person still has to accept
 * (`user.legal` from /me); these helpers only read it and word it. The texts
 * themselves are read on the website (`legalUrl`), which shows what the app serves.
 */

/** The documents, in the order they are listed everywhere. */
export const LEGAL_DOCUMENTS = ['terms', 'dpa', 'privacy'];

/** Documents the person must accept before their practice opens. */
export function pendingDocuments(user) {
    return user?.legal?.pending ?? [];
}

/** The version of the privacy policy the person has not seen yet, or null. */
export function privacyNotice(user) {
    return user?.legal?.updated?.includes('privacy') ? (user.legal.current?.privacy ?? null) : null;
}

/**
 * `{ terms: '2026-10-09', … }` for the documents shown, in the versions
 * shown — what the server records as accepted.
 */
export function versionsOf(documents) {
    return Object.fromEntries(documents.map((document) => [document.slug, document.version]));
}

/** A document's date (`2026-10-09`) in words, independent of the viewer's zone. */
export function formatLegalDate(date, locale) {
    if (!date) {
        return '';
    }

    try {
        return new Intl.DateTimeFormat(locale, { dateStyle: 'long', timeZone: 'UTC' }).format(
            new Date(`${date}T00:00:00Z`),
        );
    } catch {
        return date;
    }
}

/** The website when the page does not name it (`<meta name="astrolabe-site">`, config `astrolabe.site_url`). */
export const DEFAULT_SITE = 'https://astrolabepractice.com';

/** The website's address, from the page the server rendered. */
export function siteUrl(doc = globalThis.document) {
    const content = doc?.querySelector?.('meta[name="astrolabe-site"]')?.getAttribute('content');

    return (content || DEFAULT_SITE).replace(/\/+$/, '');
}

/**
 * Where a document is read: its page on the website, which shows the text the app
 * serves (`https://astrolabepractice.com/legal/terms/`), optionally an earlier
 * version and a section. Same as `LegalDocuments::url()` on the server.
 */
export function legalUrl(slug, { version = null, hash = null, site = siteUrl() } = {}) {
    let url = `${site}/legal/${encodeURIComponent(slug)}/`;

    if (version) {
        url += `?version=${encodeURIComponent(version)}`;
    }

    return hash ? `${url}#${hash}` : url;
}
