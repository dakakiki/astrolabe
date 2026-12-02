/**
 * The practice's trial and plan in the app (docs/spec/07, B1: "Trial", "Settings → Billing",
 * "Subscription status i pristup"). The server decides everything — `workspace.subscription`
 * from /me and GET /subscription — and these helpers only word it: who sees the Upgrade
 * button, which banner shows, the plan cards, the trial's meters and the payments (B2; Freemius
 * itself is in lib/freemius.js). Pure, covered by Vitest.
 *
 * `subscription` is `{ status, plan, read_only, trial_ends_at, trial_days_left, grace_ends_at,
 * period_ends_at, read_only_since, deletion_on, limits: { clients, calculations },
 * features: { portal, branding, chart_snapshot } }`; moments are UTC ISO strings.
 */

/** Settings → Plan & billing, where every banner, lock and the Upgrade button lead. */
export const PLAN_ROUTE = { name: 'settings.subscription' };

/** 403 codes the plan answers with (SubscriptionRefusal); the words come with them from the server. */
export const REFUSAL_CODES = [
    'practice_read_only',
    'trial_client_limit',
    'trial_calculation_limit',
    'plan_feature_unavailable',
];

/** The plans on sale (Studio waits for teams) and how they are billed. */
export const PLANS = ['solo', 'professional'];
export const INTERVALS = ['monthly', 'annual'];

/** The trial's banner shows from this many days before its end. */
export const TRIAL_WARNING_DAYS = 3;

/**
 * The Upgrade button in the top bar: the owner sees it while there is something to buy — the
 * trial, a read-only practice, a failed payment, or Solo (Professional is the step up).
 */
export function showsUpgrade(subscription, isOwner) {
    if (!isOwner || !subscription) return false;

    return (
        subscription.status === 'trialing' ||
        subscription.read_only === true ||
        subscription.status === 'past_due' ||
        subscription.plan === 'solo'
    );
}

/** Whole days left in the trial (1 on its last day), or null outside it. */
export function trialDaysLeft(subscription) {
    if (subscription?.status !== 'trialing') return null;
    const days = subscription.trial_days_left;

    return Number.isInteger(days) ? Math.max(1, days) : null;
}

/**
 * The banner above every page, or null. Read-only comes first, then a failed payment, a
 * cancelled plan and the trial's last days. `date` is a UTC moment for the user's clock.
 */
export function subscriptionBanner(subscription) {
    if (!subscription) return null;

    if (subscription.read_only) {
        return { kind: 'readOnly', tone: 'n-danger', date: subscription.deletion_on };
    }

    switch (subscription.status) {
        case 'past_due':
            return { kind: 'pastDue', tone: 'n-danger', date: subscription.grace_ends_at };
        case 'cancelled':
            return { kind: 'cancelled', tone: 'n-info', date: subscription.period_ends_at };
        case 'trialing': {
            const days = trialDaysLeft(subscription);

            return days !== null && days <= TRIAL_WARNING_DAYS
                ? { kind: 'trialEnding', tone: 'n-warn', date: subscription.trial_ends_at, days }
                : null;
        }
        default:
            return null;
    }
}

/**
 * The state the Plan & billing page leads with, and its badge colour:
 * trial · active · pastDue · cancelled · readOnly.
 */
export function planState(subscription) {
    if (!subscription) return null;
    if (subscription.read_only || subscription.status === 'expired') return { key: 'readOnly', tone: 'b-danger' };

    return (
        {
            trialing: { key: 'trial', tone: 'b-info' },
            active: { key: 'active', tone: 'b-ok' },
            past_due: { key: 'pastDue', tone: 'b-danger' },
            cancelled: { key: 'cancelled', tone: 'b-warn' },
        }[subscription.status] ?? null
    );
}

/** The paid plan the practice is on now (none in the trial or once read-only). */
export function currentPlan(subscription) {
    if (!subscription || subscription.read_only) return null;
    if (!['active', 'past_due', 'cancelled'].includes(subscription.status)) return null;

    return PLANS.includes(subscription.plan) ? subscription.plan : null;
}

/**
 * The trial's meters on Plan & billing — "Clients 3 / 5", "Calculations today 12 / 30" — from
 * GET /subscription's `usage`. None outside the trial.
 */
