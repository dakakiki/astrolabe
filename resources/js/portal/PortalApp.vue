<script setup>
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterView, useRoute } from 'vue-router';

import ToastHost from '@/components/ToastHost.vue';
import { brandPalette, paletteCss } from '@/lib/brand';
import UpdateBanner from '@/portal/components/UpdateBanner.vue';
import { setLocale } from '@/portal/i18n';
import PortalAuthLayout from '@/portal/layouts/PortalAuthLayout.vue';
import PortalLayout from '@/portal/layouts/PortalLayout.vue';
import { useSessionStore } from '@/portal/stores/session';
import { useThemeStore } from '@/stores/theme';

const { t } = useI18n();
const route = useRoute();
const session = useSessionStore();
useThemeStore();

const layout = computed(() => (['auth', 'public'].includes(route.meta.layout) ? PortalAuthLayout : PortalLayout));
// The public booking page needs room for the free times: the same card, wider.
const layoutProps = computed(() => (route.meta.layout === 'public' ? { wide: true } : {}));

// The open practice's colour over the --brand* tokens, for both themes, and its name in the tab —
// or, before any is open, the colour of the practice a page shows (the invitation).
let style = null;

watch(
    () => session.brandedPractice,
    (practice) => {
        style ??= document.head.appendChild(Object.assign(document.createElement('style'), { id: 'practice-brand' }));
        style.textContent = paletteCss(brandPalette(practice?.brand_color));
        document.title = practice ? `${practice.name} · ${t('portal.title')}` : t('portal.title');
    },
    { immediate: true },
);

watch(() => session.user?.locale, setLocale, { immediate: true });
</script>

<template>
    <component :is="layout" v-bind="layoutProps">
        <RouterView />
    </component>
    <UpdateBanner />
    <ToastHost />
</template>
