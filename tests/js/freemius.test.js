import { readFileSync } from 'node:fs';
import { join } from 'node:path';

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createI18n } from 'vue-i18n';
import { createMemoryHistory, createRouter } from 'vue-router';

import {
    billingMessage,
    CHECKOUT_SCRIPT,
    CheckoutUnavailable,
    checkoutOptions,
    claimable,
    claimEmail,
    claimPurchase,
    downloadInvoice,
    fileNameOf,
    forgetCheckout,
    loadCheckout,
    openPortal,
    purchasedLicense,
    returnsToClaim,
    startCheckout,
} from '@/lib/freemius';
import http from '@/lib/http';
import { cycleKey, deletionNeedsPlan, paymentRows, PLAN_ROUTE, planCards } from '@/lib/subscription';
import { resolveNavigation } from '@/router/guard';
import routes from '@/router/routes';

import en from '../../resources/js/i18n/locales/en.json';

import { files, root } from './helpers/templates';

/*
 * Freemius in the app (B2, docs/spec/07): the checkout over Plan & billing, the Customer Portal,
 * the payments with their invoices, the purchase that comes back from the website and the
 * closing screen of a practice only a plan can keep. The server checks every license; these
 * check what the app sends it and what it does with the answers.
 */

const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } });
const t = i18n.global.t;
const source = (name) => files.find((file) => file.name === name).source;

// GET /subscription/checkout's data, as agent D's controller answers.
const CHECKOUT = {
    product_id: 47233,
    plan_id: 83183,
    billing_cycle: 'annual',
    currency: 'eur',
    user_email: 'ana@example.com',
    user_firstname: 'Ana',
    user_lastname: 'Star',
    readonly_user: true,
    sandbox: null,
};

/** A page from GET /subscription after a plan started. */
const PAGE = {
    subscription: { status: 'active', plan: 'professional', read_only: false },
    billing_cycle: 'annual',
    freemius: { linked: true, sandbox: false },
    payments: [],
};

/**
 * Answers the app's requests by "METHOD /path": a function of the request config returning
 * the body, or `{ status, data }` to fail with. Every request is kept in `sent`.
 */
function serve(routesByKey) {
    const sent = [];
    http.defaults.adapter = async (config) => {
        const key = `${config.method.toUpperCase()} ${config.url}`;
        const body = config.data ? JSON.parse(config.data) : undefined;
        sent.push({ key, params: config.params, body });
        const answer = routesByKey[key];
        if (!answer) throw new Error(`Unexpected request ${key}`);
        const result = typeof answer === 'function' ? await answer(config, body) : answer;

        if (result?.status >= 400) {
            const error = new Error(`Request failed with status code ${result.status}`);
            error.config = config;
            error.response = { status: result.status, data: result.data, headers: {}, config };
            throw error;
        }

        return { data: result, status: 200, statusText: 'OK', headers: result?.headers ?? {}, config, request: {} };
    };

    return sent;
}

/** A document that keeps the script tags added to it, and a window that gets `FS` when one loads. */
function browser() {
    const scripts = [];
    const doc = {
        createElement: (tag) => {
            const element = { tag, remove: vi.fn(() => scripts.splice(scripts.indexOf(element), 1)) };
            return element;
        },
        head: { append: (element) => scripts.push(element) },
    };
    const opened = [];
    class Checkout {
        constructor(config) {
            this.config = config;
            opened.push(this);
        }

        open(options) {
            this.options = options;
        }
    }

    return { doc, win: {}, scripts, opened, Checkout };
}

const adapter = http.defaults.adapter;

afterEach(() => {
    http.defaults.adapter = adapter;
});

