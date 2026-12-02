<script setup>
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/AppIcon.vue';
import { formatDateTime } from '@/lib/datetime';
import { billingMessage, CheckoutUnavailable, downloadInvoice, openPortal, startCheckout } from '@/lib/freemius';
import http from '@/lib/http';
import { formatMoney } from '@/lib/money';
import {
    annualSaving,
    currentPlan,
    cycleKey,
    INTERVALS,
    paymentRows,
    planCards,
    planState,
    trialDaysLeft,
    usageMeters,
} from '@/lib/subscription';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';

/**
 * Settings → Plan & billing (B1, B2; docs/spec/07, "Settings → Billing"), the owner's alone: the
 * trial or plan with its dates, the trial's meters, the plans and the payments with their
 * invoices. Without a paid plan a plan's button opens the Freemius checkout over the page; with
 * one, changes, the card and cancelling go through the Freemius Customer Portal in a new tab.
 */
const { t, locale } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();

// What each plan card lists (subscription.plans.features.<plan>.<key>).
const FEATURES = {
    solo: ['astrology', 'practice', 'clients', 'snapshot'],
    professional: ['solo', 'portal', 'branding', 'later'],
};

const page = ref(null);
const failed = ref(false);
const interval = ref('monthly');
// What waits on the server: 'checkout:<plan>', 'portal' or 'sync'.
const busy = ref(null);
// After the checkout: `{ working: true }`, then gone — or `{ failed: true, message }`.
const activation = ref(null);
const invoiceBusy = ref(null);

// /me's copy until GET /subscription answers (or if it does not).
const subscription = computed(() => page.value?.subscription ?? auth.workspace?.subscription ?? null);
const state = computed(() => planState(subscription.value));
const daysLeft = computed(() => trialDaysLeft(subscription.value));
const meters = computed(() => usageMeters(subscription.value, page.value?.usage));
const cards = computed(() =>
    page.value
        ? planCards(
              { plans: page.value.plans, currency: page.value.currency, subscription: subscription.value },
              interval.value,
          )
        : [],
);
const paid = computed(() => currentPlan(subscription.value));
const cycle = computed(() => cycleKey(page.value?.billing_cycle ?? page.value?.subscription?.billing_cycle));
const freemius = computed(() => page.value?.freemius ?? { linked: false, sandbox: false });
const payments = computed(() => paymentRows(page.value?.payments));
const locked = computed(() => busy.value !== null || activation.value?.working === true);

const zone = computed(() => auth.user?.timezone || 'UTC');
const day = (iso) => formatDateTime(iso, locale.value, zone.value, { dateStyle: 'long' });
const moment = (iso) => formatDateTime(iso, locale.value, zone.value, { dateStyle: 'long', timeStyle: 'short' });
const planName = (key) => (key ? t(`subscription.plans.names.${key}`) : '');

function priceText(card) {
    if (!card.price) return '';
    const price = formatMoney(card.price, locale.value);

    return t(interval.value === 'annual' ? 'subscription.plans.perYear' : 'subscription.plans.perMonth', { price });
}

function savingText(card) {
    const plan = page.value?.plans?.find((candidate) => candidate.key === card.key);
    const saved = annualSaving(plan);
    if (interval.value !== 'annual' || !saved) return '';

    return t('subscription.plans.saving', {
        amount: formatMoney({ amount: saved * 100, currency: card.price.currency }, locale.value),
    });
}

function paymentLine(payment) {
    const plan = planName(payment.plan);
    const period = payment.cycle ? t(`subscription.plans.${payment.cycle}`) : '';

    return plan && period ? t('subscription.payments.planCycle', { plan, cycle: period }) : plan || period;
}

/** The server's words for a refused billing request, or `fallback`. */
function reason(error, fallback) {
    return error?.response?.status === 429 ? t('errors.tooManyAttempts') : billingMessage(error, fallback);
}

async function load() {
    failed.value = false;

    try {
        const { data } = await http.get('/subscription');
        page.value = data.data;
        // The banner and the Upgrade button follow what this page shows.
        if (auth.workspace && data.data.subscription) auth.workspace.subscription = data.data.subscription;
    } catch {
        failed.value = true;
    }
}

/**
 * The page a billing request answered with (GET /subscription's data), or GET /subscription
 * again; then /me, for the banner, the Upgrade button, the locks and a deletion the plan ended.
 */
async function show(payload) {
    if (payload?.subscription) page.value = payload;
    else await load();

    await auth.load({ force: true }).catch(() => {});
}

