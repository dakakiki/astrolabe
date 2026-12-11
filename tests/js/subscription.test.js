import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createI18n } from 'vue-i18n';
import { createMemoryHistory, createRouter } from 'vue-router';

import http, { setSubscriptionRefusalHandler } from '@/lib/http';
import { ALWAYS_BY_EMAIL } from '@/lib/inAppNotifications';
import {
    annualSaving,
    currentPlan,
    featureLock,
    PLAN_ROUTE,
    planCards,
    planState,
    refusalToast,
    showsUpgrade,
    subscriptionBanner,
    trialDaysLeft,
    usageMeters,
} from '@/lib/subscription';
import routes from '@/router/routes';
import { useToastStore } from '@/stores/toast';

import en from '../../resources/js/i18n/locales/en.json';

import { files } from './helpers/templates';

/*
 * The trial and the plans in the app (B1, docs/spec/07): the Upgrade button, the banners,
 * Settings → Plan & billing, and the 403 refusals from the plan. The server decides; these
 * check what the app makes of `workspace.subscription` and GET /subscription.
 */

const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } });
const t = i18n.global.t;

const FEATURES_NONE = { portal: false, branding: false, chart_snapshot: false, chart_pdf: false };

/** `workspace.subscription` as /me sends it, for a state. */
function subscription(state, overrides = {}) {
    const base = {
        status: 'trialing',
        plan: null,
        read_only: false,
        trial_ends_at: '2026-12-16T10:00:00Z',
        trial_days_left: 9,
        grace_ends_at: null,
        period_ends_at: null,
        read_only_since: null,
        deletion_on: null,
        limits: { clients: null, calculations: null },
        features: { portal: true, branding: true, chart_snapshot: true, chart_pdf: true },
    };

    const states = {
        trial: {
            limits: { clients: 5, calculations: 30 },
            features: { portal: false, branding: true, chart_snapshot: false, chart_pdf: false },
        },
        solo: {
            status: 'active',
            plan: 'solo',
            trial_days_left: null,
            period_ends_at: '2027-01-02T10:00:00Z',
            features: { portal: false, branding: false, chart_snapshot: true, chart_pdf: false },
        },
        professional: {
            status: 'active',
            plan: 'professional',
            trial_days_left: null,
            period_ends_at: '2027-01-02T10:00:00Z',
        },
        pastDue: {
            status: 'past_due',
            plan: 'professional',
            trial_days_left: null,
            grace_ends_at: '2026-12-16T10:00:00Z',
            period_ends_at: '2026-12-02T10:00:00Z',
        },
        cancelled: {
            status: 'cancelled',
            plan: 'professional',
            trial_days_left: null,
            period_ends_at: '2026-12-20T10:00:00Z',
        },
        readOnly: {
            status: 'expired',
            plan: null,
            read_only: true,
            trial_ends_at: '2026-11-30T10:00:00Z',
            trial_days_left: null,
            read_only_since: '2026-11-30T10:00:00Z',
            deletion_on: '2027-02-28T10:00:00Z',
            features: FEATURES_NONE,
        },
    };

    return { ...base, ...states[state], ...overrides };
}