describe('the checkout script', () => {
    beforeEach(() => forgetCheckout());

    it('is loaded once, from Freemius, however often a plan is chosen', async () => {
        const { doc, win, scripts, Checkout } = browser();

        const first = loadCheckout({ doc, win });
        const second = loadCheckout({ doc, win });

        expect(scripts).toHaveLength(1);
        expect(scripts[0]).toMatchObject({ tag: 'script', src: CHECKOUT_SCRIPT, async: true });
        expect(CHECKOUT_SCRIPT).toBe('https://checkout.freemius.com/js/v1/');

        win.FS = { Checkout };
        scripts[0].onload();

        await expect(first).resolves.toBe(win.FS);
        await expect(second).resolves.toBe(win.FS);
        await expect(loadCheckout({ doc, win })).resolves.toBe(win.FS);
        expect(scripts).toHaveLength(1);
    });

    it('rejects with its own error when it does not load, and can be tried again', async () => {
        const { doc, win, scripts, Checkout } = browser();

        const failed = loadCheckout({ doc, win });
        const tag = scripts[0];
        tag.onerror();

        await expect(failed).rejects.toBeInstanceOf(CheckoutUnavailable);
        expect(tag.remove).toHaveBeenCalled();
        expect(scripts).toHaveLength(0);

        // A script that loads without defining the checkout counts as not loaded.
        const empty = loadCheckout({ doc, win });
        scripts[0].onload();
        await expect(empty).rejects.toMatchObject({ code: 'checkout_unavailable' });

        const again = loadCheckout({ doc, win });
        expect(scripts).toHaveLength(1);
        win.FS = { Checkout };
        scripts[0].onload();
        await expect(again).resolves.toBe(win.FS);
    });

    it('has friendly words for a checkout that does not open', () => {
        expect(t('subscription.checkout.unavailable')).toBe(
            'The checkout could not be loaded. Check your connection or an ad blocker, then try again.',
        );
        expect(t('subscription.checkout.failed')).toBeTruthy();
    });
});

