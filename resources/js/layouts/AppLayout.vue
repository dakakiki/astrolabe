<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import BrandMark from '@/components/BrandMark.vue';
import FeedbackDialog from '@/components/FeedbackDialog.vue';
import NotificationBell from '@/components/NotificationBell.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { formatDateTime } from '@/lib/datetime';
import { billingMessage, openPortal } from '@/lib/freemius';
import http from '@/lib/http';
import { formatLegalDate, LEGAL_DOCUMENTS, privacyNotice } from '@/lib/legal';
import { PLAN_ROUTE, showsUpgrade, subscriptionBanner, trialDaysLeft } from '@/lib/subscription';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';

const { t, locale } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const route = useRoute();
const router = useRouter();

const practiceNav = [
    {
        label: 'nav.practice',
        items: [
            { to: { name: 'dashboard' }, label: 'nav.dashboard', icon: 'dashboard', exact: true },
            { to: '/clients', label: 'nav.clients', icon: 'clients' },
            { to: '/consultations', label: 'nav.consultations', icon: 'consultation' },
            { to: '/calendar', label: 'nav.calendar', icon: 'calendar' },
            { to: '/sky', label: 'nav.sky', icon: 'sky' },
        ],
    },
    {
        label: 'nav.business',
        items: [
            { to: '/services', label: 'nav.services', icon: 'services' },
            { to: '/payments', label: 'nav.payments', icon: 'payments' },
            { to: '/tasks', label: 'nav.tasks', icon: 'tasks' },
        ],
    },
    { label: 'nav.workspace', items: [{ to: '/settings', label: 'nav.settings', icon: 'settings' }] },
];

// The operator's admin (Phase 8c): the same frame, its own screens, no practice.
const adminNav = [
    {
        label: 'nav.admin',
        items: [
            { to: { name: 'admin.astrologers' }, label: 'nav.astrologers', icon: 'clients' },
            { to: { name: 'admin.audit' }, label: 'nav.auditLog', icon: 'auditLog' },
            { to: { name: 'admin.invitations' }, label: 'nav.invitations', icon: 'invitations' },
            { to: { name: 'admin.feedback' }, label: 'nav.inbox', icon: 'inbox' },
            { to: { name: 'admin.notifications' }, label: 'nav.notificationTexts', icon: 'mail' },
            { to: { name: 'admin.system' }, label: 'nav.system', icon: 'system' },
        ],
    },
    { label: 'nav.operator', items: [{ to: { name: 'admin.security' }, label: 'nav.security', icon: 'security' }] },
];

const navGroups = computed(() => (auth.isAdmin ? adminNav : practiceNav));
const feedbackDialog = ref(null);

const sidebarOpen = ref(false);
const menuOpen = ref(false);
const menuRoot = ref(null);

watch(
    () => route.fullPath,
    () => {
        sidebarOpen.value = false;
        menuOpen.value = false;
    },
);