// No paid plan: the checkout over the page; the server links the license it reports.
async function choose(plan) {
    busy.value = `checkout:${plan}`;

    try {
        await startCheckout(
            http,
            { plan, cycle: interval.value },
            {
                activating: () => (activation.value = { working: true }),
                activated: async (payload) => {
                    await show(payload);
                    activation.value = null;
                    toast.success(t('subscription.checkout.activated'));
                },
                failed: (error) =>
                    (activation.value = {
                        failed: true,
                        message: reason(error, t('subscription.checkout.activationFailed')),
                    }),
            },
        );
    } catch (error) {
        if (error instanceof CheckoutUnavailable) toast.error(t('subscription.checkout.unavailable'));
        else if (!error?.subscriptionRefusal) toast.error(reason(error, t('subscription.checkout.failed')));
        // A plan runs already (409): show it.
        if (error?.response?.status === 409) await load();
    } finally {
        busy.value = null;
    }
}

// A paid plan: changing it, the card and cancelling are in the Customer Portal.
async function portal(section) {
    busy.value = 'portal';

    try {
        await openPortal(http, section);
    } catch (error) {
        toast.error(reason(error, t('subscription.billing.portalFailed')));
    } finally {
        busy.value = null;
    }
}

// Freemius' word on the license again (after the portal, or a purchase that did not activate).
async function refresh() {
    busy.value = 'sync';

    try {
        const { data } = await http.post('/subscription/sync');
        await show(data?.data);
        activation.value = null;
        toast.success(t('subscription.billing.refreshed'));
    } catch (error) {
        const message = reason(error, t('errors.generic'));
        if (activation.value?.failed) activation.value = { failed: true, message };
        else toast.error(message);
    } finally {
        busy.value = null;
    }
}

async function invoice(payment) {
    invoiceBusy.value = payment.id;

    try {
        await downloadInvoice(http, payment);
    } catch {
        toast.error(t('subscription.payments.invoiceFailed'));
    } finally {
        invoiceBusy.value = null;
    }
}

onMounted(() => {
    if (auth.isOwner) load();
});
</script>

