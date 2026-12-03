/**
 * Freemius in the app (B2, docs/spec/07 "Tok kupovine", "Customer Portal"): the checkout overlay
 * on Plan & billing, the Customer Portal in a new tab, and the purchase that comes back from the
 * website. The browser only carries ids; the server checks every license with Freemius before a
 * plan counts (`POST /subscription/purchases`, `/subscription/claims`).
 *
 * `client` is the app's axios instance (`lib/http`); `env` the document and window, so tests can
 * hand in their own.
 */

/** Freemius' checkout script; the CSP allows it in `script-src` and `frame-src`. */
export const CHECKOUT_SCRIPT = 'https://checkout.freemius.com/js/v1/';

/** Customer Portal pages the server can sign the owner into. */
export const PORTAL_SECTIONS = ['subscriptions', 'payments', 'profile'];

/** The checkout script did not load (offline, blocked by an extension …). */
export class CheckoutUnavailable extends Error {
    constructor() {
        super('The checkout could not be loaded.');
        this.name = 'CheckoutUnavailable';
        this.code = 'checkout_unavailable';
    }
}

let loading = null;

/**
 * Loads the checkout script once and resolves with `FS`. A load that failed takes its tag away
 * and can be tried again.
 */
export function loadCheckout({ doc = globalThis.document, win = globalThis.window } = {}) {
    if (win?.FS?.Checkout) return Promise.resolve(win.FS);
    if (loading) return loading;

    loading = new Promise((resolve, reject) => {
        const script = doc.createElement('script');

        const fail = () => {
            script.remove();
            loading = null;
            reject(new CheckoutUnavailable());
        };

        script.src = CHECKOUT_SCRIPT;
        script.async = true;
        script.onload = () => (win.FS?.Checkout ? resolve(win.FS) : fail());
        script.onerror = fail;
        doc.head.append(script);
    });

    return loading;
}

/** Tests: forget the script loaded before. */
export function forgetCheckout() {
    loading = null;
}

/** The license a completed purchase bought, from the overlay's `purchaseCompleted` data. */
export function purchasedLicense(result) {
    const id = Number(result?.purchase?.license_id ?? result?.license_id);

    return Number.isInteger(id) && id > 0 ? id : null;
}

/**
 * GET /subscription/checkout's `data` as the overlay takes it: the product and plan for
 * `new FS.Checkout()`, the rest (period, currency, the owner's name and address, read-only,
 * the sandbox token in test mode) for `open()`.
 */
export function checkoutOptions(data) {
    const { product_id: productId, public_key: publicKey, sandbox, ...open } = data ?? {};

    return {
        config: { product_id: productId, plan_id: open.plan_id, ...(publicKey ? { public_key: publicKey } : {}) },
        open: { ...open, ...(sandbox ? { sandbox } : {}) },
    };
}

/** Hands the bought license to the server, which checks it and links it; resolves with GET /subscription's data. */
export async function activatePurchase(client, licenseId) {
    const { data } = await client.post('/subscription/purchases', { license_id: licenseId });

    return data.data;
}

/**
 * Choosing a plan: the server's checkout options, the script, the overlay over the page.
 * Resolves once the overlay is open; rejects when the server refuses (409 while a plan runs)
 * or the script does not load (`CheckoutUnavailable`).
 *
 * When the overlay reports the purchase, its license goes to the server — once, even when
 * Freemius reports it twice: `on.activating()`, then `on.activated(page)` or `on.failed(error)`.
 * `on.closed()` when the overlay is closed without buying.
 */
export async function startCheckout(client, { plan, cycle }, on = {}, env = {}) {
    const { data } = await client.get('/subscription/checkout', { params: { plan, cycle } });
    const FS = await loadCheckout(env);
    const { config, open } = checkoutOptions(data.data);
    let sent = null;

    const handler = new FS.Checkout(config);
    handler.open({
        ...open,
        purchaseCompleted(result) {
            const license = purchasedLicense(result);
            if (license !== null && license === sent) return;
            sent = license;

            on.activating?.();
            if (license === null) {
                on.failed?.(new Error('The checkout reported no license.'));

                return;
            }
            activatePurchase(client, license).then(
                (page) => on.activated?.(page),
                (error) => on.failed?.(error),
            );
        },
        cancel() {
            on.closed?.();
        },
    });

    return handler;
}