const initials = computed(() =>
    (auth.user?.name ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join(''),
);

// The user's own time zone and the time there, as in the prototype's top bar.
const now = ref(new Date());
let clock;
onMounted(() => (clock = setInterval(() => (now.value = new Date()), 30_000)));
onBeforeUnmount(() => clearInterval(clock));

const localTime = computed(() => {
    try {
        return new Intl.DateTimeFormat(locale.value, {
            hour: '2-digit',
            minute: '2-digit',
            timeZone: auth.user?.timezone,
        }).format(now.value);
    } catch {
        return '';
    }
});

function closeMenuOnOutsideClick(event) {
    if (menuOpen.value && !menuRoot.value?.contains(event.target)) {
        menuOpen.value = false;
    }
}
onMounted(() => document.addEventListener('click', closeMenuOnOutsideClick));
onBeforeUnmount(() => document.removeEventListener('click', closeMenuOnOutsideClick));

async function signOut() {
    await auth.logout();
    router.push({ name: 'login' });
}

// A new privacy policy is a notice, not a gate (Phase 8c): read it, then dismiss it.
const privacyVersion = computed(() => privacyNotice(auth.user));

// The trial and the plans (B1, docs/spec/07 "Settings → Billing"): the owner's Upgrade button while
// there is something to buy, and a banner for everyone when the trial ends soon, a payment failed,
// the plan ends or the practice is read-only. Dates on the user's own clock.
const subscription = computed(() => (auth.isAdmin ? null : (auth.workspace?.subscription ?? null)));
const upgrade = computed(() => showsUpgrade(subscription.value, auth.isOwner));
const upgradeDays = computed(() => trialDaysLeft(subscription.value));
const banner = computed(() => subscriptionBanner(subscription.value));
const bannerText = computed(() => {
    const shown = banner.value;
    if (!shown) return '';

    const date = formatDateTime(
        shown.date,
        locale.value,
        auth.user?.timezone || 'UTC',
        shown.kind === 'trialEnding' ? { dateStyle: 'medium', timeStyle: 'short' } : { dateStyle: 'medium' },
    );

    return shown.kind === 'trialEnding'
        ? t('subscription.banner.trialEnding', { date, count: shown.days }, shown.days)
        : t(`subscription.banner.${shown.kind}`, { date });
});

// A failed payment (B2): the banner's button opens the card in the Freemius Customer Portal.
const portalBusy = ref(false);

async function updateCard() {
    portalBusy.value = true;

    try {
        await openPortal(http, 'subscriptions');
    } catch (error) {
        toast.error(billingMessage(error, t('subscription.billing.portalFailed')));
    } finally {
        portalBusy.value = false;
    }
}

async function dismissPrivacyNotice() {
    try {
        const { data } = await http.post('/legal/acceptances', { documents: { privacy: privacyVersion.value } });
        auth.user = data.data;
    } catch {
        await auth.load({ force: true });
    }
}
</script>

<template>
    <div class="shell" :class="{ 'shell-admin': auth.isAdmin }">
        <aside id="sidebar" class="sidebar" :class="{ open: sidebarOpen }">
            <div class="brandmark">
                <BrandMark class="glyph" />
                <div class="name">
                    {{ t('app.name') }}<small>{{ auth.isAdmin ? t('admin.badge') : auth.workspace?.name }}</small>
                </div>
            </div>
            <nav class="nav" :aria-label="t(auth.isAdmin ? 'nav.admin' : 'nav.practice')">
                <template v-for="group in navGroups" :key="group.label">
                    <div class="nav-label">{{ t(group.label) }}</div>
                    <RouterLink
                        v-for="item in group.items"
                        :key="item.label"
                        :to="item.to"
                        :exact-active-class="item.exact ? 'router-link-active' : ''"
                        :active-class="item.exact ? '' : 'router-link-active'"
                    >
                        <AppIcon :name="item.icon" class="ico" />{{ t(item.label) }}
                    </RouterLink>
                </template>
            </nav>
            <nav class="legal-links" :aria-label="t('legal.title')">
                <RouterLink
                    v-for="slug in LEGAL_DOCUMENTS"
                    :key="slug"
                    :to="{ name: 'legal.show', params: { document: slug } }"
                    >{{ t(`legal.short.${slug}`) }}</RouterLink
                >
            </nav>
        </aside>
        <div class="backdrop" :class="{ open: sidebarOpen }" @click="sidebarOpen = false" />

        <div class="main">
            <header class="topbar">
                <button
                    type="button"
                    class="menu-btn"
                    :aria-label="t('nav.openMenu')"
                    aria-controls="sidebar"
                    :aria-expanded="sidebarOpen"
                    @click="sidebarOpen = !sidebarOpen"
                    v-tip="t('tips.nav.openMenu')"
                >
                    <AppIcon name="menu" />
                </button>
                <span v-if="auth.isAdmin" class="badge b-warn">{{ t('admin.badge') }}</span>
                <div class="flex-1" />
                <!-- Upgrade (B1): in the trial with the days left; on a phone the icon and "Upgrade". -->
                <RouterLink
                    v-if="upgrade"
                    :to="PLAN_ROUTE"
                    class="btn btn-sm border-brass hover:border-brass hover:bg-warn-bg"
                    v-tip="t('tips.subscription.upgrade')"
                >
                    <AppIcon name="upgrade" class="text-brass" />
                    <template v-if="upgradeDays !== null">
                        <span class="lg:hidden">{{ t('subscription.upgrade.label') }}</span>
                        <span class="hidden lg:inline">{{
                            t('subscription.upgrade.daysLeft', { count: upgradeDays }, upgradeDays)
                        }}</span>
                    </template>
                    <template v-else>{{ t('subscription.upgrade.label') }}</template>
                </RouterLink>
                <button
                    v-if="!auth.isAdmin"
                    type="button"
                    class="btn btn-ghost btn-sm"
                    @click="feedbackDialog.open()"
                    v-tip="t('tips.nav.feedback')"
                >
                    <AppIcon name="feedback" />
                    <!-- Room for Upgrade on a phone: the icon alone there. -->
                    <span :class="{ 'max-sm:sr-only': upgrade }">{{ t('nav.feedback') }}</span>
                </button>
                <span class="tz-chip">{{ auth.user?.timezone }} · {{ localTime }}</span>
                <!-- A closing practice reaches Plan & billing only; its bell is closed with the rest. -->
                <NotificationBell v-if="!auth.isAdmin && !auth.workspace?.deletion" />
                <ThemeToggle />
                <div ref="menuRoot" class="relative">
                    <button
                        type="button"
                        class="avatar"
                        :aria-label="t('nav.userMenu')"
                        aria-haspopup="menu"
                        :aria-expanded="menuOpen"
                        @click="menuOpen = !menuOpen"
                        v-tip="t('tips.nav.userMenu')"
                    >
                        {{ initials }}
                    </button>
                    <div v-if="menuOpen" class="menu" role="menu">
                        <div class="who">
                            <div class="font-medium text-ink">{{ auth.user?.name }}</div>
                            <div class="truncate text-xs text-ink-3">{{ auth.user?.email }}</div>
                        </div>
                        <RouterLink v-if="auth.isAdmin" :to="{ name: 'admin.security' }" role="menuitem">
                            <AppIcon name="security" />{{ t('nav.security') }}
                        </RouterLink>
                        <RouterLink v-else to="/settings" role="menuitem">
                            <AppIcon name="settings" />{{ t('nav.settings') }}
                        </RouterLink>
                        <button type="button" role="menuitem" @click="signOut" v-tip="t('tips.nav.signOut')">
                            <AppIcon name="signOut" />{{ t('nav.signOut') }}
                        </button>
                    </div>
                </div>
            </header>
            <main class="content">
                <div v-if="banner" class="notice mb-4 flex-wrap items-center" :class="banner.tone" role="status">
                    <div class="min-w-0 flex-1">
                        {{ bannerText }}
                        <template v-if="!auth.isOwner">{{ t('subscription.banner.askOwner') }}</template>
                    </div>
                    <template v-if="auth.isOwner && route.name !== PLAN_ROUTE.name">
                        <!-- A failed payment (B2): straight to the card in the Customer Portal. -->
                        <button
                            v-if="banner.kind === 'pastDue'"
                            type="button"
                            class="btn btn-sm"
                            :disabled="portalBusy"
                            @click="updateCard"
                            v-tip="t('tips.subscription.billing.updateCard')"
                        >
                            <AppIcon name="plan" />
                            {{ t('subscription.billing.updateCard') }}
                        </button>
                        <RouterLink v-else :to="PLAN_ROUTE" class="btn btn-sm" v-tip="t('tips.subscription.open')">
                            <AppIcon name="plan" />
                            {{ t('subscription.open') }}
                        </RouterLink>
                    </template>
                </div>
                <div v-if="privacyVersion" class="notice n-info mb-4 items-center" role="status">
                    <div class="flex-1">
                        {{ t('legal.privacyNotice', { date: formatLegalDate(privacyVersion, locale) }) }}
                        <RouterLink :to="{ name: 'legal.show', params: { document: 'privacy' } }">{{
                            t('legal.privacyRead')
                        }}</RouterLink>
                    </div>
                    <button
                        type="button"
                        class="btn btn-ghost btn-sm"
                        @click="dismissPrivacyNotice"
                        v-tip="t('tips.legal.privacyDismiss')"
                    >
                        <AppIcon name="confirm" />
                        {{ t('legal.privacyDismiss') }}
                    </button>
                </div>
                <slot />
            </main>
        </div>
        <FeedbackDialog v-if="!auth.isAdmin" ref="feedbackDialog" />
    </div>
</template>