describe('the Upgrade button', () => {
    it('shows to the owner while there is something to buy', () => {
        expect(showsUpgrade(subscription('trial'), true)).toBe(true);
        expect(showsUpgrade(subscription('readOnly'), true)).toBe(true);
        expect(showsUpgrade(subscription('pastDue'), true)).toBe(true);
        expect(showsUpgrade(subscription('solo'), true)).toBe(true);
        expect(showsUpgrade(subscription('solo', { status: 'cancelled' }), true)).toBe(true);
    });

    it('is not there on Professional, for members, or without a subscription', () => {
        expect(showsUpgrade(subscription('professional'), true)).toBe(false);
        expect(showsUpgrade(subscription('cancelled'), true)).toBe(false);
        expect(showsUpgrade(subscription('trial'), false)).toBe(false);
        expect(showsUpgrade(subscription('readOnly'), false)).toBe(false);
        expect(showsUpgrade(null, true)).toBe(false);
    });

    it('counts the days left only during the trial', () => {
        expect(trialDaysLeft(subscription('trial'))).toBe(9);
        expect(trialDaysLeft(subscription('trial', { trial_days_left: 1 }))).toBe(1);
        expect(trialDaysLeft(subscription('solo'))).toBeNull();
        expect(trialDaysLeft(subscription('readOnly'))).toBeNull();
        expect(trialDaysLeft(null)).toBeNull();
    });

    it('reads "Upgrade · n days left" in the trial and "Upgrade" otherwise', () => {
        expect(t('subscription.upgrade.daysLeft', { count: 9 }, 9)).toBe('Upgrade · 9 days left');
        expect(t('subscription.upgrade.daysLeft', { count: 1 }, 1)).toBe('Upgrade · 1 day left');
        expect(t('subscription.upgrade.label')).toBe('Upgrade');
        expect(t('tips.subscription.upgrade')).toBe('Choose a plan and subscribe');
    });

    it('sits in the top bar with its icon, tooltip and a short form for phones', () => {
        const layout = files.find(({ name }) => name === 'resources/js/layouts/AppLayout.vue').source;
        const link = layout.slice(
            layout.indexOf('v-if="upgrade"'),
            layout.indexOf('</RouterLink>', layout.indexOf('v-if="upgrade"')),
        );

        expect(link).toContain(':to="PLAN_ROUTE"');
        expect(link).toContain('<AppIcon name="upgrade"');
        expect(link).toContain('v-tip="t(\'tips.subscription.upgrade\')"');
        // The days only where there is room; a phone shows the icon and "Upgrade".
        expect(link).toMatch(/class="lg:hidden">\{\{ t\('subscription\.upgrade\.label'\) \}\}/);
        expect(link).toMatch(/class="hidden lg:inline"/);
    });
});

describe('the banner', () => {
    it('stays away from a trial with more than three days and from an active plan', () => {
        expect(subscriptionBanner(subscription('trial'))).toBeNull();
        expect(subscriptionBanner(subscription('trial', { trial_days_left: 4 }))).toBeNull();
        expect(subscriptionBanner(subscription('solo'))).toBeNull();
        expect(subscriptionBanner(subscription('professional'))).toBeNull();
        expect(subscriptionBanner(null)).toBeNull();
    });

    it('warns in the last three days of the trial', () => {
        expect(subscriptionBanner(subscription('trial', { trial_days_left: 3 }))).toEqual({
            kind: 'trialEnding',
            tone: 'n-warn',
            date: '2026-12-16T10:00:00Z',
            days: 3,
        });
        expect(subscriptionBanner(subscription('trial', { trial_days_left: 1 })).days).toBe(1);
    });

    it('says a payment failed, a plan ends, or the practice is read-only', () => {
        expect(subscriptionBanner(subscription('pastDue'))).toEqual({
            kind: 'pastDue',
            tone: 'n-danger',
            date: '2026-12-16T10:00:00Z',
        });
        expect(subscriptionBanner(subscription('cancelled'))).toEqual({
            kind: 'cancelled',
            tone: 'n-info',
            date: '2026-12-20T10:00:00Z',
        });
        expect(subscriptionBanner(subscription('readOnly'))).toEqual({
            kind: 'readOnly',
            tone: 'n-danger',
            date: '2027-02-28T10:00:00Z',
        });
    });

    it('puts read-only first, whatever the stored status says', () => {
        expect(
            subscriptionBanner(subscription('pastDue', { read_only: true, deletion_on: '2027-03-01T00:00:00Z' })).kind,
        ).toBe('readOnly');
    });

    it('has words for every banner, with the date', () => {
        expect(t('subscription.banner.trialEnding', { count: 1, date: '16 Dec 2026, 11:00' }, 1)).toBe(
            'Your trial has 1 day left — it ends on 16 Dec 2026, 11:00. Choose a plan to keep working without limits.',
        );
        expect(t('subscription.banner.pastDue', { date: '16 Dec 2026' })).toBe(
            'Payment failed — full access until 16 Dec 2026 while the payment is tried again.',
        );
        expect(t('subscription.banner.cancelled', { date: '20 Dec 2026' })).toContain('Your plan ends on 20 Dec 2026');
        expect(t('subscription.banner.readOnly', { date: '28 Feb 2027' })).toBe(
            'This practice is read-only. Choose a plan by 28 Feb 2027 or it will be scheduled for deletion.',
        );
    });

    it('leads the owner to Plan & billing with an icon and a tooltip', () => {
        const layout = files.find(({ name }) => name === 'resources/js/layouts/AppLayout.vue').source;
        const notice = layout.slice(layout.indexOf('v-if="banner"'), layout.indexOf('v-if="privacyVersion"'));

        expect(notice).toContain(':class="banner.tone"');
        expect(notice).toContain('auth.isOwner');
        expect(notice).toContain('<AppIcon name="plan"');
        expect(notice).toContain('v-tip="t(\'tips.subscription.open\')"');
    });
});