/** Only an https address leaves the app. */
function isHttps(url) {
    try {
        return new URL(url).protocol === 'https:';
    } catch {
        return false;
    }
}

/**
 * The Customer Portal (card, invoices, plan changes, cancelling) in a new tab, signed in by a
 * link the server asks Freemius for; it works for five minutes, so it is fetched on the click.
 * The tab opens on the click itself — a pop-up blocker lets that through, not one opened after
 * the request — without a way back to this page (`opener`), and is sent on when the link comes.
 * Without a tab (blocked anyway) this page goes there. On failure the tab closes again.
 */
export async function openPortal(client, section, win = globalThis.window) {
    const tab = win.open('', '_blank');
    if (tab) tab.opener = null;

    try {
        const { data } = await client.post('/subscription/portal', { section });
        const url = data?.data?.url;
        if (!isHttps(url)) throw new Error('The billing portal sent no address.');

        if (!tab) win.location.assign(url);
        else if (!tab.closed) tab.location.href = url;

        return url;
    } catch (error) {
        tab?.close();
        throw error;
    }
}

/** Where a plan bought on the website comes back to (the route `billing.claim`). */
export const CLAIM_PATH = '/billing/claim';

/** Whether a sign-in's return address (`?redirect=`) is a plan to claim. */
export function returnsToClaim(redirect) {
    return typeof redirect === 'string' && (redirect === CLAIM_PATH || redirect.startsWith(`${CLAIM_PATH}?`));
}

/**
 * The address a website buyer paid with, read from a claim return address
 * (`/billing/claim?…&email=…`), or ''. Registration fills it in so the account is made
 * with the address the plan waits for; the claim itself trusts only the signature.
 */
export function claimEmail(redirect) {
    if (!returnsToClaim(redirect)) {
        return '';
    }

    try {
        const email = new URL(redirect, 'https://claim.invalid').searchParams.get('email') ?? '';

        return /^[^\s@]+@[^\s@]+$/.test(email) ? email : '';
    } catch {
        return '';
    }
}

/**
 * The website's purchase comes back to `/billing/claim` with Freemius' signed query. The server
 * checks the signature on the address exactly as the browser has it, so the page sends
 * `location.href` untouched. Without a signature there is nothing to claim.
 */
export function claimable(href) {
    try {
        return new URL(href).searchParams.has('signature');
    } catch {
        return false;
    }
}

/** Sends the website's purchase to the server; resolves with GET /subscription's data. */
export async function claimPurchase(client, href) {
    const { data } = await client.post('/subscription/claims', { url: href });

    return data.data;
}

/** The name in a download's Content-Disposition, or `fallback`. */
export function fileNameOf(headers, fallback) {
    const disposition = headers?.['content-disposition'] ?? '';

    return /filename="?([^";]+)"?/.exec(disposition)?.[1] ?? fallback;
}

/** The invoice of one payment as a PDF, fetched with the session and saved by the browser. */
export async function downloadInvoice(client, payment, doc = globalThis.document) {
    const response = await client.get(`/subscription/payments/${payment.id}/invoice`, { responseType: 'blob' });
    const name = fileNameOf(response.headers, `invoice-${payment.id}.pdf`);
    const url = URL.createObjectURL(response.data);
    const link = Object.assign(doc.createElement('a'), { href: url, download: name });

    doc.body.append(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);

    return name;
}

/**
 * The words for a refusal of a billing request: the server's message (a 409 while a plan runs,
 * a 422 for a purchase that is not the owner's …), or `fallback`.
 */
export function billingMessage(error, fallback) {
    const message = error?.response?.data?.message;

    return typeof message === 'string' && message.trim() ? message : fallback;
}