describe('choosing a plan', () => {
    beforeEach(() => forgetCheckout());

    it('passes the server’s options to the overlay: product and plan to the checkout, the rest to open()', () => {
        expect(checkoutOptions(CHECKOUT)).toEqual({
            config: { product_id: 47233, plan_id: 83183 },
            open: {
                plan_id: 83183,
                billing_cycle: 'annual',
                currency: 'eur',
                user_email: 'ana@example.com',
                user_firstname: 'Ana',
                user_lastname: 'Star',
                readonly_user: true,
            },
        });

        const sandbox = { token: 'abc', ctx: 1764670000 };
        const test = checkoutOptions({ ...CHECKOUT, sandbox, public_key: 'pk_test' });
        expect(test.config).toEqual({ product_id: 47233, plan_id: 83183, public_key: 'pk_test' });
        expect(test.open.sandbox).toEqual(sandbox);
    });

    it('reads the license from what the overlay reports', () => {
        expect(purchasedLicense({ purchase: { license_id: 1234, plan_id: 83183 } })).toBe(1234);
        expect(purchasedLicense({ purchase: { license_id: '1234' } })).toBe(1234);
        expect(purchasedLicense({ purchase: {} })).toBeNull();
        expect(purchasedLicense(null)).toBeNull();
    });

    it('opens the overlay and, once paid, hands the license to the server — once', async () => {
        const env = browser();
        env.win.FS = { Checkout: env.Checkout };
        let settle;
        const sent = serve({
            'GET /subscription/checkout': { data: CHECKOUT },
            'POST /subscription/purchases': () => new Promise((resolve) => (settle = resolve)),
        });
        const on = { activating: vi.fn(), activated: vi.fn(), failed: vi.fn(), closed: vi.fn() };

        await startCheckout(http, { plan: 'professional', cycle: 'annual' }, on, env);

        expect(sent).toEqual([
            { key: 'GET /subscription/checkout', params: { plan: 'professional', cycle: 'annual' }, body: undefined },
        ]);
        const [checkout] = env.opened;
        expect(checkout.config).toEqual({ product_id: 47233, plan_id: 83183 });
        expect(checkout.options).toMatchObject({ plan_id: 83183, billing_cycle: 'annual', readonly_user: true });
        expect(checkout.options).not.toHaveProperty('sandbox');

        // Freemius may report the purchase more than once.
        checkout.options.purchaseCompleted({ user: { id: 9 }, purchase: { license_id: 555, plan_id: 83183 } });
        checkout.options.purchaseCompleted({ user: { id: 9 }, purchase: { license_id: 555, plan_id: 83183 } });

        expect(on.activating).toHaveBeenCalledTimes(1);
        await vi.waitFor(() => expect(settle).toBeTypeOf('function'));
        expect(sent.filter(({ key }) => key === 'POST /subscription/purchases')).toEqual([
            { key: 'POST /subscription/purchases', params: undefined, body: { license_id: 555 } },
        ]);

        settle({ data: PAGE });
        await vi.waitFor(() => expect(on.activated).toHaveBeenCalledWith(PAGE));
        expect(on.failed).not.toHaveBeenCalled();

        checkout.options.cancel();
        expect(on.closed).toHaveBeenCalled();
    });

    it('reports a purchase the server would not link, with its words', async () => {
        const env = browser();
        env.win.FS = { Checkout: env.Checkout };
        serve({
            'GET /subscription/checkout': { data: { ...CHECKOUT, sandbox: { token: 't', ctx: 1 } } },
            'POST /subscription/purchases': {
                status: 422,
                data: { message: 'This purchase was made with another email address.' },
            },
        });
        const on = { activating: vi.fn(), activated: vi.fn(), failed: vi.fn() };

        await startCheckout(http, { plan: 'solo', cycle: 'monthly' }, on, env);
        expect(env.opened[0].options.sandbox).toEqual({ token: 't', ctx: 1 });
        env.opened[0].options.purchaseCompleted({ purchase: { license_id: 556 } });

        await vi.waitFor(() => expect(on.failed).toHaveBeenCalled());
        expect(billingMessage(on.failed.mock.calls[0][0], 'fallback')).toBe(
            'This purchase was made with another email address.',
        );
        expect(on.activated).not.toHaveBeenCalled();
    });

    it('opens nothing while a plan runs (409), and says why', async () => {
        const env = browser();
        serve({
            'GET /subscription/checkout': {
                status: 409,
                data: { message: 'A plan is running — change it in the billing portal.', code: 'subscription_active' },
            },
        });

        const error = await startCheckout(http, { plan: 'solo', cycle: 'monthly' }, {}, env).catch((caught) => caught);

        expect(error.response.status).toBe(409);
        expect(billingMessage(error, 'x')).toBe('A plan is running — change it in the billing portal.');
        expect(env.scripts).toHaveLength(0);
    });

    it('opens the checkout from the plan cards while there is no paid plan', () => {
        const page = (subscription) => ({
            plans: [
                { key: 'solo', prices: { monthly: 19, annual: 190 } },
                { key: 'professional', prices: { monthly: 29, annual: 290 } },
            ],
            currency: 'EUR',
            subscription,
        });
        const actions = (subscription) => planCards(page(subscription)).map((card) => [card.key, card.action]);

        expect(actions({ status: 'trialing', plan: null, read_only: false })).toEqual([
            ['solo', 'choose'],
            ['professional', 'choose'],
        ]);
        expect(actions({ status: 'expired', plan: null, read_only: true })).toEqual([
            ['solo', 'choose'],
            ['professional', 'choose'],
        ]);
        // A paid plan: the other plan changes in the portal, the current one has no button.
        for (const status of ['active', 'past_due', 'cancelled']) {
            expect(actions({ status, plan: 'solo', read_only: false }), status).toEqual([
                ['solo', null],
                ['professional', 'change'],
            ]);
        }
    });

    it('shows activating, then the plan, or the server’s words with Refresh', () => {
        const page = source('resources/js/pages/settings/SubscriptionSettings.vue');

        expect(page).toContain('@click="choose(card.key)"');
        expect(page).toContain("t('subscription.checkout.activating')");
        expect(page).toContain('await auth.load({ force: true })');
        expect(page).toContain("http.post('/subscription/sync')");
        expect(page).toContain('v-if="freemius.sandbox"');
        expect(page).toContain("t('subscription.checkout.testMode')");
        expect(t('subscription.checkout.testMode')).toBe('Test mode — no real payment.');
        expect(t('subscription.checkout.activating')).toBe('Activating your plan…');
        expect(t('subscription.billing.refresh')).toBe('Refresh');
    });
});