describe('Settings → Plan & billing', () => {
    // GET /api/v1/subscription, as agent B's SubscriptionController answers.
    const response = (state, usage = { clients: 3, calculations_today: 12 }) => ({
        subscription: subscription(state),
        usage,
        plans: [
            { key: 'solo', prices: { monthly: 19, annual: 190 } },
            { key: 'professional', prices: { monthly: 29, annual: 290 } },
        ],
        currency: 'EUR',
        can_manage: true,
    });

    it('is the owner-only section at /settings/plan', () => {
        const router = createRouter({ history: createMemoryHistory(), routes });

        expect(router.resolve('/settings/plan').name).toBe('settings.subscription');
        expect(router.resolve(PLAN_ROUTE).fullPath).toBe('/settings/plan');
        expect(en.settings.sections.subscription).toBe('Plan & billing');

        const settings = files.find(({ name }) => name === 'resources/js/pages/settings/SettingsPage.vue').source;
        expect(settings).toMatch(/const OWNER_ONLY = \['subscription'\]/);
        expect(settings).toMatch(/subscription: 'plan'/);
    });

    it('leads with the state and its badge', () => {
        expect(planState(subscription('trial'))).toEqual({ key: 'trial', tone: 'b-info' });
        expect(planState(subscription('solo'))).toEqual({ key: 'active', tone: 'b-ok' });
        expect(planState(subscription('professional'))).toEqual({ key: 'active', tone: 'b-ok' });
        expect(planState(subscription('pastDue'))).toEqual({ key: 'pastDue', tone: 'b-danger' });
        expect(planState(subscription('cancelled'))).toEqual({ key: 'cancelled', tone: 'b-warn' });
        expect(planState(subscription('readOnly'))).toEqual({ key: 'readOnly', tone: 'b-danger' });

        for (const key of ['trial', 'active', 'pastDue', 'cancelled', 'readOnly']) {
            expect(en.subscription.status.badges[key], key).toBeTruthy();
        }
    });

    it('meters the trial: clients and today’s calculations', () => {
        expect(usageMeters(subscription('trial'), response('trial').usage)).toEqual([
            { key: 'clients', used: 3, limit: 5, percent: 60, full: false },
            { key: 'calculations', used: 12, limit: 30, percent: 40, full: false },
        ]);

        const full = usageMeters(subscription('trial'), { clients: 5, calculations_today: 31 });
        expect(full.map((meter) => [meter.full, meter.percent])).toEqual([
            [true, 100],
            [true, 100],
        ]);
        expect(t('subscription.usage.of', { used: 3, limit: 5 })).toBe('3 / 5');
    });

    it('has no meters outside the trial', () => {
        for (const state of ['solo', 'professional', 'pastDue', 'cancelled', 'readOnly']) {
            expect(usageMeters(subscription(state), { clients: 40, calculations_today: 12 }), state).toEqual([]);
        }
    });

    it('prices Solo and Professional monthly and annually', () => {
        const page = response('trial');
        const monthly = planCards(page, 'monthly');
        const annual = planCards(page, 'annual');

        expect(monthly.map((card) => [card.key, card.price])).toEqual([
            ['solo', { amount: 1900, currency: 'EUR' }],
            ['professional', { amount: 2900, currency: 'EUR' }],
        ]);
        expect(annual.map((card) => card.price.amount)).toEqual([19000, 29000]);
        expect(annualSaving(page.plans[0])).toBe(38);
        expect(t('subscription.plans.perMonth', { price: '€19' })).toBe('€19 / month');
        expect(t('subscription.plans.perYear', { price: '€190' })).toBe('€190 / year');
        expect(t('subscription.plans.vat')).toBe('+ VAT where applicable');
    });

    it('marks the current plan, never in the trial or once read-only', () => {
        const current = (state) => planCards(response(state), 'monthly').filter((card) => card.current);

        expect(current('trial')).toEqual([]);
        expect(current('readOnly')).toEqual([]);
        expect(current('solo').map((card) => card.key)).toEqual(['solo']);
        expect(current('professional').map((card) => card.key)).toEqual(['professional']);
        expect(current('pastDue').map((card) => card.key)).toEqual(['professional']);
        expect(currentPlan(subscription('cancelled'))).toBe('professional');
    });

    it('opens the checkout from the plan buttons while there is no paid plan (B2)', () => {
        expect(planCards(response('trial'), 'monthly').every((card) => card.action === 'choose')).toBe(true);
        expect(planCards(response('readOnly'), 'annual').every((card) => card.action === 'choose')).toBe(true);
        expect(planCards(response('solo'), 'monthly').map((card) => card.action)).toEqual([null, 'change']);
        expect(t('tips.subscription.choose')).toBe('Open the secure checkout for this plan');
        expect(t('subscription.plans.choose.solo')).toBe('Choose Solo');
        expect(t('subscription.plans.choose.professional')).toBe('Choose Professional');

        const page = files.find(({ name }) => name === 'resources/js/pages/settings/SubscriptionSettings.vue').source;
        expect(page).toContain(':disabled="locked"');
        expect(page).not.toContain('opensSoon');
        expect(page).toContain("http.get('/subscription')");
        expect(page).toContain("t('subscription.payments.empty')");
        expect(page).toMatch(/v-if="!auth\.isOwner"/);
    });

    it('lists what every plan includes', () => {
        const page = files.find(({ name }) => name === 'resources/js/pages/settings/SubscriptionSettings.vue').source;
        const features = Function(`return ${page.match(/const FEATURES = (\{[^}]*\})/)[1]}`)();

        for (const [plan, keys] of Object.entries(features)) {
            expect(en.subscription.plans.names[plan], plan).toBeTruthy();
            expect(en.subscription.plans.taglines[plan], plan).toBeTruthy();
            for (const key of keys) expect(en.subscription.plans.features[plan][key], `${plan}.${key}`).toBeTruthy();
        }
    });
});