export function usageMeters(subscription, usage) {
    if (subscription?.status !== 'trialing' || subscription.read_only) return [];

    return [
        { key: 'clients', used: usage?.clients ?? 0, limit: subscription.limits?.clients },
        { key: 'calculations', used: usage?.calculations_today ?? 0, limit: subscription.limits?.calculations },
    ]
        .filter((meter) => Number.isInteger(meter.limit) && meter.limit > 0)
        .map((meter) => ({
            ...meter,
            percent: Math.min(100, Math.round((meter.used / meter.limit) * 100)),
            full: meter.used >= meter.limit,
        }));
}

/**
 * The plan cards for one billing interval: price as money (`prices` are whole units of
 * `currency`, e.g. 19 EUR), whether it is the plan the practice is on, and what its button does
 * (B2): `'choose'` opens the Freemius checkout while there is no paid plan (trial, read-only),
 * `'change'` the Customer Portal while one runs (active, past_due, cancelled — Freemius changes
 * the plan with proration there), and the current plan has none (null).
 */
export function planCards({ plans = [], currency = 'EUR', subscription = null } = {}, interval = 'monthly') {
    const current = currentPlan(subscription);

    return plans
        .filter((plan) => PLANS.includes(plan.key))
        .sort((a, b) => PLANS.indexOf(a.key) - PLANS.indexOf(b.key))
        .map((plan) => {
            const whole = plan.prices?.[interval];

            return {
                key: plan.key,
                price: Number.isFinite(whole) ? { amount: Math.round(whole * 100), currency } : null,
                current: plan.key === current,
                action: plan.key === current ? null : current ? 'change' : 'choose',
            };
        });
}

/** A billing period as the API may send it — 'monthly' / 'annual', or Freemius' 1 / 12 — or null. */
export function cycleKey(value) {
    if (INTERVALS.includes(value)) return value;

    return { 1: 'monthly', 12: 'annual' }[Number(value)] ?? null;
}

/**
 * GET /subscription's `payments` (newest first) as Plan & billing lists them: the amount with
 * VAT as money in minor units — negative for a refund, whatever sign Freemius gave it — the
 * plan and period when known, and whether there is an invoice to download.
 */
export function paymentRows(payments) {
    if (!Array.isArray(payments)) return [];

    return payments.map((payment) => {
        const refund = payment.type === 'refund';
        const minor = Math.abs(Math.round(Number(payment.amount) * 100)) || 0;

        return {
            id: payment.id,
            refund,
            amount: { amount: refund ? -minor : minor, currency: String(payment.currency || 'EUR').toUpperCase() },
            plan: PLANS.includes(payment.plan) ? payment.plan : null,
            cycle: cycleKey(payment.billing_cycle),
            paidAt: payment.paid_at,
            invoice: payment.has_invoice === true,
        };
    });
}

/**
 * A practice scheduled for deletion because it stayed read-only without a plan (B1's sweep):
 * only a plan keeps it, so its closing screen offers Plan & billing instead of "Cancel the
 * deletion". `/me` does not say who scheduled it; a read-only practice (no plan) stands in.
 */
export function deletionNeedsPlan(workspace) {
    return Boolean(workspace?.deletion) && workspace.subscription?.read_only === true;
}

/** What a year costs against twelve months, in whole units (Annual is ten months' price). */
export function annualSaving(plan) {
    const monthly = plan?.prices?.monthly;
    const annual = plan?.prices?.annual;

    return Number.isFinite(monthly) && Number.isFinite(annual) ? Math.max(0, monthly * 12 - annual) : 0;
}

/**
 * Why a feature the practice tries to use is closed: `'readOnly'`, `'plan'` (the plan or the
 * trial does not include it), or null when it is open. A practice whose subscription the
 * server did not send is not limited.
 */
export function featureLock(subscription, feature) {
    if (subscription?.features?.[feature] !== false) return null;

    return subscription.read_only ? 'readOnly' : 'plan';
}

/**
 * The toast for a refusal from the plan: the server's own words, and for the owner a way to
 * Plan & billing. `fallback` stands in when the response carried no message.
 */
export function refusalToast(data, { isOwner, fallback }) {
    return {
        message: typeof data?.message === 'string' && data.message.trim() ? data.message : fallback,
        action: isOwner ? PLAN_ROUTE : null,
    };
}
