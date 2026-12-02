import { createApp, watch } from 'vue';
import { createPinia } from 'pinia';

import App from './App.vue';
import router from './router';
import i18n, { setLocale } from './i18n';
import {
    setLegalPendingHandler,
    setPracticeClosedHandler,
    setSubscriptionRefusalHandler,
    setUnauthenticatedHandler,
} from './lib/http';
import { refusalToast } from './lib/subscription';
import { tip } from './lib/tooltip';
import { useAuthStore } from './stores/auth';
import { useToastStore } from './stores/toast';

const app = createApp(App).use(createPinia()).use(router).use(i18n).directive('tip', tip);

const auth = useAuthStore();

// The interface follows the signed-in user's language.
watch(() => auth.user?.locale, setLocale, { immediate: true });

// A 401 from any API call means the session ended elsewhere (sign-out, expiry).
setUnauthenticatedHandler(() => {
    if (!auth.isAuthenticated) {
        return;
    }
    auth.clear();
    useToastStore().error(i18n.global.t('errors.sessionExpired'));
    router.push({ name: 'login', query: { redirect: router.currentRoute.value.fullPath } });
});

// The owner scheduled the practice for deletion in another tab or on another device. A screen
// still open then (Plan & billing, a purchase being activated — B2) is not left.
setPracticeClosedHandler(async () => {
    await auth.load({ force: true });

    if (!router.currentRoute.value.meta.closing) {
        router.push({ name: 'practice-deletion' });
    }
});

// New terms were published while the app was open: accept them first (Phase 8c).
setLegalPendingHandler(async () => {
    await auth.load({ force: true });

    if (router.currentRoute.value.name !== 'legal.accept') {
        router.push({ name: 'legal.accept', query: { redirect: router.currentRoute.value.fullPath } });
    }
});

// The plan refused a write (B1): a read-only practice, a trial limit, a feature of another plan.
// The server's words, and for the owner the way to Plan & billing. A practice that turned
// read-only (or changed plan) meanwhile is read again, so the banner and locks follow.
setSubscriptionRefusalHandler(async (code, data) => {
    const { message, action } = refusalToast(data, {
        isOwner: auth.isOwner,
        fallback: i18n.global.t('errors.forbidden'),
    });
    useToastStore().refusal(message, action);

    if (code === 'practice_read_only' || code === 'plan_feature_unavailable') {
        await auth.load({ force: true }).catch(() => {});
    }
});

// Mount once the first route (and the session check in its guard) has resolved,
// so the wrong layout never flashes.
router.isReady().then(() => app.mount('#app'));