describe('features the plan does not include', () => {
    it('are closed by the plan, or by read-only', () => {
        expect(featureLock(subscription('trial'), 'portal')).toBe('plan');
        expect(featureLock(subscription('trial'), 'chart_snapshot')).toBe('plan');
        expect(featureLock(subscription('trial'), 'branding')).toBeNull();
        expect(featureLock(subscription('solo'), 'branding')).toBe('plan');
        expect(featureLock(subscription('solo'), 'chart_snapshot')).toBeNull();
        expect(featureLock(subscription('professional'), 'portal')).toBeNull();
        expect(featureLock(subscription('readOnly'), 'chart_snapshot')).toBe('readOnly');
        // Chart PDFs: Professional only.
        expect(featureLock(subscription('trial'), 'chart_pdf')).toBe('plan');
        expect(featureLock(subscription('solo'), 'chart_pdf')).toBe('plan');
        expect(featureLock(subscription('professional'), 'chart_pdf')).toBeNull();
        expect(featureLock(subscription('readOnly'), 'chart_pdf')).toBe('readOnly');
    });

    it('stay open when the server sent no subscription', () => {
        expect(featureLock(null, 'portal')).toBeNull();
        expect(featureLock({ status: 'active' }, 'portal')).toBeNull();
    });

    it('show a note leading to Plan & billing where the feature lives', () => {
        const source = (name) => files.find((file) => file.name === name).source;

        expect(source('resources/js/components/ClientPortalCard.vue')).toContain('v-if="portal.can_invite && !lock"');
        expect(source('resources/js/components/ClientPortalCard.vue')).toContain("t('subscription.locks.portal')");
        expect(source('resources/js/components/ConsultationChartCard.vue')).toContain(
            ':disabled="busy || Boolean(lock)"',
        );
        expect(source('resources/js/pages/consultations/ConsultationPage.vue')).toContain(':lock="chartLock"');
        expect(source('resources/js/pages/settings/BrandingSettings.vue')).toContain('<fieldset :disabled="!canEdit">');
        expect(source('resources/js/components/PlanLockNote.vue')).toContain(':to="PLAN_ROUTE"');
        expect(en.subscription.locks.portal).toBe('The client portal comes with the Professional plan.');
        // The PDF button keeps its place with the lock mark, and pressing it leads to Plan & billing.
        const pdf = source('resources/js/components/ChartPdfButton.vue');
        expect(pdf).toContain("featureLock(auth.workspace?.subscription, 'chart_pdf')");
        expect(pdf).toContain(":name=\"lock ? 'locked' : 'download'\"");
        expect(pdf).toContain("t('subscription.locks.chartPdf')");
        expect(pdf).toContain('auth.isOwner ? PLAN_ROUTE : null');
    });
});