describe('the Customer Portal', () => {
    /** A window whose pop-ups are kept (or blocked). */
    function windowFor({ blocked = false } = {}) {
        const tab = { opener: 'app', closed: false, location: { href: '' }, close: vi.fn() };
        return {
            tab,
            win: {
                open: vi.fn(() => (blocked ? null : tab)),
                location: { assign: vi.fn() },
            },
        };
    }

    const LINK = 'https://users.freemius.com/store/23237/login?token=x&next=%2Fstore%2F23237%2Fsubscriptions';

    it('opens a tab on the click and sends it to the signed-in link the server asked for', async () => {
        const { tab, win } = windowFor();
        let answer;
        const sent = serve({ 'POST /subscription/portal': () => new Promise((resolve) => (answer = resolve)) });

        const opening = openPortal(http, 'subscriptions', win);

        // Before the request comes back: a pop-up blocker allows only a tab opened on the click.
        expect(win.open).toHaveBeenCalledWith('', '_blank');
        expect(tab.opener).toBeNull();

        await vi.waitFor(() => expect(answer).toBeTypeOf('function'));
        answer({ data: { url: LINK } });
        await expect(opening).resolves.toBe(LINK);

        expect(sent).toEqual([
            { key: 'POST /subscription/portal', params: undefined, body: { section: 'subscriptions' } },
        ]);
        expect(tab.location.href).toBe(LINK);
        expect(win.location.assign).not.toHaveBeenCalled();
    });

    it('goes there in this tab when pop-ups are blocked', async () => {
        const { win } = windowFor({ blocked: true });
        serve({ 'POST /subscription/portal': { data: { url: LINK } } });

        await openPortal(http, 'profile', win);

        expect(win.location.assign).toHaveBeenCalledWith(LINK);
    });

    it('closes the tab again when there is no link, keeping the server’s words', async () => {
        const { tab, win } = windowFor();
        serve({
            'POST /subscription/portal': {
                status: 409,
                data: { message: 'This practice has no Freemius account yet.' },
            },
        });

        const error = await openPortal(http, 'subscriptions', win).catch((caught) => caught);

        expect(tab.close).toHaveBeenCalled();
        expect(billingMessage(error, 'x')).toBe('This practice has no Freemius account yet.');

        // Only an https address leaves the app.
        const other = windowFor();
        serve({ 'POST /subscription/portal': { data: { url: 'javascript:alert(1)' } } });
        await expect(openPortal(http, 'subscriptions', other.win)).rejects.toThrow();
        expect(other.tab.close).toHaveBeenCalled();
        expect(other.tab.location.href).toBe('');
    });

    it('is where a paid plan changes, the card is updated and billing is managed', () => {
        const page = source('resources/js/pages/settings/SubscriptionSettings.vue');
        const layout = source('resources/js/layouts/AppLayout.vue');

        // "Change plan" on the other plan's card, Manage billing and Refresh once linked to Freemius.
        expect(page).toMatch(/v-else-if="card\.action === 'change'"[\s\S]*?@click="portal\('subscriptions'\)"/);
        expect(page).toContain('v-tip="t(\'tips.subscription.plans.change\')"');
        expect(page).toMatch(/v-if="freemius\.linked"[\s\S]*?t\('subscription\.billing\.manage'\)/);
        expect(page).toContain('await openPortal(http, section)');

        // A failed payment: the note on the page and the banner's button go to the card.
        expect(page).toMatch(/state\?\.key === 'pastDue'[\s\S]*?t\('subscription\.billing\.updateCard'\)/);
        const banner = layout.slice(layout.indexOf('v-if="banner"'), layout.indexOf('v-if="privacyVersion"'));
        expect(banner).toContain("banner.kind === 'pastDue'");
        expect(banner).toContain('@click="updateCard"');
        expect(layout).toContain("await openPortal(http, 'subscriptions')");

        expect(t('subscription.plans.change')).toBe('Change plan');
        expect(t('subscription.billing.manage')).toBe('Manage billing');
        expect(t('subscription.billing.updateCard')).toBe('Update your card');
    });
});