<template>
    <div v-if="!auth.isOwner" class="notice n-neutral">{{ t('settings.ownerOnly') }}</div>

    <template v-else>
        <div v-if="failed" class="notice n-danger flex-wrap items-center" role="alert">
            <span class="min-w-0 flex-1">{{ t('subscription.loadFailed') }}</span>
            <button type="button" class="btn btn-sm" @click="load" v-tip="t('tips.subscription.retry')">
                <AppIcon name="retry" />
                {{ t('subscription.retry') }}
            </button>
        </div>

        <!-- After the checkout: the license is being checked and linked, or it was not. -->
        <div v-if="activation?.working" class="notice n-info" role="status">
            {{ t('subscription.checkout.activating') }}
        </div>
        <div v-else-if="activation?.failed" class="notice n-danger flex-wrap items-center" role="alert">
            <span class="min-w-0 flex-1">
                <strong>{{ activation.message }}</strong>
                {{ t('subscription.checkout.activationHint') }}
            </span>
            <button
                type="button"
                class="btn btn-sm"
                :disabled="busy !== null"
                @click="refresh"
                v-tip="t('tips.subscription.billing.refresh')"
            >
                <AppIcon name="reload" />
                {{ t('subscription.billing.refresh') }}
            </button>
        </div>

        <!-- The trial or plan, and what happens next. -->
        <section class="card">
            <div class="card-head">
                <h2>{{ t('subscription.status.title') }}</h2>
                <span v-if="state" class="badge right" :class="state.tone">{{
                    t(`subscription.status.badges.${state.key}`)
                }}</span>
            </div>
            <div class="card-body space-y-1.5 text-sm">
                <p v-if="!subscription" class="text-ink-3">{{ t('common.loading') }}</p>
                <template v-else-if="state?.key === 'trial'">
                    <p class="font-serif text-lg text-ink">
                        {{ t('subscription.status.trial.name') }}
                        <template v-if="daysLeft !== null">
                            · {{ t('subscription.status.trial.days', { count: daysLeft }, daysLeft) }}
                        </template>
                    </p>
                    <p>{{ t('subscription.status.trial.ends', { date: moment(subscription.trial_ends_at) }) }}</p>
                    <p class="text-ink-3">{{ t('subscription.status.trial.after') }}</p>
                </template>
                <template v-else-if="state?.key === 'readOnly'">
                    <p class="font-serif text-lg text-ink">{{ t('subscription.status.readOnly.name') }}</p>
                    <p>{{ t('subscription.status.readOnly.since', { date: day(subscription.read_only_since) }) }}</p>
                    <p v-if="subscription.deletion_on" class="text-danger">
                        {{ t('subscription.status.readOnly.deletion', { date: day(subscription.deletion_on) }) }}
                    </p>
                </template>
                <template v-else-if="state">
                    <p class="font-serif text-lg text-ink">
                        {{ t('subscription.status.planName', { plan: planName(subscription.plan) }) }}
                    </p>
                    <p v-if="paid && cycle" class="text-ink-3">{{ t(`subscription.billing.cycle.${cycle}`) }}</p>
                    <p v-if="state.key === 'active' && subscription.period_ends_at">
                        {{ t('subscription.status.renews', { date: day(subscription.period_ends_at) }) }}
                    </p>
                    <p v-else-if="state.key === 'pastDue'">
                        {{ t('subscription.status.pastDue', { date: moment(subscription.grace_ends_at) }) }}
                    </p>
                    <p v-else-if="state.key === 'cancelled'">
                        {{ t('subscription.status.cancelled', { date: day(subscription.period_ends_at) }) }}
                    </p>
                </template>

                <!-- A failed renewal: a new card, and Freemius tries again. -->
                <div v-if="state?.key === 'pastDue'" class="notice n-danger mt-3 flex-wrap items-center">
                    <span class="min-w-0 flex-1">{{ t('subscription.billing.updateCardNote') }}</span>
                    <button
                        type="button"
                        class="btn btn-sm"
                        :disabled="locked"
                        @click="portal('subscriptions')"
                        v-tip="t('tips.subscription.billing.updateCard')"
                    >
                        <AppIcon name="plan" />
                        {{ t('subscription.billing.updateCard') }}
                    </button>
                </div>

                <!-- A practice linked to Freemius: its portal, and Freemius' word on the plan again. -->
                <template v-if="freemius.linked">
                    <div class="flex flex-wrap items-center gap-2 pt-3">
                        <button
                            type="button"
                            class="btn btn-sm"
                            :disabled="locked"
                            @click="portal('subscriptions')"
                            v-tip="t('tips.subscription.billing.manage')"
                        >
                            <AppIcon name="external" />
                            {{ t('subscription.billing.manage') }}
                        </button>
                        <button
                            type="button"
                            class="btn btn-ghost btn-sm"
                            :disabled="locked"
                            @click="refresh"
                            v-tip="t('tips.subscription.billing.refresh')"
                        >
                            <AppIcon name="reload" />
                            {{ t('subscription.billing.refresh') }}
                        </button>
                    </div>
                    <p class="text-xs text-ink-3">{{ t('subscription.billing.portalHint') }}</p>
                </template>
            </div>
        </section>

        <!-- The trial's limits: clients (archived ones too) and today's calculations. -->
        <section v-if="meters.length" class="card">
            <div class="card-head">
                <h2>{{ t('subscription.usage.title') }}</h2>
            </div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div v-for="meter in meters" :key="meter.key">
                    <div class="flex items-baseline justify-between gap-2 text-sm">
                        <span class="font-medium text-ink">{{ t(`subscription.usage.${meter.key}`) }}</span>
                        <span class="font-mono" :class="meter.full ? 'text-danger' : 'text-ink-2'">{{
                            t('subscription.usage.of', { used: meter.used, limit: meter.limit })
                        }}</span>
                    </div>
                    <div
                        class="mt-1.5 h-1.5 overflow-hidden rounded-full border border-line-soft bg-surface-2"
                        role="meter"
                        aria-valuemin="0"
                        :aria-valuemax="meter.limit"
                        :aria-valuenow="Math.min(meter.used, meter.limit)"
                        :aria-label="t(`subscription.usage.${meter.key}`)"
                    >
                        <div
                            class="h-full rounded-full"
                            :class="meter.full ? 'bg-danger' : 'bg-brand'"
                            :style="{ width: `${meter.percent}%` }"
                        />
                    </div>
                    <p class="mt-1.5 text-xs text-ink-3">
                        {{ meter.full ? t('subscription.usage.full') : t(`subscription.usage.${meter.key}Hint`) }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Solo and Professional, monthly or annual: the checkout, or the portal once a plan runs. -->
        <section v-if="cards.length" class="card">
            <div class="card-head">
                <h2>{{ t('subscription.plans.title') }}</h2>
                <div class="seg right" role="group" :aria-label="t('subscription.plans.interval')">
                    <button
                        v-for="option in INTERVALS"
                        :key="option"
                        type="button"
                        :aria-pressed="interval === option"
                        @click="interval = option"
                    >
                        {{ t(`subscription.plans.${option}`) }}
                    </button>
                </div>
            </div>
            <div class="card-body space-y-3">
                <p v-if="freemius.sandbox" class="notice n-warn">{{ t('subscription.checkout.testMode') }}</p>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <article
                        v-for="card in cards"
                        :key="card.key"
                        class="flex flex-col rounded-lg border p-4"
                        :class="card.current ? 'border-brand' : 'border-line'"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="font-serif text-lg text-ink">{{ planName(card.key) }}</h3>
                            <span v-if="card.current" class="badge b-ok ml-auto">{{
                                t('subscription.plans.current')
                            }}</span>
                        </div>
                        <p class="mt-1 text-sm text-ink-3">{{ t(`subscription.plans.taglines.${card.key}`) }}</p>
                        <p class="mt-3 text-xl font-medium text-ink">{{ priceText(card) }}</p>
                        <p class="text-xs text-ink-3">
                            {{ t('subscription.plans.vat') }}
                            <template v-if="savingText(card)"> · {{ savingText(card) }}</template>
                        </p>
                        <ul class="mt-3 flex-1 space-y-1.5 text-sm">
                            <li v-for="feature in FEATURES[card.key]" :key="feature" class="flex gap-2">
                                <AppIcon name="confirm" class="mt-0.5 shrink-0 text-ok" />
                                <span>{{ t(`subscription.plans.features.${card.key}.${feature}`) }}</span>
                            </li>
                        </ul>
                        <button
                            v-if="card.action === 'choose'"
                            type="button"
                            class="btn mt-4"
                            :class="{ 'btn-primary': card.key === 'professional' }"
                            :disabled="locked"
                            @click="choose(card.key)"
                            v-tip="t('tips.subscription.choose')"
                        >
                            <AppIcon name="plan" />
                            {{
                                busy === `checkout:${card.key}`
                                    ? t('subscription.checkout.opening')
                                    : t(`subscription.plans.choose.${card.key}`)
                            }}
                        </button>
                        <template v-else-if="card.action === 'change'">
                            <p v-if="card.key === 'solo' && paid === 'professional'" class="mt-3 text-xs text-ink-3">
                                {{ t('subscription.plans.portalPaused') }}
                            </p>
                            <button
                                type="button"
                                class="btn mt-4"
                                :disabled="locked"
                                @click="portal('subscriptions')"
                                v-tip="t('tips.subscription.plans.change')"
                            >
                                <AppIcon name="switch" />
                                {{ t('subscription.plans.change') }}
                            </button>
                        </template>
                    </article>
                </div>
                <p class="text-xs text-ink-3">
                    {{ paid ? t('subscription.plans.changeHint') : t('subscription.plans.checkoutHint') }}
                </p>
            </div>
        </section>

        <!-- Payments to Freemius, newest first, each with its invoice. -->
        <section v-if="page" class="card">
            <div class="card-head">
                <h2>{{ t('subscription.payments.title') }}</h2>
            </div>
            <div v-if="payments.length" class="card-body">
                <ul class="divide-y divide-line-soft text-sm">
                    <li
                        v-for="payment in payments"
                        :key="payment.id"
                        class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2 font-medium text-ink">
                                {{ day(payment.paidAt) }}
                                <span v-if="payment.refund" class="badge b-warn">{{
                                    t('subscription.payments.refund')
                                }}</span>
                            </div>
                            <div v-if="paymentLine(payment)" class="text-xs text-ink-3">
                                {{ paymentLine(payment) }}
                            </div>
                        </div>
                        <span class="font-mono" :class="payment.refund ? 'text-danger' : 'text-ink'">{{
                            formatMoney(payment.amount, locale)
                        }}</span>
                        <button
                            v-if="payment.invoice"
                            type="button"
                            class="btn btn-ghost btn-sm"
                            :disabled="invoiceBusy === payment.id"
                            @click="invoice(payment)"
                            v-tip="t('tips.subscription.payments.invoice')"
                        >
                            <AppIcon name="download" />
                            {{ t('subscription.payments.invoice') }}
                        </button>
                    </li>
                </ul>
            </div>
            <div v-else class="empty py-6!">
                <div class="e-glyph" aria-hidden="true">◌</div>
                <p class="font-medium text-ink">{{ t('subscription.payments.empty') }}</p>
                <p class="mt-1 text-xs">{{ t('subscription.payments.emptyHint') }}</p>
            </div>
        </section>
    </template>
</template>