describe('a refusal from the plan', () => {
    let refused;
    const adapter = http.defaults.adapter;

    /** Let the next request fail with this status and body. */
    function answer(status, data) {
        http.defaults.adapter = async (config) => {
            const error = new Error(`Request failed with status code ${status}`);
            error.config = config;
            error.response = { status, data, headers: {}, config };
            throw error;
        };
    }

    beforeEach(() => {
        refused = vi.fn();
        setSubscriptionRefusalHandler(refused);
    });

    afterEach(() => {
        http.defaults.adapter = adapter;
        setSubscriptionRefusalHandler(() => {});
    });

    it('reaches the handler with its code and the server’s words, marked as explained', async () => {
        for (const code of [
            'practice_read_only',
            'trial_client_limit',
            'trial_calculation_limit',
            'plan_feature_unavailable',
        ]) {
            const body = { message: `Refused: ${code}`, code };
            answer(403, body);

            const error = await http.post('/clients', {}).catch((caught) => caught);

            expect(error.subscriptionRefusal, code).toBe(code);
            expect(refused).toHaveBeenLastCalledWith(code, body);
        }
        expect(refused).toHaveBeenCalledTimes(4);
    });

    it('reads the refusal of a file request out of its Blob', async () => {
        const body = {
            message: 'Chart PDFs come with the Professional plan.',
            code: 'plan_feature_unavailable',
            feature: 'chart_pdf',
        };
        answer(403, new Blob([JSON.stringify(body)], { type: 'application/json' }));

        const error = await http.get('/clients/5/chart/pdf', { responseType: 'blob' }).catch((caught) => caught);

        expect(error.subscriptionRefusal).toBe('plan_feature_unavailable');
        expect(error.response.data).toEqual(body);
        expect(refused).toHaveBeenLastCalledWith('plan_feature_unavailable', body);
    });

    it('leaves other refusals alone', async () => {
        answer(403, { message: 'Nope', code: 'booking_disabled' });
        const forbidden = await http.post('/clients', {}).catch((caught) => caught);
        answer(422, { message: 'Invalid', code: 'trial_client_limit', errors: {} });
        const invalid = await http.post('/clients', {}).catch((caught) => caught);

        expect(forbidden.subscriptionRefusal).toBeUndefined();
        expect(invalid.subscriptionRefusal).toBeUndefined();
        expect(refused).not.toHaveBeenCalled();
    });

    it('offers the owner the way to Plan & billing', () => {
        expect(
            refusalToast({ message: 'The trial includes up to 5 clients.' }, { isOwner: true, fallback: 'x' }),
        ).toEqual({
            message: 'The trial includes up to 5 clients.',
            action: PLAN_ROUTE,
        });
        expect(refusalToast({ message: 'Read-only.' }, { isOwner: false, fallback: 'x' }).action).toBeNull();
        expect(refusalToast({}, { isOwner: true, fallback: 'You don’t have permission.' }).message).toBe(
            'You don’t have permission.',
        );
    });

    describe('as a toast', () => {
        beforeEach(() => {
            vi.useFakeTimers();
            setActivePinia(createPinia());
        });

        afterEach(() => vi.useRealTimers());

        it('shows once, with its button, and holds back the page’s generic error', () => {
            const toast = useToastStore();

            toast.refusal('The trial includes up to 5 clients.', PLAN_ROUTE);
            toast.error('Something went wrong. Please try again.');
            toast.refusal('The trial includes up to 5 clients.', PLAN_ROUTE);

            expect(toast.toasts).toEqual([
                {
                    id: expect.any(Number),
                    message: 'The trial includes up to 5 clients.',
                    kind: 'error',
                    action: PLAN_ROUTE,
                },
            ]);

            // Later errors show as before; the refusal stays long enough to be acted on.
            vi.advanceTimersByTime(2000);
            toast.error('Something went wrong. Please try again.');
            expect(toast.toasts).toHaveLength(2);
            vi.advanceTimersByTime(5500);
            expect(toast.toasts.map((item) => item.message)).toEqual(['The trial includes up to 5 clients.']);
            vi.advanceTimersByTime(600);
            expect(toast.toasts).toEqual([]);
        });
    });
});

describe('Settings → Notifications', () => {
    it('lists the trial and plan emails among those always sent', () => {
        expect(ALWAYS_BY_EMAIL).toContain('subscription');
        expect(en.settings.notifications.always.subscription.label).toBe('Trial and plan');
    });
});