describe('payments', () => {
    const PAYMENTS = [
        {
            id: 31,
            type: 'refund',
            amount: -23.8,
            currency: 'eur',
            plan: 'solo',
            billing_cycle: 'monthly',
            paid_at: '2026-12-20T09:00:00Z',
            has_invoice: false,
        },
        {
            id: 30,
            type: 'payment',
            amount: 345.1,
            currency: 'EUR',
            plan: 'professional',
            billing_cycle: 'annual',
            paid_at: '2026-12-02T09:00:00Z',
            has_invoice: true,
        },
        { id: 29, type: 'payment', amount: 19, currency: 'EUR', plan: null, billing_cycle: 1, paid_at: null },
    ];

    it('lists the amount with VAT, refunds marked and negative, plan and period, the invoice', () => {
        expect(paymentRows(PAYMENTS)).toEqual([
            {
                id: 31,
                refund: true,
                amount: { amount: -2380, currency: 'EUR' },
                plan: 'solo',
                cycle: 'monthly',
                paidAt: '2026-12-20T09:00:00Z',
                invoice: false,
            },
            {
                id: 30,
                refund: false,
                amount: { amount: 34510, currency: 'EUR' },
                plan: 'professional',
                cycle: 'annual',
                paidAt: '2026-12-02T09:00:00Z',
                invoice: true,
            },
            {
                id: 29,
                refund: false,
                amount: { amount: 1900, currency: 'EUR' },
                plan: null,
                cycle: 'monthly',
                paidAt: null,
                invoice: false,
            },
        ]);
        // A refund Freemius sent as a positive amount is still money going back.
        expect(paymentRows([{ id: 1, type: 'refund', amount: 5 }])[0].amount.amount).toBe(-500);
        expect(paymentRows(undefined)).toEqual([]);
    });

    it('reads the billing period however it comes', () => {
        expect(cycleKey('monthly')).toBe('monthly');
        expect(cycleKey('annual')).toBe('annual');
        expect(cycleKey(12)).toBe('annual');
        expect(cycleKey('1')).toBe('monthly');
        expect(cycleKey(0)).toBeNull();
        expect(cycleKey(null)).toBeNull();
    });

    it('downloads an invoice with the session, named as the server names it', async () => {
        const appended = [];
        const link = { click: vi.fn(), remove: vi.fn() };
        const doc = {
            createElement: vi.fn(() => link),
            body: { append: (element) => appended.push(element) },
        };
        const sent = serve({
            'GET /subscription/payments/30/invoice': (config) => {
                expect(config.responseType).toBe('blob');
                return Object.assign(new Blob(['%PDF-1.7'], { type: 'application/pdf' }), {
                    headers: { 'content-disposition': 'attachment; filename="AstroLabe-invoice-30.pdf"' },
                });
            },
        });
        const createObjectURL = vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:invoice');
        const revokeObjectURL = vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});

        await expect(downloadInvoice(http, { id: 30 }, doc)).resolves.toBe('AstroLabe-invoice-30.pdf');

        expect(sent.map(({ key }) => key)).toEqual(['GET /subscription/payments/30/invoice']);
        expect(link).toMatchObject({ href: 'blob:invoice', download: 'AstroLabe-invoice-30.pdf' });
        expect(link.click).toHaveBeenCalled();
        expect(appended).toEqual([link]);
        expect(revokeObjectURL).toHaveBeenCalledWith('blob:invoice');

        createObjectURL.mockRestore();
        revokeObjectURL.mockRestore();
        expect(fileNameOf({}, 'invoice-7.pdf')).toBe('invoice-7.pdf');
    });

    it('shows each payment with its Invoice button, and the empty state without payments', () => {
        const page = source('resources/js/pages/settings/SubscriptionSettings.vue');

        expect(page).toContain('v-for="payment in payments"');
        expect(page).toContain("t('subscription.payments.refund')");
        expect(page).toMatch(/v-if="payment\.invoice"[\s\S]*?@click="invoice\(payment\)"/);
        expect(page).toContain('v-tip="t(\'tips.subscription.payments.invoice\')"');
        expect(page).toContain("t('subscription.payments.empty')");
        expect(page).toContain('formatMoney(payment.amount, locale)');
        expect(t('subscription.payments.planCycle', { plan: 'Professional', cycle: 'Annual' })).toBe(
            'Professional · Annual',
        );
        expect(t('subscription.payments.refund')).toBe('Refund');
        expect(t('subscription.payments.invoice')).toBe('Invoice');
    });
});

