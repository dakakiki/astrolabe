/**
 * Wording helpers for the operator's admin (Phase 8c). Pure, covered by Vitest.
 */

/** The one state worth showing first for an astrologer's account. */
export function astrologerState(astrologer) {
    if (astrologer.suspended_at) return 'suspended';
    if (astrologer.practice?.deletes_at) return 'closing';
    if (!astrologer.email_verified) return 'unverified';

    return 'active';
}

/** Badge colour class for a state ('' is the plain badge). */
export function stateTone(state) {
    return { suspended: 'b-danger', closing: 'b-warn', active: 'b-ok' }[state] ?? '';
}

/** The days the operator may add to a trial (docs/spec/07, "Produženje triala"). */
export const TRIAL_EXTENSION_DAYS = [7, 14];

/**
 * The practice's trial or plan as the admin shows it (B1), from the astrologer's
 * `subscription: { status, plan, trial_ends_at }`: `{ key, tone, plan, date }` with key
 * trial · trialEnded · planEnded · active · pastDue · cancelled, or null without a practice.
 * A trial whose end has passed reads as ended even before the hourly sweep stores it.
 */
export function subscriptionState(subscription, now = new Date()) {
    if (!subscription?.status) return null;

    const plan = subscription.plan ?? null;
    const trialOver =
        subscription.status === 'trialing' &&
        Boolean(subscription.trial_ends_at) &&
        new Date(subscription.trial_ends_at).getTime() <= now.getTime();

    if (subscription.status === 'expired' || trialOver) {
        return { key: plan ? 'planEnded' : 'trialEnded', tone: 'b-danger', plan, date: null };
    }

    switch (subscription.status) {
        case 'trialing':
            return { key: 'trial', tone: 'b-info', plan: null, date: subscription.trial_ends_at ?? null };
        case 'active':
            return { key: 'active', tone: 'b-ok', plan, date: null };
        case 'past_due':
            return { key: 'pastDue', tone: 'b-danger', plan, date: null };
        case 'cancelled':
            return { key: 'cancelled', tone: 'b-warn', plan, date: null };
        default:
            return null;
    }
}

/**
 * Whether "Extend trial" is offered: a practice on its trial or read-only after it, with no
 * paid plan and not closing (the server answers 409 to anything else).
 */
export function canExtendTrial(astrologer) {
    const subscription = astrologer?.subscription;
    if (!subscription || subscription.plan || astrologer.practice?.deletes_at) return false;

    return subscription.status === 'trialing' || subscription.status === 'expired';
}

/**
 * An audit entry's properties as short "key: value" pairs, in a stable order.
 * They hold names, counts and the operator's reasons — never content.
 */
export function propertyPairs(properties) {
    if (!properties || typeof properties !== 'object') {
        return [];
    }

    return Object.entries(properties)
        .filter(([, value]) => value !== null && value !== undefined && value !== '')
        .map(([key, value]) => [key.replaceAll('_', ' '), formatValue(value)]);
}

function formatValue(value) {
    if (Array.isArray(value)) return value.map(formatValue).join(', ');
    if (typeof value === 'boolean') return value ? 'yes' : 'no';
    if (typeof value === 'object')
        return propertyPairs(value)
            .map(([key, inner]) => `${key} ${inner}`)
            .join(', ');

    return String(value);
}

/** Query parameters for the API: empty filters left out. */
export function cleanQuery(filters) {
    return Object.fromEntries(
        Object.entries(filters).filter(
            ([, value]) => value !== null && value !== undefined && value !== '' && value !== false,
        ),
    );
}
