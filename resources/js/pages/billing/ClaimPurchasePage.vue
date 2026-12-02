<script setup>
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import { billingMessage, claimable, claimPurchase } from '@/lib/freemius';
import http from '@/lib/http';
import { PLAN_ROUTE } from '@/lib/subscription';
import { useAuthStore } from '@/stores/auth';

/**
 * A plan bought on the website (B2, docs/spec/07 "Tok kupovine"): Freemius sends the buyer here
 * with a signed query. The owner signed in claims it for the practice — the server checks the
 * signature on the address exactly as the browser has it, and the license with Freemius. A
 * guest was sent to sign in (or to make an account) and came back to this same address.
 */
const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

// checking → done | failed; or missing (no signed query) | ownerOnly
const state = ref('checking');
const message = ref('');
const retryable = ref(false);

async function claim() {
    state.value = 'checking';

    try {
        await claimPurchase(http, window.location.href);
        // The banner, the Upgrade button and a deletion the plan called off follow.
        await auth.load({ force: true }).catch(() => {});
        state.value = 'done';
        // The signed query has done its work: a reload or Back does not send it again.
        router.replace({ name: 'billing.claim' });
    } catch (error) {
        const status = error?.response?.status;
        retryable.value = !status || status === 429 || status >= 500;
        message.value =
            status === 429 ? t('errors.tooManyAttempts') : billingMessage(error, t('subscription.claim.failed'));
        state.value = 'failed';
    }
}

// Another account than the owner's: sign in again and come back to this address.
async function signOut() {
    const back = route.fullPath;
    await auth.logout();
    router.push({ name: 'login', query: { redirect: back } });
}

onMounted(() => {
    if (!auth.isOwner) state.value = 'ownerOnly';
    else if (!claimable(window.location.href)) state.value = 'missing';
    else claim();
});
</script>

<template>
    <div class="eyebrow">{{ t('subscription.claim.eyebrow') }}</div>
    <h2>{{ state === 'done' ? t('subscription.claim.done') : t('subscription.claim.title') }}</h2>

    <p v-if="state === 'checking'" class="sub" role="status">{{ t('subscription.claim.working') }}</p>

    <template v-else-if="state === 'done'">
        <p class="sub">{{ t('subscription.claim.doneHint') }}</p>
        <RouterLink :to="PLAN_ROUTE" class="btn btn-primary w-full" v-tip="t('tips.subscription.open')">
            <AppIcon name="plan" />{{ t('subscription.open') }}
        </RouterLink>
    </template>

    <template v-else>
        <div v-if="state === 'failed'" class="notice n-danger mb-4" role="alert">
            <div>
                <strong>{{ t('subscription.claim.failed') }}</strong>
                <template v-if="message !== t('subscription.claim.failed')">{{ message }}</template>
            </div>
        </div>
        <p v-else class="notice n-info mb-4">{{ t(`subscription.claim.${state}`) }}</p>

        <button
            v-if="state === 'failed' && retryable"
            type="button"
            class="btn btn-primary mb-3 w-full"
            @click="claim"
            v-tip="t('tips.subscription.claim.retry')"
        >
            <AppIcon name="retry" />{{ t('subscription.claim.retry') }}
        </button>
        <RouterLink v-if="auth.isOwner" :to="PLAN_ROUTE" class="btn w-full" v-tip="t('tips.subscription.open')">
            <AppIcon name="plan" />{{ t('subscription.open') }}
        </RouterLink>
        <button v-else type="button" class="btn w-full" @click="signOut" v-tip="t('tips.nav.signOut')">
            <AppIcon name="signOut" />{{ t('nav.signOut') }}
        </button>
    </template>
</template>