describe('a plan bought on the website', () => {
    const router = createRouter({ history: createMemoryHistory(), routes });
    const SIGNED =
        '/billing/claim?user_id=9&plan_id=83183&email=ana%40example.com&license_id=555&expiration=2027-12-02+10%3A00%3A00&action=purchase&signature=f00d';
    const owner = { user: { email_verified: true }, workspace: { deletion: null } };

    it('comes back to /billing/claim, keeping Freemius’ query exactly as it was', () => {
        const to = router.resolve(SIGNED);

        expect(to.name).toBe('billing.claim');
        expect(to.fullPath).toBe(SIGNED);
        expect(to.meta).toMatchObject({ verified: true, closing: true, layout: 'auth' });
    });

    it('sends a guest to sign in and back to the same address', () => {
        const to = router.resolve(SIGNED);
        const login = resolveNavigation(to, { user: null });

        expect(login).toEqual({ name: 'login', query: { redirect: SIGNED } });
        // Through the sign-in page's own address and back, unchanged.
        expect(router.resolve(router.resolve(login).fullPath).query.redirect).toBe(SIGNED);
        expect(returnsToClaim(SIGNED)).toBe(true);
        expect(returnsToClaim('/billing/claimed')).toBe(false);
        expect(returnsToClaim('/settings/plan')).toBe(false);
    });

    it('gives registration the address the plan was paid with', () => {
        expect(claimEmail(SIGNED)).toBe('ana@example.com');
        expect(claimEmail('/billing/claim?email=b%2Btag%40example.com&signature=1')).toBe('b+tag@example.com');
        // Only from a claim, and only something that looks like an address.
        expect(claimEmail('/settings/plan?email=ana%40example.com')).toBe('');
        expect(claimEmail('/billing/claim?email=not-an-address&signature=1')).toBe('');
        expect(claimEmail('/billing/claim?signature=1')).toBe('');
        expect(claimEmail(null)).toBe('');
    });

    it('stays open while the practice is closing', () => {
        const to = router.resolve(SIGNED);

        expect(resolveNavigation(to, owner)).toBe(true);
        expect(
            resolveNavigation(to, { ...owner, workspace: { deletion: { deletes_at: '2027-01-01T00:00:00Z' } } }),
        ).toBe(true);
        expect(resolveNavigation(to, { user: { email_verified: false } })).toEqual({ name: 'verify-email' });
    });

    it('offers an account to whoever has none, and brings it back once the address is confirmed', () => {
        const login = source('resources/js/pages/auth/LoginPage.vue');
        const register = source('resources/js/pages/auth/RegisterPage.vue');

        expect(login).toMatch(/v-if="claiming"[\s\S]*?:to="registerRoute"[\s\S]*?<AppIcon name="register"/);
        expect(login).toContain('v-tip="t(\'tips.subscription.claim.register\')"');
        expect(login).toContain('query: redirect.value ? { redirect: redirect.value } : {}');
        expect(register).toContain("router.replace({ name: 'verify-email', query: back })");

        // Verified (in the tab the email opened): the notice goes on to the claim.
        const verifyEmail = router.resolve({ name: 'verify-email', query: { redirect: SIGNED } });
        expect(resolveNavigation(verifyEmail, owner)).toBe(SIGNED);
        expect(resolveNavigation(verifyEmail, { user: { email_verified: false } })).toBe(true);
        expect(
            resolveNavigation(
                router.resolve({ name: 'verify-email', query: { redirect: 'https://evil.example' } }),
                owner,
            ),
        ).toEqual({ name: 'dashboard' });

        expect(t('subscription.claim.register')).toBe('Create an account');
    });

    it('claims with the address exactly as the browser has it, only with a signature', async () => {
        const href = `https://app.astrolabepractice.com${SIGNED}`;
        const sent = serve({ 'POST /subscription/claims': { data: PAGE } });

        await expect(claimPurchase(http, href)).resolves.toEqual(PAGE);
        expect(sent).toEqual([{ key: 'POST /subscription/claims', params: undefined, body: { url: href } }]);

        expect(claimable(href)).toBe(true);
        expect(claimable('https://app.astrolabepractice.com/billing/claim')).toBe(false);
        expect(claimable('https://app.astrolabepractice.com/billing/claim?license_id=555')).toBe(false);
    });

    it('says the plan is active, or the server’s words', async () => {
        const page = source('resources/js/pages/billing/ClaimPurchasePage.vue');

        expect(page).toContain('await claimPurchase(http, window.location.href)');
        expect(page).toMatch(/onMounted\(\(\) => \{\s*if \(!auth\.isOwner\)/);
        expect(page).toContain("billingMessage(error, t('subscription.claim.failed'))");
        expect(page).toMatch(/state === 'done'[\s\S]*?:to="PLAN_ROUTE"/);

        serve({
            'POST /subscription/claims': {
                status: 409,
                data: { message: 'This purchase belongs to another practice.' },
            },
        });
        const error = await claimPurchase(http, 'https://x/billing/claim?signature=1').catch((caught) => caught);
        expect(billingMessage(error, t('subscription.claim.failed'))).toBe(
            'This purchase belongs to another practice.',
        );

        serve({ 'POST /subscription/claims': { status: 422, data: {} } });
        const empty = await claimPurchase(http, 'https://x/billing/claim?signature=1').catch((caught) => caught);
        expect(billingMessage(empty, t('subscription.claim.failed'))).toBe('The plan could not be activated.');

        expect(t('subscription.claim.done')).toBe('Your plan is active');
    });
});

describe('a practice deleted for want of a plan', () => {
    const router = createRouter({ history: createMemoryHistory(), routes });
    const deletion = { requested_at: '2026-12-01T00:00:00Z', deletes_at: '2026-12-31T00:00:00Z' };
    const unpaid = {
        deletion,
        subscription: { status: 'expired', plan: null, read_only: true },
    };

    it('is told apart from a deletion the owner asked for', () => {
        expect(deletionNeedsPlan(unpaid)).toBe(true);
        expect(
            deletionNeedsPlan({ deletion, subscription: { status: 'active', plan: 'solo', read_only: false } }),
        ).toBe(false);
        expect(deletionNeedsPlan({ deletion: null, subscription: unpaid.subscription })).toBe(false);
        expect(deletionNeedsPlan(null)).toBe(false);
    });

    it('offers Plan & billing on the closing screen instead of cancelling', () => {
        const page = source('resources/js/pages/PracticeDeletionPage.vue');

        expect(page).toMatch(
            /v-if="needsPlan"[\s\S]*?:to="PLAN_ROUTE"[\s\S]*?t\('subscription\.unpaidDeletion\.choose'\)/,
        );
        expect(page).toContain('v-tip="t(\'tips.subscription.unpaidDeletion.choose\')"');
        expect(t('subscription.unpaidDeletion.title')).toBe('Choose a plan to keep your practice');
    });

    it('keeps Plan & billing open while the practice is closing, and nothing else in Settings', () => {
        const closing = { user: { email_verified: true }, workspace: unpaid };

        expect(router.resolve(PLAN_ROUTE).meta).toMatchObject({ verified: true, closing: true });
        expect(resolveNavigation(router.resolve(PLAN_ROUTE), closing)).toBe(true);
        expect(resolveNavigation(router.resolve('/settings/profile'), closing)).toEqual({ name: 'practice-deletion' });
        expect(resolveNavigation(router.resolve('/settings/data'), closing)).toEqual({ name: 'practice-deletion' });

        // Its frame asks nothing of the closed practice, and a refusal does not lead away from it.
        expect(source('resources/js/layouts/AppLayout.vue')).toContain(
            '<NotificationBell v-if="!auth.isAdmin && !auth.workspace?.deletion" />',
        );
        expect(source('resources/js/pages/settings/SettingsPage.vue')).toContain(
            "const OPEN_WHILE_CLOSING = ['subscription']",
        );
        expect(readFileSync(join(root, 'resources/js/app.js'), 'utf8')).toContain(
            'if (!router.currentRoute.value.meta.closing)',
        );
    });
});
