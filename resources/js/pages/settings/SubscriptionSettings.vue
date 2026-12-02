<script setup>
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/AppIcon.vue';
import { formatDateTime } from '@/lib/datetime';
import http from '@/lib/http';
import { formatMoney } from '@/lib/money';
import { annualSaving, INTERVALS, planCards, planState, trialDaysLeft, usageMeters } from '@/lib/subscription';
import { useAuthStore } from '@/stores/auth';

/**
 * Settings → Plan & billing (B1; docs/spec/07, "Settings → Billing"), the owner's alone: the
 * trial or plan with its dates, the trial's meters, the plans to choose from and the payments.
 * Choosing a plan opens with the payment provider in B2; until then its buttons wait.
 */
const { t, locale } = useI18n();
const auth = useAuthStore();

// What each plan card lists (subscription.plans.features.<plan>.<key>).
const FEATURES = {
    solo: ['astrology', 'practice', 'clients', 'snapshot'],
    professional: ['solo', 'portal', 'branding', 'later'],
};

const page = ref(null);
const failed = ref(false);
const interval = ref('monthly');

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

        <!-- Solo and Professional, monthly or annual. Checkout comes with B2. -->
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
                            v-if="!card.current"
                            type="button"
                            class="btn mt-4"
                            :class="{ 'btn-primary': card.key === 'professional' }"
                            :disabled="!card.checkoutOpen"
                            v-tip="t('tips.subscription.choose')"
                        >
                            <AppIcon name="plan" />
                            {{ t(`subscription.plans.choose.${card.key}`) }}
                        </button>
                    </article>
                </div>
                <p class="text-xs text-ink-3">{{ t('subscription.plans.opensSoon') }}</p>
            </div>
        </section>

        <!-- Payments with their invoices arrive with the payment provider (B2). -->
        <section v-if="page" class="card">
            <div class="card-head">
                <h2>{{ t('subscription.payments.title') }}</h2>
            </div>
            <div class="empty py-6!">
                <div class="e-glyph" aria-hidden="true">◌</div>
                <p class="font-medium text-ink">{{ t('subscription.payments.empty') }}</p>
                <p class="mt-1 text-xs">{{ t('subscription.payments.emptyHint') }}</p>
            </div>
        </section>
    </template>
</template>
