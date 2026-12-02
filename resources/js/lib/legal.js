/**
 * Terms of Service, Data Processing Agreement and Privacy Policy (Phase 8c).
 * They are read on the website (`legalUrl`), which shows what the app serves;
 * each has one text with the date of its last change, accepted once at
 * registration (changes ask for nothing again — 2 Dec 2026).
 */

/** The documents, in the order they are listed everywhere. */
export const LEGAL_DOCUMENTS = ['terms', 'dpa', 'privacy'];

/**
 * `{ terms: '2026-12-02', … }` for the documents shown — the dates of the texts the
 * registration form showed, which the server records as accepted.
 */
export function versionsOf(documents) {
    return Object.fromEntries(documents.map((document) => [document.slug, document.version]));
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
 * serves (`https://astrolabepractice.com/legal/terms/`), optionally at a section.
 * Same as `LegalDocuments::url()` on the server.
 */
export function legalUrl(slug, { hash = null, site = siteUrl() } = {}) {
    const url = `${site}/legal/${encodeURIComponent(slug)}/`;

    return hash ? `${url}#${hash}` : url;
}
